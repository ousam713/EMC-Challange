export const BASE_URL = (__ENV.BASE_URL || 'http://127.0.0.1:8080').replace(/\/+$/, '');
export const ORIGIN = BASE_URL;
export const PASSWORD = __ENV.K6_PASSWORD || 'password';

export const ACCOUNTS = {
  clientPrefix: 'client',
  clientDomain: '@mediatheque.test',
  clientFirstIndex: 6,
  clientLastIndex: 120,
  librarian: __ENV.K6_LIBRARIAN_EMAIL || 'librarian1@mediatheque.test',
  librarians: [
    'librarian1@mediatheque.test',
    'librarian2@mediatheque.test',
    'librarian3@mediatheque.test',
  ],
};

export function clientEmail(index) {
  return `${ACCOUNTS.clientPrefix}${String(index).padStart(3, '0')}${ACCOUNTS.clientDomain}`;
}

export function clientEmailForVu(vuId) {
  const span = ACCOUNTS.clientLastIndex - ACCOUNTS.clientFirstIndex + 1;
  return clientEmail(ACCOUNTS.clientFirstIndex + (vuId % span));
}

/**
 * Spreads librarian VUs over the accounts created by the fixtures. Sharing a
 * single session between many VUs serialises requests on the PHP session file
 * lock and produces misleading 60s tail latencies under spike tests.
 */
export function librarianEmailForVu(vuId) {
  if (__ENV.K6_LIBRARIAN_EMAIL) {
    return __ENV.K6_LIBRARIAN_EMAIL;
  }

  return ACCOUNTS.librarians[vuId % ACCOUNTS.librarians.length];
}
