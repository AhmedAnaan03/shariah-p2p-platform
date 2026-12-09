import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
    announcement,
    createSearch,
    focusPill,
    isApple,
    isSearchable,
    isTypingIn,
    looksLikeReference,
    moveSelection,
    opensPalette,
    paletteOptions,
    shortcutHint,
} from './commandPalette';

// PB-71: the command palette's behaviour, one rule at a time.

describe('the keyboard hint for this device', () => {
    it('TC-71-J04 ⌘K on a Mac, iPhone or iPad; Ctrl K on Windows, Linux, Android and an unknown device', () => {
        expect(shortcutHint({ platform: 'MacIntel' }).label).toBe('⌘K');
        expect(shortcutHint({ platform: 'iPhone' }).label).toBe('⌘K');
        expect(shortcutHint({ platform: 'iPad' }).label).toBe('⌘K');
        expect(shortcutHint({ platform: 'Win32' }).label).toBe('Ctrl K');
        expect(shortcutHint({ platform: 'Linux x86_64' }).label).toBe('Ctrl K');
        expect(shortcutHint({ platform: 'Linux armv8l' }).label).toBe('Ctrl K');
        expect(shortcutHint({}).label).toBe('Ctrl K');
        expect(shortcutHint(null).label).toBe('Ctrl K'); // no navigator at all
    });

    it('TC-71-J05 prefers navigator.userAgentData.platform, falling back to navigator.platform', () => {
        expect(isApple({ userAgentData: { platform: 'macOS' }, platform: 'Win32' })).toBe(true);
        expect(isApple({ userAgentData: { platform: 'Windows' }, platform: 'MacIntel' })).toBe(false);
        expect(isApple({ userAgentData: { platform: '' }, platform: 'MacIntel' })).toBe(true);
        expect(shortcutHint({ platform: 'MacIntel' })).toEqual({ keys: ['⌘', 'K'], label: '⌘K', aria: 'Meta+K' });
        expect(shortcutHint({ platform: 'Win32' })).toEqual({ keys: ['Ctrl', 'K'], label: 'Ctrl K', aria: 'Control+K' });
    });
});

describe('the shortcut', () => {
    const press = (overrides = {}) => ({ key: 'k', metaKey: false, ctrlKey: true, altKey: false, shiftKey: false, repeat: false, defaultPrevented: false, target: { tagName: 'BODY' }, ...overrides });

    it('TC-71-J06 ⌘K or Ctrl K opens it from anywhere that isn’t a text field', () => {
        expect(opensPalette(press())).toBe(true);
        expect(opensPalette(press({ ctrlKey: false, metaKey: true }))).toBe(true);
        expect(opensPalette(press({ key: 'K' }))).toBe(true);
        expect(opensPalette(press({ target: { tagName: 'BUTTON' } }))).toBe(true);
        expect(opensPalette(press({ target: { tagName: 'INPUT', type: 'checkbox' } }))).toBe(true);
    });

    it('TC-71-J07 never fires while typing in another text field', () => {
        for (const target of [
            { tagName: 'INPUT', type: 'text' },
            { tagName: 'INPUT', type: 'search' },
            { tagName: 'INPUT', type: 'email' },
            { tagName: 'INPUT', type: 'password' },
            { tagName: 'INPUT', type: 'number' },
            { tagName: 'INPUT', type: '' },
            { tagName: 'TEXTAREA' },
            { tagName: 'SELECT' },
            { tagName: 'DIV', isContentEditable: true },
        ]) {
            expect(isTypingIn(target)).toBe(true);
            expect(opensPalette(press({ target }))).toBe(false);
        }
    });

    it('TC-71-J08 other keys and combinations don’t open it', () => {
        expect(opensPalette(press({ ctrlKey: false }))).toBe(false); // K alone
        expect(opensPalette(press({ key: 'j' }))).toBe(false);
        expect(opensPalette(press({ shiftKey: true }))).toBe(false);
        expect(opensPalette(press({ altKey: true }))).toBe(false);
        expect(opensPalette(press({ repeat: true }))).toBe(false);
        expect(opensPalette(press({ defaultPrevented: true }))).toBe(false);
        expect(opensPalette(null)).toBe(false);
    });
});

