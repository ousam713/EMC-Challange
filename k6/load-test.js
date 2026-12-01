import { publicJourney, clientJourney, librarianJourney } from './lib/journeys.js';
import { ensureClientLogin, ensureLibrarianLogin } from './lib/auth.js';
import { discoverEditionIds } from './lib/discovery.js';

/**
 * LOAD TEST
 *
 * Simulates the expected normal traffic of the médiathèque: mostly adhérents
 * (clients) browsing the catalogue, a few librarians and anonymous visitors.
 * The goal is to verify the application stays within acceptable latency and
 * error-rate budgets under normal conditions.
 *
 * Run:
 *   k6 run k6/load-test.js
 *   BASE_URL=http://127.0.0.1:8080 k6 run k6/load-test.js
 */
export const options = {
  scenarios: {
    anonymous: {
      executor: 'ramping-vus',
      exec: 'anonymous',
      startVUs: 0,
      stages: [
        { duration: '30s', target: 10 },
        { duration: '2m', target: 10 },
        { duration: '20s', target: 0 },
      ],
      gracefulRampDown: '10s',
      tags: { scenario: 'anonymous' },
    },
    clients: {
      executor: 'ramping-vus',
      exec: 'clients',
      startVUs: 0,
      stages: [
        { duration: '30s', target: 15 },
        { duration: '2m', target: 15 },
        { duration: '20s', target: 0 },
      ],
      gracefulRampDown: '10s',
      tags: { scenario: 'clients' },
    },
    librarians: {
      executor: 'ramping-vus',
      exec: 'librarians',
      startVUs: 0,
      stages: [
        { duration: '30s', target: 5 },
        { duration: '2m', target: 5 },
        { duration: '20s', target: 0 },
      ],
      gracefulRampDown: '10s',
      tags: { scenario: 'librarians' },
    },
  },
  thresholds: {
    http_req_failed: ['rate<0.01'],
    http_req_duration: ['p(95)<1000', 'p(99)<2000'],
    checks: ['rate>0.99'],
  },
};

export function setup() {
  return { editionIds: discoverEditionIds() };
}

export function anonymous() {
  publicJourney();
}

export function clients(data) {
  if (ensureClientLogin()) {
    clientJourney(data.editionIds);
  }
}

export function librarians(data) {
  if (ensureLibrarianLogin()) {
    librarianJourney(data.editionIds);
  }
}
