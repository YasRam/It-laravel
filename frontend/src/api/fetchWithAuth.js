import { API_URL } from '../constants';

const readCookie = (name) => {
  const row = document.cookie.split('; ').find((c) => c.startsWith(`${name}=`));
  return row ? decodeURIComponent(row.slice(name.length + 1)) : '';
};

// Laravel Sanctum: changing requests carry the XSRF-TOKEN cookie back as a header.
let csrfLoading = null;
async function ensureCsrf(force = false) {
  if (!force && readCookie('XSRF-TOKEN')) return;
  csrfLoading ||= fetch('/sanctum/csrf-cookie', { credentials: 'include' }).finally(() => { csrfLoading = null; });
  await csrfLoading;
}

const baseFetch = async (url, options = {}, retried = false) => {
  const method = (options.method || 'GET').toUpperCase();
  const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...(options.headers || {}) };
  if (!['GET', 'HEAD'].includes(method)) {
    await ensureCsrf();
    headers['X-XSRF-TOKEN'] = readCookie('XSRF-TOKEN');
  }
  const res = await fetch(url, { ...options, headers, credentials: 'include' });
  // 419: the CSRF token expired with the session. Get a new one and try once more.
  if (res.status === 419 && !retried) {
    await ensureCsrf(true);
    return baseFetch(url, options, true);
  }
  return res;
};

/** Safe JSON parse; throws clear error if response is HTML (backend not reachable) */
export async function parseJsonResponse(res) {
  const text = await res.text();
  if (text.trim().startsWith('<')) {
    throw new Error(
      'Server returned HTML instead of JSON. Make sure the backend is running: cd backend && php artisan serve'
    );
  }
  try {
    return text ? JSON.parse(text) : null;
  } catch {
    throw new Error('Invalid server response');
  }
}

/**
 * Calls the API and returns its JSON (null for 204). JSON `body` or multipart `form`.
 * Throws the server's error message, or `fallback`.
 */
export async function apiCall(path, { method = 'GET', body, form, fallback = 'Request failed' } = {}) {
  const options = { method };
  if (form) options.body = form;
  else if (body !== undefined) {
    options.headers = { 'Content-Type': 'application/json' };
    options.body = JSON.stringify(body);
  }
  const res = await baseFetch(`${API_URL}${path}`, options);
  // 413 comes from the host itself (e.g. Vercel's 4.5 MB body limit), before the API can answer.
  if (res.status === 413) throw new Error('File is too large');
  if (!res.ok) {
    const err = await parseJsonResponse(res).catch(() => null);
    throw new Error(err?.error || fallback);
  }
  return res.status === 204 ? null : parseJsonResponse(res);
}

export default baseFetch;
