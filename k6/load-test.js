import { runPublicJourney, runClientJourney, runLibrarianJourney } from './lib/runner.js';
import { discoverEditionIds } from './lib/discovery.js';
import { makeHandleSummary } from './lib/summary.js';

/**
 * LOAD TEST
 *
 * Simulates the expected normal traffic of the médiathèque: mostly adhérents
 * (clients) browsing the catalogue, a few librarians and anonymous visitors.
 * The goal is to verify the application stays within acceptable latency and
 * error-rate budgets under normal conditions.
 *
 * Traffic is modelled with an open (arrival-rate) model so throughput stays
 * stable even when the server slows down; a closed VU model hides saturation
 * because VUs simply iterate slower.
 *
 * Run:
 *   k6 run k6/load-test.js
 *   BASE_URL=http://127.0.0.1:8080 k6 run k6/load-test.js
 */
export const options = {
  scenarios: {
    anonymous: {
      executor: 'ramping-arrival-rate',
      exec: 'anonymous',
      startRate: 0,
      timeUnit: '1s',
      stages: [
        { duration: '30s', target: 8 },
        { duration: '2m', target: 8 },
        { duration: '20s', target: 0 },
      ],
      preAllocatedVUs: 10,
      maxVUs: 50,
      tags: { scenario: 'anonymous' },
    },
    clients: {
      executor: 'ramping-arrival-rate',
      exec: 'clients',
      startRate: 0,
      timeUnit: '1s',
      stages: [
        { duration: '30s', target: 3 },
        { duration: '2m', target: 3 },
        { duration: '20s', target: 0 },
      ],
      preAllocatedVUs: 10,
      maxVUs: 40,
      tags: { scenario: 'clients' },
    },
    librarians: {
      executor: 'ramping-arrival-rate',
      exec: 'librarians',
      startRate: 0,
      timeUnit: '1s',
      stages: [
        { duration: '30s', target: 1 },
        { duration: '2m', target: 1 },
        { duration: '20s', target: 0 },
      ],
      preAllocatedVUs: 3,
      maxVUs: 20,
      tags: { scenario: 'librarians' },
    },
  },
  summaryTrendStats: ['avg', 'min', 'med', 'p(90)', 'p(95)', 'p(99)', 'max'],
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
  runPublicJourney();
}

export function clients(data) {
  runClientJourney(data.editionIds);
}

export function librarians(data) {
  runLibrarianJourney(data.editionIds);
}

export const handleSummary = makeHandleSummary('load-test');
