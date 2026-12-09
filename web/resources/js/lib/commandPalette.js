/**
 * The command palette's behaviour (PB-71), apart from React so each rule can be tested on its own:
 * the keyboard hint for this device, which key presses open it, searching as you type (debounced,
 * stale requests cancelled, a loading state that doesn't flicker), moving through the results,
 * and giving focus back to the search pill.
 *
 * The palette never keeps what was searched: no storage, no history (the device may be shared).
 */

/** Wait this long after the last key press before searching. */
export const DEBOUNCE_MS = 200;

/** Show "Searching…" only if an answer takes longer than this, so fast answers don't flicker. */
export const LOADING_DELAY_MS = 150;

/** Shorter text is only searched when it is shaped like a reference. */
export const MIN_LENGTH = 2;

/** A reference number as people type it: CMP-7K2Q9D, cmp 7k2q9d or CMP7K2Q9D (Reference::normalise). */
const REFERENCE = /^[a-z]{3}[-\s]?[0-9a-z]{6}$/i;

export const looksLikeReference = (text) => REFERENCE.test(text.trim());

/** Whether this text is searched: two characters or more, or anything shaped like a reference. */
export const isSearchable = (text) => text.trim().length >= MIN_LENGTH || looksLikeReference(text);

/**
 * Whether this is a Mac, iPhone or iPad: the newer navigator.userAgentData.platform where the
 * browser has it (Chromium), else the older navigator.platform (Safari, Firefox).
 */
export function isApple(nav = globalThis.navigator) {
    const platform = nav?.userAgentData?.platform || nav?.platform || '';
    return /mac|iphone|ipad|ipod|ios/i.test(platform);
}

/**
 * The keyboard hint the search pill shows, and the value of its aria-keyshortcuts.
 *
 *   shortcutHint({ platform: 'MacIntel' })   → { keys: ['⌘', 'K'], label: '⌘K', aria: 'Meta+K' }
 *   shortcutHint({ platform: 'Win32' })      → { keys: ['Ctrl', 'K'], label: 'Ctrl K', aria: 'Control+K' }
 */
export function shortcutHint(nav = globalThis.navigator) {
    return isApple(nav) ? { keys: ['⌘', 'K'], label: '⌘K', aria: 'Meta+K' } : { keys: ['Ctrl', 'K'], label: 'Ctrl K', aria: 'Control+K' };
}

/** Input types a person types text into. A checkbox or a button is not "typing in a text field". */
const TEXT_INPUTS = new Set(['text', 'search', 'email', 'password', 'number', 'tel', 'url', 'date', 'datetime-local', 'month', 'time', 'week']);

/** Whether the key press is happening while typing in a text field. */
export function isTypingIn(target) {
    if (!target || typeof target !== 'object') return false;
    if (target.isContentEditable) return true;
    const tag = (target.tagName ?? '').toLowerCase();
    if (tag === 'textarea' || tag === 'select') return true;
    if (tag === 'input') return TEXT_INPUTS.has((target.type || 'text').toLowerCase());
    return false;
}

/**
 * Whether a keydown opens the palette: ⌘K or Ctrl K (either, on any device), without Shift or
 * Alt, and never while typing in another text field, where Ctrl K or ⌘K may mean something else.
 */
export function opensPalette(event) {
    if (!event || event.defaultPrevented || event.repeat) return false;
    if ((event.key ?? '').toLowerCase() !== 'k') return false;
    if (!(event.metaKey || event.ctrlKey) || event.altKey || event.shiftKey) return false;
    return !isTypingIn(event.target);
}

/**
 * Searching as you type. Each change waits DEBOUNCE_MS (a reference-shaped text is searched
 * straight away), cancels the request still running (AbortController), and only the newest
 * request's answer is ever shown, even if an older one arrives after it.
 *
 *   const search = createSearch({ fetch: (q, signal) => ..., onChange: (state) => ... });
 *   search.type('ali');  search.dispose();
 *
 * state: { query, status: 'idle' | 'searching' | 'done' | 'throttled' | 'error', loading, data }
 *   - loading turns true only once a request has taken LOADING_DELAY_MS;
 *   - data stays on the last answer while a new one is on its way, so the list doesn't blink.
 *
 * `timers` is for the tests (vi.useFakeTimers works too).
 */