describe('what is searched', () => {
    it('TC-71-J09 two characters or more, or straight away for anything shaped like a reference', () => {
        expect(isSearchable('')).toBe(false);
        expect(isSearchable(' a ')).toBe(false);
        expect(isSearchable('al')).toBe(true);
        expect(looksLikeReference('PLG-7K2Q9D')).toBe(true);
        expect(looksLikeReference('plg 7k2q9d')).toBe(true);
        expect(looksLikeReference('PLG7K2Q9D')).toBe(true);
        expect(looksLikeReference('PLG-7K2Q9')).toBe(false);
        expect(looksLikeReference('pledge')).toBe(false);
    });
});

describe('searching as you type', () => {
    beforeEach(() => vi.useFakeTimers());
    afterEach(() => vi.useRealTimers());

    /** A fetch that answers each request when told to, and records what it was asked. */
    function fakeServer() {
        const calls = [];
        const fetch = vi.fn((query, signal) => {
            let resolve;
            const promise = new Promise((r) => (resolve = r));
            calls.push({ query, signal, answer: (data) => resolve(data) });
            return promise;
        });
        return { fetch, calls };
    }
    const answer = (query) => ({ query, exact: null, groups: [{ key: 'pages', label: 'Pages', results: [{ title: query }] }], total: 1 });

    it('TC-71-J10 waits 200 ms after the last key press, and searches once', async () => {
        const server = fakeServer();
        const search = createSearch({ fetch: server.fetch });

        search.type('a');
        search.type('al');
        await vi.advanceTimersByTimeAsync(150);
        search.type('ali');
        await vi.advanceTimersByTimeAsync(199);
        expect(server.fetch).not.toHaveBeenCalled();
        await vi.advanceTimersByTimeAsync(1);
        expect(server.fetch).toHaveBeenCalledTimes(1);
        expect(server.calls[0].query).toBe('ali');
        search.dispose();
    });

    it('TC-71-J11 a reference and the empty box are searched straight away; one character not at all', async () => {
        const server = fakeServer();
        const search = createSearch({ fetch: server.fetch });

        search.type('PLG-7K2Q9D');
        await vi.advanceTimersByTimeAsync(0);
        expect(server.calls.map((c) => c.query)).toEqual(['PLG-7K2Q9D']);
        search.type('');
        await vi.advanceTimersByTimeAsync(0);
        expect(server.calls.map((c) => c.query)).toEqual(['PLG-7K2Q9D', '']);
        search.type('a');
        await vi.advanceTimersByTimeAsync(1000);
        expect(server.fetch).toHaveBeenCalledTimes(2);
        expect(search.state.status).toBe('idle');
        search.dispose();
    });

    it('TC-71-J12 cancels the older request, and an older answer never overwrites a newer one', async () => {
        const server = fakeServer();
        const states = [];
        const search = createSearch({ fetch: server.fetch, onChange: (s) => states.push(s) });

        search.type('ali');
        await vi.advanceTimersByTimeAsync(200);
        search.type('alia');
        await vi.advanceTimersByTimeAsync(200);
        const [older, newer] = server.calls;
        expect(older.signal.aborted).toBe(true);
        expect(newer.signal.aborted).toBe(false);

        // The newer answer arrives first, then the older one late.
        newer.answer(answer('alia'));
        await vi.advanceTimersByTimeAsync(0);
        older.answer(answer('ali'));
        await vi.advanceTimersByTimeAsync(0);

        expect(search.state.status).toBe('done');
        expect(search.state.data.query).toBe('alia');
        expect(states.filter((s) => s.data?.query === 'ali')).toEqual([]);
        search.dispose();
    });

    it('TC-71-J13 the loading state shows only once an answer takes longer than 150 ms', async () => {
        const server = fakeServer();
        const search = createSearch({ fetch: server.fetch });

        // A fast answer: no loading state at all.
        search.type('PLG-7K2Q9D');
        await vi.advanceTimersByTimeAsync(0);
        server.calls[0].answer(answer('PLG-7K2Q9D'));
        await vi.advanceTimersByTimeAsync(0);
        await vi.advanceTimersByTimeAsync(500);
        expect(search.state.loading).toBe(false);

        // A slow one: loading after 150 ms, and the previous results stay until it arrives.
        search.type('INS-7K2Q9D');
        await vi.advanceTimersByTimeAsync(149);
        expect(search.state.loading).toBe(false);
        await vi.advanceTimersByTimeAsync(1);
        expect(search.state.loading).toBe(true);
        expect(search.state.data.query).toBe('PLG-7K2Q9D');
        server.calls[1].answer(answer('INS-7K2Q9D'));
        await vi.advanceTimersByTimeAsync(0);
        expect(search.state.loading).toBe(false);
        expect(search.state.data.query).toBe('INS-7K2Q9D');
        search.dispose();
    });

    it('TC-71-J14 the rate limit is a quiet “Slow down”, and an aborted request is not an error', async () => {
        const search = createSearch({ fetch: () => Promise.resolve({ throttled: true }) });
        search.type('PLG-7K2Q9D');
        await vi.advanceTimersByTimeAsync(0);
        expect(search.state.status).toBe('throttled');
        expect(announcement(search.state, [])).toBe('Slow down. Searching again in a moment.');

        const aborted = createSearch({ fetch: () => Promise.reject(Object.assign(new Error('aborted'), { name: 'AbortError' })) });
        aborted.type('PLG-7K2Q9D');
        await vi.advanceTimersByTimeAsync(0);
        expect(aborted.state.status).toBe('searching');
    });
});

