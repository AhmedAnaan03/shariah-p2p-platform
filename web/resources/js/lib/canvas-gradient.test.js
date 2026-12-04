import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const read = (path) => readFileSync(fileURLToPath(new URL(path, import.meta.url)), 'utf8');
const tokens = JSON.parse(read('../../design/tokens.json'));
const theme = read('../../css/theme.css');
const landing = read('../components/landing/landing.css');

const COMBINATIONS = ['conventional-light', 'shariah-light', 'conventional-dark', 'shariah-dark'];
const GRADIENT = 'background: var(--canvas) linear-gradient(180deg, var(--canvas-top), var(--canvas)) 0 0 / 100% 480px no-repeat;';

const token = (name, combination) => tokens.color.tokens.find((t) => t.name === name).value[combination];

function luminance(hex) {
    const [r, g, b] = [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16) / 255);
    const lin = (c) => (c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4);
    return 0.2126 * lin(r) + 0.7152 * lin(g) + 0.0722 * lin(b);
}

function contrast(a, b) {
    const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x);
    return (hi + 0.05) / (lo + 0.05);
}

/** The CSS block of one combination in the generated theme.css. */
function block(combination) {
    const [mode, scheme] = combination.split('-');
    const start = theme.indexOf(`[data-mode="${mode}"][data-theme="${scheme}"] {`);
    return theme.slice(start, theme.indexOf('}', start));
}

/**
 * ACCOUNTS-2 bug: the canvas gradient (blue in conventional mode, sage in Shariah) did not show
 * in light mode. Nothing covered the body; the light top stops were within 1.08:1 of the canvas,
 * so the gradient was there but invisible under the tiles. These tests keep it painted and
 * visible in all four combinations, and keep the subtitle on it readable.
 */
describe('the canvas gradient', () => {
    it('TC-A2-G01 the body paints the gradient from canvas-top to canvas, 480 px tall', () => {
        const body = theme.slice(theme.indexOf('\nbody {'), theme.indexOf('}', theme.indexOf('\nbody {')));
        expect(body).toContain(GRADIENT);
    });

    it('TC-A2-G02 the landing page paints the same gradient on its fixed background layer', () => {
        expect(landing).toContain(GRADIENT);
    });

    it.each(COMBINATIONS)('TC-A2-G03 %s defines both stops in its theme block', (combination) => {
        expect(block(combination)).toContain(`--canvas-top: ${token('canvas-top', combination)};`);
        expect(block(combination)).toContain(`--canvas: ${token('canvas', combination)};`);
    });

    it.each(COMBINATIONS)('TC-A2-G04 %s: the top stop differs from the canvas enough to be seen (at least 1.10:1)', (combination) => {
        expect(contrast(token('canvas-top', combination), token('canvas', combination))).toBeGreaterThanOrEqual(1.1);
    });

    it.each(COMBINATIONS)('TC-A2-G05 %s: the gradient stays quiet (under 1.25:1, never loud)', (combination) => {
        expect(contrast(token('canvas-top', combination), token('canvas', combination))).toBeLessThan(1.25);
    });

    it.each(COMBINATIONS)('TC-A2-G06 %s: ink-muted on canvas-top still passes AA (4.5:1)', (combination) => {
        expect(contrast(token('ink-muted', combination), token('canvas-top', combination))).toBeGreaterThanOrEqual(4.5);
    });

    it('TC-A2-G07 conventional and Shariah light tops are told apart: blue leans blue, sage leans green', () => {
        const rgb = (hex) => [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16));
        const [cr, cg, cb] = rgb(token('canvas-top', 'conventional-light'));
        const [sr, sg, sb] = rgb(token('canvas-top', 'shariah-light'));
        expect(cb).toBeGreaterThan(Math.max(cr, cg));
        expect(sg).toBeGreaterThan(Math.max(sr, sb));
    });
});
