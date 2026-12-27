import { env } from '../config/env.js';

export class ApiError extends Error {
  constructor(message, { status = 0, data = null, errors = null } = {}) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.data = data;
    this.errors = errors;
  }
}

export class ApiClient {
  constructor({ baseUrl = env.apiBaseUrl, fetchImpl = fetch } = {}) {
    this.baseUrl = baseUrl;
    // Native fetch performs a Window brand check and throws "Illegal invocation"
    // when called as an object method. Bind it to the global context; this also
    // keeps injected test implementations intact.
    this.fetchImpl = fetchImpl.bind(globalThis);
  }

  buildUrl(path) {
    if (/^https?:\/\//i.test(path)) return path;
    return `${this.baseUrl}/${String(path).replace(/^\/+/, '')}`;
  }

  async request(path, { method = 'GET', body, headers = {}, signal } = {}) {
    const isFormData = typeof FormData !== 'undefined' && body instanceof FormData;
    const requestHeaders = { Accept: 'application/json', ...headers };

    if (body !== undefined && !isFormData && !requestHeaders['Content-Type']) {
      requestHeaders['Content-Type'] = 'application/json';
    }

    const requestBody =
      body === undefined
        ? undefined
        : isFormData || typeof body === 'string'
          ? body
          : JSON.stringify(body);

    let response;
    try {
      response = await this.fetchImpl(this.buildUrl(path), {
        method,
        headers: requestHeaders,
        body: requestBody,
        signal,
      });
    } catch (error) {
      if (error && error.name === 'AbortError') throw error;
      throw new ApiError('Unable to reach the server. Please try again.', { status: 0 });
    }

    const rawBody = await response.text();
    let payload = null;
    if (rawBody) {
      try {
        payload = JSON.parse(rawBody);
      } catch {
        payload = rawBody;
      }
    }

    if (!response.ok) {
      const message =
        payload && typeof payload === 'object' && typeof payload.message === 'string'
          ? payload.message
          : `Request failed with status ${response.status}.`;

      throw new ApiError(message, {
        status: response.status,
        data: payload && typeof payload === 'object' ? (payload.data ?? null) : null,
        errors: payload && typeof payload === 'object' ? (payload.errors ?? null) : null,
      });
    }

    return payload;
  }

  async requestBlob(path, { method = 'GET', headers = {}, signal } = {}) {
    let response;
    try {
      response = await this.fetchImpl(this.buildUrl(path), {
        method,
        headers,
        signal,
      });
    } catch (error) {
      if (error && error.name === 'AbortError') throw error;
      throw new ApiError('Unable to reach the server. Please try again.', { status: 0 });
    }

    if (!response.ok) {
      let payload = null;
      try {
        payload = await response.json();
      } catch {
        payload = null;
      }

      const message =
        payload && typeof payload === 'object' && typeof payload.message === 'string'
          ? payload.message
          : `Request failed with status ${response.status}.`;

      throw new ApiError(message, {
        status: response.status,
        data: payload && typeof payload === 'object' ? (payload.data ?? null) : null,
        errors: payload && typeof payload === 'object' ? (payload.errors ?? null) : null,
      });
    }

    return response.blob();
  }

  get(path, options = {}) {
    return this.request(path, { ...options, method: 'GET' });
  }

  post(path, body, options = {}) {
    return this.request(path, { ...options, method: 'POST', body });
  }

  put(path, body, options = {}) {
    return this.request(path, { ...options, method: 'PUT', body });
  }

  patch(path, body, options = {}) {
    return this.request(path, { ...options, method: 'PATCH', body });
  }

  delete(path, options = {}) {
    return this.request(path, { ...options, method: 'DELETE' });
  }
}

export const apiClient = new ApiClient();
