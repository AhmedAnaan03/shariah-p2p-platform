/**
 * The landing page's mode choice (PB-64; "Preview a mode" in the "Two modes" section since PB-67).
 *
 * The mode lives where it does everywhere else, in <html data-mode> (lib/mode.js): the theme's
 * CSS re-points every colour token, and the page's wording follows the attribute through
 * usePlatformMode. On top of that the choice is remembered for the visit in a session cookie,
 * which the server reads to paint the next visit to `/` in the same mode (no flash) and copies
 * into the session at registration (App\Support\LandingMode).
 */
import { normaliseMode, writeDocumentMode } from '../lib/mode';
import { writeCookie } from '../lib/cookies';

export const LANDING_MODE_COOKIE = 'landing_mode';

/** Remember the mode for the visit. False if the browser refused the cookie; the page carries on. */
export function rememberLandingMode(mode, doc = globalThis.document) {
    return writeCookie(LANDING_MODE_COOKIE, normaliseMode(mode), {}, doc);
}

/** Switch the page to `mode` and remember it. Returns whether it was remembered. */
export function switchLandingMode(mode, doc = globalThis.document) {
    writeDocumentMode(mode, doc);
    return rememberLandingMode(mode, doc);
}
