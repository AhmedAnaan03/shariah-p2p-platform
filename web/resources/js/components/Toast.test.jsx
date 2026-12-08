import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { MAX_TOASTS, ToastProvider, toastState } from './Toast';

const push = (state, title, id) => toastState(state, { type: 'push', toast: { tone: 'success', title }, id });
const A = 7;
const B = 9;

describe('Toasts belong to the signed-in user (PB-69)', () => {
    const shownToA = push({ owner: A, toasts: [] }, 'Your phone number has been updated.', 'toast-1');

    it('TC-69-J30 a toast shown to user A is kept while A is signed in', () => {
        expect(shownToA.toasts.map((toast) => toast.title)).toEqual(['Your phone number has been updated.']);
        expect(toastState(shownToA, { type: 'owner', owner: A })).toBe(shownToA);
    });

    it('TC-69-J31 signing out (no user) clears every toast', () => {
        expect(toastState(shownToA, { type: 'owner', owner: null })).toEqual({ owner: null, toasts: [] });
    });

    it('TC-69-J32 another user signing in (session ended some other way) clears every toast', () => {
        expect(toastState(shownToA, { type: 'owner', owner: B })).toEqual({ owner: B, toasts: [] });
    });

    it('TC-69-J33 a guest toast does not carry over to the user who signs in', () => {
        const guest = push({ owner: null, toasts: [] }, 'Your password has been reset.', 'toast-1');
        expect(toastState(guest, { type: 'owner', owner: A }).toasts).toEqual([]);
    });

    it('TC-69-J34 at most three show; dismiss and clear still work', () => {
        let state = { owner: A, toasts: [] };
        for (const n of [1, 2, 3, 4]) state = push(state, `Message ${n}`, `toast-${n}`);
        expect(state.toasts.map((toast) => toast.id)).toEqual(['toast-2', 'toast-3', 'toast-4']);
        expect(state.toasts).toHaveLength(MAX_TOASTS);
        expect(toastState(state, { type: 'dismiss', id: 'toast-3' }).toasts.map((toast) => toast.id)).toEqual(['toast-2', 'toast-4']);
        expect(toastState(state, { type: 'clear' }).toasts).toEqual([]);
    });

    it('TC-69-J35 the provider renders for a user and for a guest', () => {
        expect(renderToStaticMarkup(<ToastProvider owner={A}>page</ToastProvider>)).toContain('page');
        expect(renderToStaticMarkup(<ToastProvider>page</ToastProvider>)).toContain('Notifications');
    });

    it('TC-69-J36 nothing in the app keeps toasts or flash messages in localStorage or sessionStorage', () => {
        const root = new URL('..', import.meta.url).pathname;
        const files = [];
        const walk = (dir) => {
            for (const name of readdirSync(dir)) {
                const path = join(dir, name);
                if (statSync(path).isDirectory()) walk(path);
                else if (/\.jsx?$/.test(name) && !/\.test\.jsx?$/.test(name)) files.push(path);
            }
        };
        walk(root);
        expect(files.length).toBeGreaterThan(50);
        const users = files.filter((path) => /\b(localStorage|sessionStorage)\s*(\.\w|\[)/.test(readFileSync(path, 'utf8')));
        expect(users).toEqual([]);
    });
});
