import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

/**
 * REDESIGN-2: legacy-aliases.css is gone, so a design system v1 token name in the source would
 * now produce no CSS at all (Tailwind skips classes it has no theme value for) and fail silently.
 * This test fails on any of them, in every page, component, helper and stylesheet.
 */
const ROOT = fileURLToPath(new URL('../../', import.meta.url)); // resources/

const V1_COLOURS = [
    'bg', 'surface-subtle', 'band', 'band-hover', 'border', 'border-subtle', 'border-strong', 'border-control',
    'text', 'text-secondary', 'text-muted', 'text-placeholder', 'icon', 'link',
    'primary', 'primary-hover', 'primary-pressed', 'primary-fg', 'primary-subtle', 'primary-muted', 'primary-ink',
    'accent-soft', 'nav-active', 'nav-active-ink', 'overlay', 'pattern',
    ...['success', 'warning', 'danger', 'info', 'neutral'].flatMap((tone) => [`${tone}-bg`, `${tone}-border`]),
    'neutral', ...['a', 'b', 'c', 'd', 'e'].map((g) => `risk-${g}-ink`),
    'chart-6', 'chart-grid', 'chart-axis', 'chart-raise', 'chart-lower', 'chart-received', 'chart-expected', 'chart-late',
];
const PREFIXES = 'bg|text|border|ring|fill|stroke|outline|decoration|divide|caret|accent|placeholder|from|to|via|shadow';
const escape = (s) => s.replace(/[-]/g, '\\-');

export const V1_PATTERNS = [
    // Colour utilities (hover:bg-primary, text-text-muted/50 …) and raw variables.
    // (shadow-overlay is v2's modal elevation, not the v1 `overlay` colour.)
    new RegExp(`(?<![\\w-])(?!shadow-overlay)(?:${PREFIXES})-(?:${V1_COLOURS.map(escape).join('|')})(?=(?:/\\d+)?(?![\\w-]))`),
    new RegExp(`var\\(--color-(?:${V1_COLOURS.map(escape).join('|')})\\)`),
    // Type, shadow, easing and z-index names v2 doesn't have.
    /(?<![\w-])text-(?:display|h[1-4]|body-sm|label|overline|figure|figure-lg|figure-xl|code)(?![\w-])/,
    /(?<![\w-])shadow-(?:xs|sm|md|lg)(?![\w-])/,
    /(?<![\w-])ease-(?:enter|exit|mode)(?![\w-])/,
    /--(?:duration-(?:moderate|mode|count)|ease-(?:enter|exit|mode)|z-(?:base|sticky|dropdown|drawer|modal)|font-(?:mono|display)|color-band|opacity-pattern)(?![\w-])/,
    /(?<![\w-])(?:font-mono|font-display|backdrop-blur-overlay)(?![\w-])/,
];

function sourceFiles(dir) {
    return readdirSync(dir).flatMap((name) => {
        const path = join(dir, name);
        if (statSync(path).isDirectory()) return sourceFiles(path);
        return /\.(jsx?|css)$/.test(name) && !/\.test\.jsx?$/.test(name) ? [path] : [];
    });
}

describe('no design system v1 token names', () => {
    const files = sourceFiles(join(ROOT, 'js')).concat(sourceFiles(join(ROOT, 'css')));

    it('TC-R2-L01 scans every page, component, helper and stylesheet', () => {
        expect(files.length).toBeGreaterThan(100);
        expect(files.some((f) => f.endsWith('PortalLayout.jsx'))).toBe(true);
        expect(files.some((f) => f.endsWith('app.css'))).toBe(true);
    });

    it('TC-R2-L02 finds none of them', () => {
        const hits = files.flatMap((file) =>
            readFileSync(file, 'utf8')
                .split('\n')
                .flatMap((line, i) => (V1_PATTERNS.some((rx) => rx.test(line)) ? [`${file.slice(ROOT.length)}:${i + 1}: ${line.trim().slice(0, 120)}`] : [])),
        );
        expect(hits).toEqual([]);
    });

    it.each([
        ['bg-primary', true],
        ['hover:text-text-muted', true],
        ['border-border/50', true],
        ['var(--color-chart-raise)', true],
        ['text-h3', true],
        ['shadow-md', true],
        ['font-mono', true],
        ['bg-accent-strong', false],
        ['text-ink-muted', false],
        ['text-figure-fit', false],
        ['shadow-card', false],
        ['border-line', false],
        ['shadow-overlay', false],
        ['bg-overlay', true],
    ])('TC-R2-L03 flags %s: %s', (line, flagged) => {
        expect(V1_PATTERNS.some((rx) => rx.test(line))).toBe(flagged);
    });
});
