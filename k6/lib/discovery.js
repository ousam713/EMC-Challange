import http from 'k6/http';
import { BASE_URL, ACCOUNTS } from './config.js';
import { login } from './auth.js';

const EDITION_LINK_RE = /\/librarian\/books\/(\d+)/g;

function fallbackIds() {
  return Array.from({ length: 20 }, (_, i) => i + 1);
}

/**
 * Logs in as a librarian during setup() and extracts real edition ids from the
 * catalogue page, so journeys always target existing records (ids are not
 * sequential after fixtures are reloaded).
 */
export function discoverEditionIds() {
  if (!login(ACCOUNTS.librarian)) {
    return fallbackIds();
  }

  const res = http.get(`${BASE_URL}/librarian/books`, {
    redirects: 0,
    tags: { name: 'GET /librarian/books (discovery)' },
  });

  const ids = [];
  const body = res.body || '';
  let match;
  while ((match = EDITION_LINK_RE.exec(body)) !== null) {
    const id = parseInt(match[1], 10);
    if (!ids.includes(id)) {
      ids.push(id);
    }
  }

  return ids.length ? ids : fallbackIds();
}
