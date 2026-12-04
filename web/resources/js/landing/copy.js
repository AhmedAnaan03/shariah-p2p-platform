/**
 * The landing page's wording (PB-64), from copy.json, resolved for one mode.
 *
 * copy.json holds every string once. A value that differs by mode is an object with exactly the
 * keys `conventional` and `shariah`; `null` there means "nothing in this mode" (the conventional
 * loan's interest points are simply not rendered in the Shariah view, so they are not in the DOM
 * either). An object with only those two keys is always read as a pair, so a list of labels for
 * the two modes is written as an array instead. `copyFor(mode)` walks the whole tree and keeps one branch, so components read plain
 * strings and arrays and can never show the other mode's wording by accident.
 *
 * LandingWordingTest (PHP) resolves the same file the same way and runs the Shariah result
 * through RiskWording::bannedWordsIn.
 */
import COPY from './copy.json';

export const MODES = ['conventional', 'shariah'];

/** True for a { conventional, shariah } pair. */
export function isModePair(value) {
    if (value === null || typeof value !== 'object' || Array.isArray(value)) return false;
    const keys = Object.keys(value).sort();
    return keys.length === 2 && keys[0] === 'conventional' && keys[1] === 'shariah';
}

/** `value` with every mode pair replaced by its `mode` branch, recursively. */
export function resolveMode(value, mode) {
    if (isModePair(value)) {
        return resolveMode(value[mode === 'shariah' ? 'shariah' : 'conventional'], mode);
    }
    if (Array.isArray(value)) {
        return value.map((item) => resolveMode(item, mode));
    }
    if (value !== null && typeof value === 'object') {
        return Object.fromEntries(Object.entries(value).map(([key, item]) => [key, resolveMode(item, mode)]));
    }
    return value;
}

const cache = new Map();

/** The whole copy for one mode (cached: it never changes while the page is open). */
export function copyFor(mode) {
    const key = mode === 'shariah' ? 'shariah' : 'conventional';
    if (!cache.has(key)) {
        cache.set(key, resolveMode(COPY, key));
    }
    return cache.get(key);
}

/** Every string in a resolved copy tree, for the wording tests. */
export function allStrings(value) {
    if (typeof value === 'string') return [value];
    if (Array.isArray(value)) return value.flatMap(allStrings);
    if (value !== null && typeof value === 'object') return Object.values(value).flatMap(allStrings);
    return [];
}

/**
 * Registration from the landing page (PB-64; account types since ACCOUNTS-2): "Start investing"
 * pre-selects an Individual account, the only kind that invests; "Apply for financing" shows
 * both cards and says Individuals can also invest while SMEs only borrow, and an Individual who
 * came this way lands on Apply for financing once verified (RegisterController, signup_intent).
 */
export const REGISTER_INVESTOR = '/register?type=individual';
export const REGISTER_BORROWER = '/register?intent=financing';
