import { publicJourney, clientJourney, librarianJourney } from './lib/journeys.js';
import { ensureClientLogin, ensureLibrarianLogin } from './lib/auth.js';
import { discoverEditionIds } from './lib/discovery.js';

/**
 * STRESS TEST
 *
 * Pushes the application well beyond its expected load to find the breaking
 * point (where latency explodes or errors appear). VUs ramp step by step to
 * 200. Thresholds are deliberately relaxed: the goal is to observe degradation,
 * not to pass a strict budget.
 *
 * Run:
 *   k6 run k6/stress-test.js
 */
export const options = {
  scenarios: {
    stress: {
      executor: 'ramping-vus',
      exec: 'mixed',
      startVUs: 0,
      stages: [
        { duration: '1m', target: 50 },
        { duration: '1m', target: 50 },
        { duration: '1m', target: 100 },
        { duration: '1m', target: 100 },
        { duration: '2m', target: 200 },
        { duration: '1m', target: 0 },
      ],
      gracefulRampDown: '15s',
      tags: { scenario: 'stress' },
    },
  },
  thresholds: {
    http_req_failed: ['rate<0.10'],
    http_req_duration: ['p(95)<3000', 'p(99)<6000'],
    checks: ['rate>0.90'],
  },
};

export function setup() {
  return { editionIds: discoverEditionIds() };
}

export function mixed(data) {
  const slot = __VU % 10;

  if (slot < 6) {
    publicJourney();
    return;
  }

  if (slot < 9) {
    if (ensureClientLogin()) {
      clientJourney(data.editionIds);
    } else {
      publicJourney();
    }
    return;
  }

  if (ensureLibrarianLogin()) {
    librarianJourney(data.editionIds);
  } else {
    publicJourney();
  }
}
