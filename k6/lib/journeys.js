import http from 'k6/http';
import { check, group, sleep } from 'k6';
import { BASE_URL } from './config.js';

const SEARCH_TERMS = ['a', 'e', 'le', 'roman', 'noir', 'harry', 'science', 'histoire'];
const AUTHOR_TERMS = ['a', 'e', 'm', 'd'];

function pick(list) {
  return list[Math.floor(Math.random() * list.length)];
}

function think() {
  sleep(0.2 + Math.random() * 0.5);
}

function get(path, name, expected = [200]) {
  return http.get(`${BASE_URL}${path}`, {
    redirects: 0,
    tags: { name },
    responseCallback: http.expectedStatuses(...expected),
  });
}

export function publicJourney() {
  group('public browsing', () => {
    const home = get('/', 'GET /', [200, 302]);
    check(home, { 'home responds (<400)': (r) => r.status < 400 });

    const login = get('/login', 'GET /login');
    check(login, { 'login page 200': (r) => r.status === 200 });

    think();
  });
}

/**
 * Runs the authenticated client journey.
 *
 * Returns false when the first protected request was redirected to /login, so
 * the caller can re-authenticate and retry instead of recording a wall of
 * misleading failures.
 */
export function clientJourney(editionIds) {
  return group('client browsing', () => {
    let res = get('/client/dashboard', 'GET /client/dashboard');
    const authenticated = check(res, { 'client dashboard 200': (r) => r.status === 200 });

    res = get('/client/books?page=1', 'GET /client/books');
    check(res, { 'catalogue 200': (r) => r.status === 200 });

    const term = pick(SEARCH_TERMS);
    res = get(`/client/books/search?q=${encodeURIComponent(term)}`, 'GET /client/books/search');
    check(res, { 'catalogue search 200': (r) => r.status === 200 });

    const id = pick(editionIds);
    res = get(`/client/books/${id}`, 'GET /client/books/{id}');
    check(res, { 'edition page 200': (r) => r.status === 200 });

    res = get(`/client/books/${id}/details`, 'GET /client/books/{id}/details');
    check(res, {
      'edition details json': (r) => r.status === 200 && /"success":\s*true/.test(r.body || ''),
    });

    res = get('/client/reservations', 'GET /client/reservations');
    check(res, { 'reservations 200': (r) => r.status === 200 });

    think();

    return authenticated;
  });
}

export function librarianJourney(editionIds) {
  return group('librarian browsing', () => {
    let res = get('/librarian/dashboard', 'GET /librarian/dashboard');
    const authenticated = check(res, { 'librarian dashboard 200': (r) => r.status === 200 });

    res = get('/librarian/books', 'GET /librarian/books');
    check(res, { 'librarian catalogue 200': (r) => r.status === 200 });

    const id = pick(editionIds);
    res = get(`/librarian/books/${id}`, 'GET /librarian/books/{id}');
    check(res, { 'librarian edition 200': (r) => r.status === 200 });

    res = get('/librarian/loans', 'GET /librarian/loans');
    check(res, { 'loans 200': (r) => r.status === 200 });

    const term = pick(AUTHOR_TERMS);
    res = get(`/librarian/api/author/search?q=${encodeURIComponent(term)}`, 'GET /librarian/api/author/search');
    check(res, { 'autocomplete json': (r) => r.status === 200 && /^\s*\[/.test(r.body || '') });

    think();

    return authenticated;
  });
}
