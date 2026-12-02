import { describe, expect, it, vi } from 'vitest';
import { writeCookie } from './cookies';
import { applyTheme, GUEST_THEME_MAX_AGE, onSystemThemeChange, rememberGuestTheme, resolveTheme, systemTheme } from './theme';

function fakeWindow(dark) {
    const listeners = new Set();
    const query = {
        get matches() {
            return dark;
        },
        addEventListener: (_, fn) => listeners.add(fn),
        removeEventListener: (_, fn) => listeners.delete(fn),
    };
    return {
        matchMedia: vi.fn(() => query),
        setDark(value) {
            dark = value;
            listeners.forEach((fn) => fn());
        },
        listeners,
    };
}

describe('resolveTheme: the most recent change wins', () => {
    it('follows the device when nothing has been chosen (blank)', () => {
        expect(resolveTheme({ choice: null, systemAtChoice: null }, 'dark')).toBe('dark');
        expect(resolveTheme(undefined, 'light')).toBe('light');
    });

    it('keeps the choice while the device still has the setting it had then', () => {
        expect(resolveTheme({ choice: 'dark', systemAtChoice: 'light' }, 'light')).toBe('dark');
        expect(resolveTheme({ choice: 'light', systemAtChoice: 'dark' }, 'dark')).toBe('light');
    });

    it('follows the device once its setting has changed since the choice', () => {
        expect(resolveTheme({ choice: 'light', systemAtChoice: 'light' }, 'dark')).toBe('dark');
        expect(resolveTheme({ choice: 'dark', systemAtChoice: 'dark' }, 'light')).toBe('light');
    });

    it('keeps an older choice saved without a device setting, and ignores invalid values', () => {
        expect(resolveTheme({ choice: 'dark', systemAtChoice: null }, 'light')).toBe('dark');
        expect(resolveTheme({ choice: 'purple', systemAtChoice: 'light' }, 'dark')).toBe('dark');
    });
});

describe('systemTheme, applyTheme and onSystemThemeChange', () => {
    it('reads the device, writes <html>, and reports device changes until stopped', () => {
        const win = fakeWindow(false);
        const doc = { documentElement: { dataset: {} } };
        expect(systemTheme(win)).toBe('light');

        applyTheme('dark', doc);
        expect(doc.documentElement.dataset.theme).toBe('dark');
        applyTheme('purple', doc);
        expect(doc.documentElement.dataset.theme).toBe('dark');

        const seen = [];
        const stop = onSystemThemeChange((theme) => seen.push(theme), win);
        win.setDark(true);
        expect(seen).toEqual(['dark']);
        stop();
        expect(win.listeners.size).toBe(0);
    });
});

/** PB-64: a guest's choice on the landing page, kept in cookies the server shares back. */
describe('rememberGuestTheme and writeCookie', () => {
    function cookieJar() {
        const written = [];
        return {
            written,
            set cookie(value) {
                written.push(value);
            },
        };
    }

    it('TC-64-T01 writes the choice and the device setting for a year (valid)', () => {
        const doc = cookieJar();
        expect(rememberGuestTheme('dark', 'light', doc)).toBe(true);
        expect(doc.written).toEqual([
            `theme_choice=dark; path=/; SameSite=Lax; max-age=${GUEST_THEME_MAX_AGE}`,
            `theme_system_at_choice=light; path=/; SameSite=Lax; max-age=${GUEST_THEME_MAX_AGE}`,
        ]);
        expect(GUEST_THEME_MAX_AGE).toBe(31536000);
    });

    it('TC-64-T02 a cookie with no max-age lasts for the visit only', () => {
        const doc = cookieJar();
        writeCookie('landing_mode', 'shariah', {}, doc);
        expect(doc.written).toEqual(['landing_mode=shariah; path=/; SameSite=Lax']);
    });

    it('TC-64-T03 values are encoded, so a stray character cannot add a cookie attribute (invalid)', () => {
        const doc = cookieJar();
        writeCookie('theme_choice', 'dark; domain=evil.example', {}, doc);
        expect(doc.written[0]).toBe('theme_choice=dark%3B%20domain%3Devil.example; path=/; SameSite=Lax');
    });

    it('TC-64-T04 a browser that blocks cookies, or no document (blank), returns false instead of throwing', () => {
        const blocked = {
            set cookie(_) {
                throw new Error('blocked');
            },
        };
        expect(rememberGuestTheme('dark', 'light', blocked)).toBe(false);
        expect(writeCookie('theme_choice', 'dark', {}, undefined)).toBe(false);
    });
});
