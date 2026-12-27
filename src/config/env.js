const withoutTrailingSlash = (value) => String(value ?? '').trim().replace(/\/+$/, '');
const viteEnv = import.meta.env || {};

export const env = Object.freeze({
  // Configured through `.env` / `.env.local`; falls back to a same-origin path.
  apiBaseUrl: withoutTrailingSlash(viteEnv.VITE_API_BASE_URL || '/api/v1'),
});
