import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';
import { buildTheme } from '../../design/build-theme.mjs';

const read = (path) => readFileSync(fileURLToPath(new URL(path, import.meta.url)), 'utf8');
const tokens = JSON.parse(read('../../design/tokens.json'));
const committed = read('../../css/theme.css');

/** REDESIGN-1: theme.css is generated from tokens.json by `npm run design:tokens`. */
describe('theme.css build', () => {
    it('TC-R1-T01 the committed theme.css is exactly what tokens.json produces (no hand edits, not stale)', () => {
        expect(committed).toBe(buildTheme(tokens));
    });

    it.each([
        ['conventional', 'light'],
        ['shariah', 'light'],
        ['conventional', 'dark'],
        ['shariah', 'dark'],
    ])('TC-R1-T02 has a block for data-mode="%s" data-theme="%s"', (mode, theme) => {
        expect(committed).toContain(`[data-mode="${mode}"][data-theme="${theme}"] {`);
    });

    it('TC-R1-T03 registers every literal colour token with @property, so a switch cross-fades', () => {
        const literal = tokens.color.tokens.filter((t) => !Object.values(t.value).some((v) => String(v).startsWith('{')));
        for (const t of literal) {
            expect(committed).toContain(`@property --${t.name} { syntax: "<color>"`);
        }
        expect(literal.length).toBeGreaterThan(40);
    });

    it('TC-R1-T04 cross-fades the colours over duration-slow (320 ms) with easing-standard', () => {
        expect(committed).toContain('transition-duration: var(--duration-slow);');
        expect(committed).toContain('transition-timing-function: var(--easing-standard);');
        expect(committed).toContain('--duration-slow: 320ms;');
    });

    it('TC-R1-T05 keeps the cross-fade under reduced motion: only CSS animations are cut', () => {
        const reduced = committed.slice(committed.indexOf('@media (prefers-reduced-motion: reduce)'));
        expect(reduced).toContain('animation-duration: 0.01ms');
        expect(reduced).not.toContain('transition');
    });

    it('TC-R1-T06 redefines the radius scale (rounded-xl is 24 px) and adds the pill', () => {
        expect(committed).toContain('--radius-xl: 24px;');
        expect(committed).toContain('--radius-pill: 999px;');
    });

    it('TC-R1-T07 leaves out the export\'s @font-face rules: Geist comes from @fontsource-variable/geist', () => {
        expect(committed).not.toContain('@font-face');
        expect(committed).toContain('--font-sans: "Geist Variable"');
    });

    it('TC-R1-T08 a changed token changes the output (the test above would catch a stale file)', () => {
        const changed = structuredClone(tokens);
        changed.color.tokens.find((t) => t.name === 'canvas').value['conventional-light'] = '#000000';
        expect(buildTheme(changed)).not.toBe(committed);
    });
});
