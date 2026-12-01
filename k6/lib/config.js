export const BASE_URL = (__ENV.BASE_URL || 'http://127.0.0.1:8080').replace(/\/+$/, '');
export const ORIGIN = BASE_URL;
export const PASSWORD = __ENV.K6_PASSWORD || 'password';

export const ACCOUNTS = {
  clientPrefix: 'client',
  clientDomain: '@mediatheque.test',
  clientFirstIndex: 6,
  clientLastIndex: 120,
  librarian: __ENV.K6_LIBRARIAN_EMAIL || 'librarian1@mediatheque.test',
};

export function clientEmail(index) {
  return `${ACCOUNTS.clientPrefix}${String(index).padStart(3, '0')}${ACCOUNTS.clientDomain}`;
}

export function clientEmailForVu(vuId) {
  const span = ACCOUNTS.clientLastIndex - ACCOUNTS.clientFirstIndex + 1;
  return clientEmail(ACCOUNTS.clientFirstIndex + (vuId % span));
}