export function createSearch({ fetch, onChange, debounce = DEBOUNCE_MS, loadingDelay = LOADING_DELAY_MS, timers = globalThis }) {
    let state = { query: '', status: 'idle', loading: false, data: null };
    let wait = null;
    let slow = null;
    let controller = null;
    let latest = 0;

    const set = (next) => {
        state = { ...state, ...next };
        onChange?.(state);
    };

    const cancel = () => {
        if (wait) timers.clearTimeout(wait);
        if (slow) timers.clearTimeout(slow);
        controller?.abort();
        wait = slow = controller = null;
    };

    const run = (query) => {
        const id = ++latest;
        controller = typeof AbortController === 'undefined' ? null : new AbortController();
        slow = timers.setTimeout(() => id === latest && set({ loading: true }), loadingDelay);

        Promise.resolve()
            .then(() => fetch(query, controller?.signal))
            .then(
                (data) => {
                    if (id !== latest) return; // a newer search has started: this answer is stale
                    timers.clearTimeout(slow);
                    set(data?.throttled ? { status: 'throttled', loading: false } : { status: 'done', loading: false, data });
                },
                (error) => {
                    if (id !== latest || error?.name === 'AbortError') return;
                    timers.clearTimeout(slow);
                    set({ status: 'error', loading: false });
                },
            );
    };

    return {
        get state() {
            return state;
        },
        /** The text in the box has changed. */
        type(text) {
            cancel();
            latest++; // anything still on its way is now stale
            const query = text.trim();
            if (query !== '' && !isSearchable(query)) {
                set({ query: text, status: 'idle', loading: false, data: null });
                return;
            }
            set({ query: text, status: 'searching' });
            // The empty box's quick links and a reference come straight away.
            if (query === '' || looksLikeReference(query)) {
                run(query);
            } else {
                wait = timers.setTimeout(() => run(query), debounce);
            }
        },
        dispose: cancel,
    };
}

/**
 * The palette's options in order: the exact match first, then every group's results, then
 * "See all results" when there is text and a page for it. Each option has a unique `id` for
 * aria-activedescendant.
 */
export function paletteOptions(data, query, { seeAll = true } = {}) {
    const options = [];
    const groups = [];
    const exactRef = data?.exact?.ref ?? null;

    if (data?.exact) options.push({ ...data.exact, id: 'palette-exact', kind: 'exact' });
    for (const group of data?.groups ?? []) {
        const results = group.results.filter((result) => !(exactRef && result.ref === exactRef));
        if (results.length === 0) continue;
        groups.push({
            ...group,
            results: results.map((result, i) => {
                const option = { ...result, id: `palette-${group.key}-${i}`, kind: 'result' };
                options.push(option);
                return option;
            }),
        });
    }
    if (seeAll && query.trim() !== '') {
        options.push({ id: 'palette-see-all', kind: 'see-all', title: `See all results for “${query.trim()}”`, url: seeAllUrl(query) });
    }

    return { options, groups, exact: options[0]?.kind === 'exact' ? options[0] : null };
}

/** The search page for this text. */
export const seeAllUrl = (query) => `/search?q=${encodeURIComponent(query.trim())}`;

/**
 * Where the selection goes on a key press, or null for a key the list doesn't handle. Arrow keys
 * wrap; Home and End jump to the ends.
 */
export function moveSelection(index, key, count) {
    if (count === 0) return null;
    switch (key) {
        case 'ArrowDown':
            return index < 0 || index >= count - 1 ? 0 : index + 1;
        case 'ArrowUp':
            return index <= 0 ? count - 1 : index - 1;
        case 'Home':
            return 0;
        case 'End':
            return count - 1;
        default:
            return null;
    }
}

/** What a screen reader hears after each answer, through the palette's polite live region. */
export function announcement(state, options) {
    if (state.status === 'throttled') return 'Slow down. Searching again in a moment.';
    if (state.status === 'error') return 'Search isn’t available right now.';
    if (state.status !== 'done') return '';
    const count = options.filter((option) => option.kind !== 'see-all').length;
    if (state.query.trim() === '') return `${count} quick ${count === 1 ? 'link' : 'links'}`;
    return count === 0 ? 'No results' : `${count} ${count === 1 ? 'result' : 'results'}`;
}

/**
 * Focus back on the search pill once the palette has closed, however it was opened (the pill, or
 * ⌘K / Ctrl K from anywhere on the page). Returns whether it could.
 */
export function focusPill(pill) {
    if (!pill || pill.isConnected === false || typeof pill.focus !== 'function') return false;
    pill.focus({ preventScroll: true });
    return true;
}

/** The palette's request: a POST, so the text is never in a URL or a server's access log. */
export async function postSuggestions(query, signal, doc = globalThis.document) {
    const token = decodeURIComponent((doc?.cookie ?? '').split('; ').find((c) => c.startsWith('XSRF-TOKEN='))?.slice(11) ?? '');
    const response = await fetch('/search/suggestions', {
        method: 'POST',
        signal,
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': token },
        body: JSON.stringify({ q: query }),
    });
    if (response.status === 429) return { throttled: true };
    if (!response.ok) throw new Error(`Search failed (${response.status})`);
    return response.json();
}
