import { clientJourney, librarianJourney, publicJourney } from './journeys.js';
import { ensureClientLogin, ensureLibrarianLogin } from './auth.js';

/**
 * Exec helpers shared by the three scenarios.
 *
 * They re-apply the cached session cookies on every iteration and, if a
 * protected request still gets bounced to /login, re-authenticate once and
 * replay the journey so the recorded result reflects the app, not a stale
 * client-side session.
 *
 * They return true when an authenticated journey was executed, false when the
 * VU could not authenticate (callers may then fall back to public browsing).
 */

export function runPublicJourney() {
  publicJourney();
  return true;
}

export function runClientJourney(editionIds) {
  if (!ensureClientLogin()) {
    return false;
  }

  if (clientJourney(editionIds)) {
    return true;
  }

  if (!ensureClientLogin(__VU, true)) {
    return false;
  }

  clientJourney(editionIds);
  return true;
}

export function runLibrarianJourney(editionIds) {
  if (!ensureLibrarianLogin()) {
    return false;
  }

  if (librarianJourney(editionIds)) {
    return true;
  }

  if (!ensureLibrarianLogin(true)) {
    return false;
  }

  librarianJourney(editionIds);
  return true;
}
