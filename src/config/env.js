const withoutTrailingSlash = (value) => String(value ?? '').trim().replace(/\/+$/, '');

export const env = Object.freeze({
  // Configured through `.env` / `.env.local`; falls back to a same-origin path.
  apiBaseUrl: withoutTrailingSlash(import.meta.env.VITE_API_BASE_URL || '/api/v1'),
});
