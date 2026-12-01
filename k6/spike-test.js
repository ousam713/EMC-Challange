import { publicJourney, clientJourney, librarianJourney } from './lib/journeys.js';
import { ensureClientLogin, ensureLibrarianLogin } from './lib/auth.js';
import { discoverEditionIds } from './lib/discovery.js';

/**
 * SPIKE TEST
 *
 * Simulates a sudden, short-lived surge of traffic (e.g. an announcement or a
 * campaign): baseline load, an abrupt jump to 150 VUs, a short hold, then an
 * abrupt return to baseline. The goal is to check the app recovers gracefully
 * and does not stay degraded after the spike.
 *
 * Run:
 *   k6 run k6/spike-test.js
 */
export const options = {
  scenarios: {
    spike: {
      executor: 'ramping-vus',
      exec: 'mixed',
      startVUs: 5,
      stages: [
        { duration: '30s', target: 5 },
        { duration: '5s', target: 150 },
        { duration: '1m', target: 150 },
        { duration: '5s', target: 5 },
        { duration: '30s', target: 5 },
        { duration: '10s', target: 0 },
      ],
      gracefulRampDown: '10s',
      tags: { scenario: 'spike' },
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
