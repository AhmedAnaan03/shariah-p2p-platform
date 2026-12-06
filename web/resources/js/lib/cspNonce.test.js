import { afterEach, describe, expect, it, vi } from 'vitest';

/** PB-44: the page's CSP nonce, for the libraries that add <style> elements at run time. */
describe('cspNonce', () => {
    afterEach(() => {
        vi.unstubAllGlobals();
        vi.resetModules();
    });

    it('TC-44-J01 reads the nonce from the theme script and hands it to get-nonce (Radix)', async () => {
        vi.stubGlobal('document', { querySelector: (selector) => (selector === 'script[nonce]' ? { nonce: 'abc123' } : null) });
        const { CSP_NONCE } = await import('./cspNonce');
        const { getNonce } = await import('get-nonce');

        expect(CSP_NONCE).toBe('abc123');
        expect(getNonce()).toBe('abc123');
    });

    it('TC-44-J02 is undefined while the dev server runs (no nonce on the page) and outside a browser', async () => {
        vi.stubGlobal('document', { querySelector: () => null });
        expect((await import('./cspNonce')).CSP_NONCE).toBeUndefined();

        vi.resetModules();
        vi.stubGlobal('document', undefined);
        expect((await import('./cspNonce')).CSP_NONCE).toBeUndefined();
    });
});
