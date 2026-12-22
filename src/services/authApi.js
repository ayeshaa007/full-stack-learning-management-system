import { apiClient } from './apiClient';

// Bearer token lives in sessionStorage (not localStorage) so it is cleared
// when the tab closes and is kept separate from legacy LMS data.
const TOKEN_STORAGE_KEY = 'lms.auth.token';

const storageAvailable = () => typeof sessionStorage !== 'undefined';

export const readAuthToken = () => {
  if (!storageAvailable()) return null;
  try {
    return sessionStorage.getItem(TOKEN_STORAGE_KEY) || null;
  } catch {
    return null;
  }
};

export const saveAuthToken = (token) => {
  if (!storageAvailable()) return;
  try {
    if (token) sessionStorage.setItem(TOKEN_STORAGE_KEY, token);
    else sessionStorage.removeItem(TOKEN_STORAGE_KEY);
  } catch {
    /* storage unavailable - session just won't persist across reloads */
  }
};

export const clearAuthToken = () => {
  if (!storageAvailable()) return;
  try {
    sessionStorage.removeItem(TOKEN_STORAGE_KEY);
  } catch {
    /* storage unavailable */
  }
};

const authHeaders = (token) => (token ? { Authorization: `Bearer ${token}` } : {});

export const authApi = {
  async register({ name, email, password, role }) {
    const response = await apiClient.post('/register', { name, email, password, role });
    return response.data;
  },

  async login({ email, password }) {
    const response = await apiClient.post('/login', { email, password });
    return response.data;
  },

  async me(token) {
    const response = await apiClient.get('/user', { headers: authHeaders(token) });
    return response.data;
  },

  async logout(token) {
    await apiClient.post('/logout', undefined, { headers: authHeaders(token) });
  },
};
