import http from 'k6/http';
import { check } from 'k6';
import { BASE_URL, ORIGIN, PASSWORD, clientEmailForVu, librarianEmailForVu } from './config.js';

const CSRF_RE = /name="_csrf_token"[^>]*value="([^"]+)"/;

export function extractCsrf(html) {
  const match = CSRF_RE.exec(html || '');
  return match ? match[1] : null;
}

function snapshotCookies() {
  const raw = http.cookieJar().cookiesForURL(BASE_URL);
  const cookies = {};
  Object.keys(raw).forEach((name) => {
    const value = raw[name];
    cookies[name] = Array.isArray(value) ? value[0] : value;
  });
  return cookies;
}

function applyCookies(cookies) {
  if (!cookies) {
    return;
  }
  const jar = http.cookieJar();
  Object.keys(cookies).forEach((name) => {
    if (cookies[name]) {
      jar.set(BASE_URL, name, cookies[name]);
    }
  });
}

/**
 * Performs the Symfony form login and returns the resulting session cookies.
 *
 * Returns null on failure. The cookies are also left in the per-VU cookie jar,
 * but callers should treat the returned snapshot as the source of truth and
 * re-apply it on every iteration: k6 may not keep session cookies alive across
 * iterations, which was silently turning every authenticated request into a
 * 302 back to /login.
 *
 * The application enables Symfony 7.4 stateless "same-origin" CSRF protection,
 * so the POST must carry an Origin (or Referer) header matching the app origin.
 * Otherwise the login is rejected with "Jeton CSRF invalide".
 */
export function login(email, password = PASSWORD) {
  http.cookieJar().clear(BASE_URL);

  const page = http.get(`${BASE_URL}/login`, { tags: { name: 'GET /login' } });
  const token = extractCsrf(page.body);
  if (!token) {
    return null;
  }

  const res = http.post(
    `${BASE_URL}/login`,
    { _username: email, _password: password, _csrf_token: token },
    {
      redirects: 0,
      headers: {
        Origin: ORIGIN,
        Referer: `${BASE_URL}/login`,
      },
      tags: { name: 'POST /login' },
    },
  );

  const location = (res.headers.Location || res.headers.location || '').replace(/\/+$/, '');
  if (res.status !== 302 || location !== ORIGIN) {
    return null;
  }

  const cookies = snapshotCookies();
  return Object.keys(cookies).length ? cookies : null;
}

let clientCookies = null;
let librarianCookies = null;

/**
 * Ensures the VU is authenticated for the current iteration.
 *
 * The cached session cookies are re-applied on every call (cheap) instead of
 * re-authenticating (expensive bcrypt + write traffic). Pass `force = true` to
 * drop the cached session and log in again after a 302 back to /login.
 */
export function ensureClientLogin(vuId = __VU, force = false) {
  if (force) {
    clientCookies = null;
  }

  if (clientCookies) {
    applyCookies(clientCookies);
    return true;
  }

  const cookies = login(clientEmailForVu(vuId));
  check(cookies !== null, { 'client login': (v) => v === true });
  clientCookies = cookies;

  return cookies !== null;
}

export function ensureLibrarianLogin(force = false, vuId = __VU) {
  if (force) {
    librarianCookies = null;
  }

  if (librarianCookies) {
    applyCookies(librarianCookies);
    return true;
  }

  const cookies = login(librarianEmailForVu(vuId));
  check(cookies !== null, { 'librarian login': (v) => v === true });
  librarianCookies = cookies;

  return cookies !== null;
}
