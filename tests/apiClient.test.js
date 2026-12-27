import test from 'node:test';
import assert from 'node:assert/strict';
import { ApiClient, ApiError } from '../src/services/apiClient.js';

const makeJsonResponse = (body, { ok = true, status = 200 } = {}) => ({
  ok,
  status,
  async text() {
    return body === undefined ? '' : JSON.stringify(body);
  },
  async json() {
    return body;
  },
});

const makeNativeLikeFetch = (handler) => {
  const calls = [];
  function nativeLikeFetch(url, init) {
    if (this !== globalThis) {
      throw new TypeError("Failed to execute 'fetch' on 'Window': Illegal invocation");
    }
    calls.push({ url, init, receiver: this });
    return handler(url, init);
  }
  return { nativeLikeFetch, calls };
};

test('invokes injected fetch with globalThis receiver and preserves request options', async () => {
  const responseBody = {
    success: true,
    data: { token: 'token-123', user: { id: 1, role: 'student' } },
  };
  const { nativeLikeFetch, calls } = makeNativeLikeFetch(() =>
    Promise.resolve(makeJsonResponse(responseBody)),
  );
  const client = new ApiClient({
    baseUrl: 'https://lms-api.wasmer.app/api/v1',
    fetchImpl: nativeLikeFetch,
  });
  const controller = new AbortController();
  const body = {
    name: 'Test Student',
    email: 'student@example.com',
    password: 'Secret123!',
    role: 'student',
  };

  const payload = await client.post('/register', body, {
    headers: { Authorization: 'Bearer existing-token' },
    signal: controller.signal,
  });

  assert.equal(calls.length, 1);
  assert.equal(calls[0].receiver, globalThis);
  assert.equal(calls[0].url, 'https://lms-api.wasmer.app/api/v1/register');
  assert.equal(calls[0].init.method, 'POST');
  assert.equal(calls[0].init.body, JSON.stringify(body));
  assert.equal(calls[0].init.headers.Accept, 'application/json');
  assert.equal(calls[0].init.headers['Content-Type'], 'application/json');
  assert.equal(calls[0].init.headers.Authorization, 'Bearer existing-token');
  assert.equal(calls[0].init.signal, controller.signal);
  assert.deepEqual(payload, responseBody);
});

test('invokes fetch with globalThis receiver for requestBlob', async () => {
  const { nativeLikeFetch, calls } = makeNativeLikeFetch(() =>
    Promise.resolve({
      ok: true,
      status: 200,
      async blob() {
        return new Blob(['export-data'], { type: 'text/csv' });
      },
    }),
  );
  const client = new ApiClient({
    baseUrl: 'https://lms-api.wasmer.app/api/v1',
    fetchImpl: nativeLikeFetch,
  });
  const controller = new AbortController();

  const blob = await client.requestBlob('/admin/reports/users/export', {
    headers: { Authorization: 'Bearer admin-token', Accept: '*/*' },
    signal: controller.signal,
  });

  assert.equal(await blob.text(), 'export-data');
  assert.equal(calls[0].receiver, globalThis);
  assert.equal(
    calls[0].url,
    'https://lms-api.wasmer.app/api/v1/admin/reports/users/export',
  );
  assert.equal(calls[0].init.method, 'GET');
  assert.equal(calls[0].init.headers.Authorization, 'Bearer admin-token');
  assert.equal(calls[0].init.signal, controller.signal);
});

test('maps non-abort fetch failures to ApiError and preserves AbortError', async () => {
  const failedClient = new ApiClient({
    baseUrl: 'https://lms-api.wasmer.app/api/v1',
    fetchImpl() {
      throw new TypeError("Failed to execute 'fetch' on 'Window': Illegal invocation");
    },
  });

  await assert.rejects(
    failedClient.get('/categories'),
    (error) =>
      error instanceof ApiError &&
      error.status === 0 &&
      error.message === 'Unable to reach the server. Please try again.',
  );

  const abortError = new Error('The operation was aborted');
  abortError.name = 'AbortError';
  const abortedClient = new ApiClient({
    baseUrl: 'https://lms-api.wasmer.app/api/v1',
    fetchImpl: () => Promise.reject(abortError),
  });

  await assert.rejects(abortedClient.get('/categories'), (error) => error === abortError);
});

test('preserves non-OK response envelope handling', async () => {
  const { nativeLikeFetch } = makeNativeLikeFetch(() =>
    Promise.resolve(
      makeJsonResponse(
        {
          success: false,
          message: 'The email has already been taken.',
          data: null,
          errors: { email: ['The email has already been taken.'] },
        },
        { ok: false, status: 422 },
      ),
    ),
  );
  const client = new ApiClient({
    baseUrl: 'https://lms-api.wasmer.app/api/v1',
    fetchImpl: nativeLikeFetch,
  });

  await assert.rejects(
    client.post('/register', { email: 'duplicate@example.com' }),
    (error) =>
      error instanceof ApiError &&
      error.status === 422 &&
      error.message === 'The email has already been taken.' &&
      error.data === null &&
      error.errors.email[0] === 'The email has already been taken.',
  );
});