describe('moving through the results', () => {
    const data = {
        exact: { ref: 'PLG-7K2Q9D', title: 'Pledge to Reef Fresh' },
        groups: [
            { key: 'records', label: 'Your records', results: [{ ref: 'PLG-7K2Q9D', title: 'Pledge to Reef Fresh' }, { ref: 'TXN-4M8N2P', title: 'Pledge' }] },
            { key: 'pages', label: 'Pages', results: [{ ref: null, title: 'Wallet', url: '/individual/wallet' }] },
        ],
        total: 3,
    };

    it('TC-71-J15 the exact match comes first, isn’t repeated in its group, and “See all results” comes last', () => {
        const { options, exact, groups } = paletteOptions(data, 'PLG-7K2Q9D');
        expect(options.map((o) => o.title)).toEqual(['Pledge to Reef Fresh', 'Pledge', 'Wallet', 'See all results for “PLG-7K2Q9D”']);
        expect(exact.id).toBe('palette-exact');
        expect(groups[0].results.map((o) => o.ref)).toEqual(['TXN-4M8N2P']);
        expect(options.at(-1).url).toBe('/search?q=PLG-7K2Q9D');
        expect(new Set(options.map((o) => o.id)).size).toBe(options.length);
        // No "See all" for the empty box's quick links, or where the page is turned off.
        expect(paletteOptions(data, '').options.at(-1).kind).toBe('result');
        expect(paletteOptions(data, 'reef', { seeAll: false }).options.at(-1).kind).toBe('result');
    });

    it('TC-71-J16 arrow keys move and wrap, Home and End jump, other keys are left to the box', () => {
        expect(moveSelection(-1, 'ArrowDown', 4)).toBe(0);
        expect(moveSelection(0, 'ArrowDown', 4)).toBe(1);
        expect(moveSelection(3, 'ArrowDown', 4)).toBe(0);
        expect(moveSelection(0, 'ArrowUp', 4)).toBe(3);
        expect(moveSelection(2, 'ArrowUp', 4)).toBe(1);
        expect(moveSelection(2, 'Home', 4)).toBe(0);
        expect(moveSelection(1, 'End', 4)).toBe(3);
        expect(moveSelection(1, 'a', 4)).toBeNull();
        expect(moveSelection(-1, 'ArrowDown', 0)).toBeNull();
    });

    it('TC-71-J17 a screen reader hears the number of results, or that there are none', () => {
        const { options } = paletteOptions(data, 'PLG-7K2Q9D');
        expect(announcement({ status: 'done', query: 'PLG-7K2Q9D' }, options)).toBe('3 results');
        expect(announcement({ status: 'done', query: 'zzz' }, [{ kind: 'see-all' }])).toBe('No results');
        expect(announcement({ status: 'done', query: '' }, options.slice(0, 1))).toBe('1 quick link');
        expect(announcement({ status: 'searching', query: 'ali' }, options)).toBe('');
    });
});

describe('closing', () => {
    it('TC-71-J18 focus goes back to the search pill, if it is still on the page', () => {
        const pill = { focus: vi.fn(), isConnected: true };
        expect(focusPill(pill)).toBe(true);
        expect(pill.focus).toHaveBeenCalledWith({ preventScroll: true });

        const gone = { focus: vi.fn(), isConnected: false };
        expect(focusPill(gone)).toBe(false);
        expect(gone.focus).not.toHaveBeenCalled();
        expect(focusPill(null)).toBe(false);
    });
});
