import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

/**
 * PB-65: the platform mode is the user's own setting, changed only by the toggle. In the browser
 * that means only these files may change <html data-mode>:
 *
 *   lib/mode.js                 the helpers themselves (writeDocumentMode, usePlatformMode)
 *   components/ModeScope.jsx    re-applies the server's `mode` prop on every page
 *   components/ModeSwitch.jsx   the toggle (useShariahSwitch), the only user-driven change
 *   landing/*, components/landing/*, pages/Landing.jsx
 *                               the public landing page's "View the platform as" preview, for
 *                               guests (it becomes the account's mode once, at sign-up)
 *   pages/Dev/Design.jsx        the local-only design preview
 *
 * Anything else (a page following the contract picked, a campaign page switching to match its
 * contract) would be automatic switching, which ACCOUNTS-1 did and PB-65 removed.
 */
const ROOT = fileURLToPath(new URL('../', import.meta.url)); // resources/js/

const ALLOWED = [/^lib\/mode\.js$/, /^components\/ModeScope\.jsx$/, /^components\/ModeSwitch\.jsx$/, /^landing\//, /^components\/landing\//, /^pages\/Landing\.jsx$/, /^pages\/Dev\/Design\.jsx$/];

// Ways to change the mode: the helper, the hook's setter, or the attribute itself.
const WRITERS = [/\bwriteDocumentMode\b/, /\buseModePreview\b/, /documentElement\.dataset\.mode\s*=/, /setAttribute\(\s*['"]data-mode['"]/, /\[\s*\w+\s*,\s*set\w*\s*\]\s*=\s*usePlatformMode\(/];

function sourceFiles(dir) {
    return readdirSync(dir).flatMap((name) => {
        const path = join(dir, name);
        if (statSync(path).isDirectory()) return sourceFiles(path);
        return /\.(jsx?|mjs)$/.test(name) && !/\.test\./.test(name) ? [path] : [];
    });
}

describe('who may change the platform mode (PB-65)', () => {
    const files = sourceFiles(ROOT).map((path) => [relative(ROOT, path), readFileSync(path, 'utf8')]);

    it('TC-65-JS-M01 finds the source files', () => {
        expect(files.length).toBeGreaterThan(100);
    });

    it('TC-65-JS-M01b the patterns catch the toggle itself (so they would catch a copy of it)', () => {
        const toggle = files.find(([path]) => path === 'components/ModeSwitch.jsx')[1];
        expect(WRITERS.some((writer) => writer.test(toggle))).toBe(true);
    });

    it('TC-65-JS-M02 nothing but the toggle, the server mode and the landing preview writes data-mode', () => {
        const offenders = files.filter(([path, source]) => !ALLOWED.some((allowed) => allowed.test(path)) && WRITERS.some((writer) => writer.test(source))).map(([path]) => path);
        expect(offenders).toEqual([]);
    });

    it('TC-65-JS-M03 the request form and the campaign pages never switch the mode', () => {
        for (const page of ['pages/Borrower/Campaigns/Create.jsx', 'pages/Investor/Campaigns/Show.jsx', 'pages/Borrower/Campaigns/Show.jsx']) {
            const source = files.find(([path]) => path === page)?.[1];
            expect(source, page).toBeDefined();
            expect(source).not.toMatch(/useModePreview|writeDocumentMode|modeForContract|usePlatformMode/);
        }
    });

    it('TC-65-JS-M04 the old per-contract helpers are gone', async () => {
        const mode = await import('./mode');
        const contracts = await import('./contracts');
        expect(mode.useModePreview).toBeUndefined();
        expect(contracts.modeForContract).toBeUndefined();
    });
});
