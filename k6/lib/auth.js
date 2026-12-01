import http from 'k6/http';
import { check } from 'k6';
import { BASE_URL, ORIGIN, PASSWORD, ACCOUNTS, clientEmailForVu } from './config.js';

const CSRF_RE = /name="_csrf_token"[^>]*value="([^"]+)"/;

export function extractCsrf(html) {
  const match = CSRF_RE.exec(html || '');
  return match ? match[1] : null;
}

/**
 * Performs the Symfony form login.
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
    return false;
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
  return res.status === 302 && location === ORIGIN;
}

let clientLoggedIn = false;
let librarianLoggedIn = false;

export function ensureClientLogin(vuId = __VU) {
  if (clientLoggedIn) {
    return true;
  }

  const ok = login(clientEmailForVu(vuId));
  check(ok, { 'client login': (v) => v === true });
  if (ok) {
    clientLoggedIn = true;
  }

  return ok;
}

export function ensureLibrarianLogin() {
  if (librarianLoggedIn) {
    return true;
  }

  const ok = login(ACCOUNTS.librarian);
  check(ok, { 'librarian login': (v) => v === true });
  if (ok) {
    librarianLoggedIn = true;
  }

  return ok;
}
