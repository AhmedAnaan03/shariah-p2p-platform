// WCAG 2.2 AA contrast check for the design-system v2 tokens, in all four combinations.
//
//   node scripts/check-contrast.mjs              (from web/; npm run check:contrast)
//   node scripts/check-contrast.mjs --failures   only the pairs that fail
//
// Reads resources/design/tokens.json (the source theme.css is generated from), resolves each
// combination's colours (following {alias} references) and checks every foreground/background
// pair a v2 usage note promises (1-Tokens.md, "Contrast"), plus the pairs our own components add.
// Text needs 4.5:1; marks, control borders and the focus ring 3:1. Exits with code 1 if a pair
// fails, so it runs in CI.
//
// REDESIGN-1 replaced the v1 version, which read tailwind-theme.css and checked text on the
// patterned bands; the bands are gone in v2.
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const tokens = JSON.parse(readFileSync(fileURLToPath(new URL('../resources/design/tokens.json', import.meta.url)), 'utf8'));
const THEME_IDS = tokens.color.themes.map((theme) => theme.id);

/** { 'conventional-light': { canvas: '#EEF1F6', ... }, ... } with aliases resolved. */
export const THEMES = Object.fromEntries(
    THEME_IDS.map((id) => {
        const raw = Object.fromEntries(tokens.color.tokens.map((t) => [t.name, typeof t.value === 'string' ? t.value : (t.value[id] ?? t.value[THEME_IDS[0]])]));
        const resolve = (name, seen = new Set()) => {
            const value = raw[name];
            if (value === undefined) throw new Error(`Unknown token ${name}`);
            if (!value.startsWith('{')) return value;
            if (seen.has(name)) throw new Error(`Cycle at ${name}`);
            seen.add(name);
            return resolve(value.slice(1, -1), seen);
        };
        return [id, Object.fromEntries(Object.keys(raw).map((name) => [name, resolve(name)]))];
    }),
);

function parseColour(value) {
    const rgba = value.match(/^rgba?\(\s*(\d+),\s*(\d+),\s*(\d+)(?:,\s*([\d.]+))?\s*\)$/);
    if (rgba) return { r: +rgba[1], g: +rgba[2], b: +rgba[3], a: rgba[4] === undefined ? 1 : +rgba[4] };
    const h = value.replace('#', '');
    const n = h.length === 3 || h.length === 4 ? [...h].map((c) => c + c).join('') : h;
    const [r, g, b] = [0, 2, 4].map((i) => parseInt(n.slice(i, i + 2), 16));
    const a = n.length === 8 ? parseInt(n.slice(6, 8), 16) / 255 : 1;
    return { r, g, b, a };
}

function composite(fg, bg) {
    const mix = (f, b) => Math.round(f * fg.a + b * (1 - fg.a));
    return { r: mix(fg.r, bg.r), g: mix(fg.g, bg.g), b: mix(fg.b, bg.b), a: 1 };
}

function luminance({ r, g, b }) {
    const lin = (c) => {
        const s = c / 255;
        return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
    };
    return 0.2126 * lin(r) + 0.7152 * lin(g) + 0.0722 * lin(b);
}

/** Contrast of fg on bg; a translucent bg sits on `page`, a translucent fg on that. */
export function ratio(fgColour, bgColour, pageColour = '#ffffff') {
    const bg = composite(parseColour(bgColour), parseColour(pageColour));
    const fg = composite(parseColour(fgColour), bg);
    const [l1, l2] = [luminance(fg), luminance(bg)].sort((a, b) => b - a);
    return (l1 + 0.05) / (l2 + 0.05);
}

const TEXT = 4.5;
const NON_TEXT = 3;
const SURFACES = ['surface', 'surface-raised', 'surface-sunken', 'surface-hover'];

// [foreground, backgrounds, minimum, what it is]
export const PAIRS = [
    // 1-Tokens.md, "Contrast": every pair a v2 usage note promises.
    ['ink', ['canvas', 'canvas-top', ...SURFACES], TEXT, 'primary text and figures'],
    ['ink-muted', ['canvas', 'canvas-top', ...SURFACES], TEXT, 'secondary text, table headers, axis labels'],
    ['ink-subtle', ['surface', 'surface-sunken'], TEXT, 'placeholders'],
    ['accent-ink', ['surface', 'surface-sunken'], TEXT, 'links, "See all"'],
    ['control-border', ['surface', 'surface-sunken'], NON_TEXT, 'input, select, checkbox, outline button border'],
    ['danger-ink', ['surface'], TEXT, 'error text under inputs'],
    ['on-accent', ['accent', 'accent-hover'], TEXT, 'text and icons on the accent'],
    ['on-danger', ['danger'], TEXT, 'destructive button label'],
    ['ink', ['accent'], TEXT, 'ink on a highlighted row'],
    ...['success', 'warning', 'danger', 'info', 'neutral'].map((tone) => [`${tone}-ink`, [`${tone}-soft`], TEXT, `${tone} pill and banner text`]),
    ...['success', 'warning', 'danger', 'info'].map((tone) => [tone, ['surface'], NON_TEXT, `${tone} mark (icon, dot)`]),
    ['accent-strong', ['surface'], NON_TEXT, 'progress fill, FundingRing arc, checkbox tick'],
    ['focus-ring', ['surface', 'canvas', 'surface-sunken'], NON_TEXT, 'keyboard focus ring'],
    ['chart-bar', ['surface'], NON_TEXT, 'single-series bar'],
    ['chart-bar-active', ['surface'], NON_TEXT, 'highlighted bar'],
    ...[1, 2, 3, 4, 5].map((n) => [`chart-${n}`, ['surface'], NON_TEXT, `chart series ${n}`]),
    ...['a', 'b', 'c', 'd', 'e'].flatMap((g) => [
        [`risk-${g}`, ['surface'], NON_TEXT, `grade ${g.toUpperCase()} meter`],
        ['ink', [`risk-${g}-soft`], TEXT, `grade ${g.toUpperCase()} letter on its chip`],
    ]),

    // Pairings our components add (REDESIGN-2).
    ['on-accent', ['accent'], TEXT, 'chosen radio card, segmented thumb text, accent alert'],
    ['accent-strong', ['accent'], NON_TEXT, 'chosen radio card ring and radio dot'],
    ['accent-ink', ['surface', 'surface-sunken', 'surface-raised'], TEXT, 'links, received amounts'],
    ...['success', 'warning', 'danger', 'info'].map((tone) => [`${tone}-ink`, ['surface'], TEXT, `banner icon on its round surface ground, ${tone}`]),
    ...['success', 'warning', 'danger', 'info'].map((tone) => [tone, ['surface-raised'], NON_TEXT, `toast icon, ${tone}`]),
    ['surface', ['ink'], TEXT, 'tooltip (inverted)'],
    ['ink', ['surface-sunken', 'line'], TEXT, 'secondary button label, at rest and hovered'],
    ['ink', ['surface-raised'], TEXT, 'segmented thumb, menus, sheets'],
    ['ink-muted', ['surface-sunken'], TEXT, 'table header pill, upcoming step number'],
    ['neutral-ink', ['neutral-soft'], TEXT, 'tab count'],
    ['ink-muted', ['accent'], TEXT, 'inactive label beside the nav pill'],
    ['danger', ['canvas'], NON_TEXT, 'unread dot on the bell'],

    // ACCOUNTS-2: striped and hovered table and list rows, and the filled calendar day cells.
    ...['ink', 'ink-muted', 'accent-ink', 'danger-ink', 'success-ink'].map((fg) => [fg, ['surface-stripe', 'surface-hover-strong'], TEXT, 'text and figures on a striped or hovered row']),
    ['ink-muted', ['canvas-top'], TEXT, 'page subtitle on the top of the canvas gradient'],
    ...['ink', 'ink-muted'].map((fg) => [fg, ['surface-hover', 'surface-hover-strong'], TEXT, 'calendar day number and items, at rest and hovered']),
    ['focus-ring', ['surface-hover', 'surface-hover-strong'], NON_TEXT, "today's ring and keyboard focus on a calendar day"],
];

let failures = 0;
const rows = [];

for (const [themeName, theme] of Object.entries(THEMES)) {
    for (const [fg, bgs, min, what] of PAIRS) {
        for (const bg of bgs) {
            // Every ground sits on the canvas (a surface is opaque, so this only matters for alpha).
            const r = ratio(theme[fg], theme[bg], theme.canvas);
            const ok = r >= min;
            if (!ok) failures++;
            rows.push({ theme: themeName, pair: `${fg} on ${bg}`, ratio: r.toFixed(2), min, ok, what });
        }
    }
}

const onlyFailures = process.argv.includes('--failures');
for (const row of rows) {
    if (onlyFailures && row.ok) continue;
    console.log(`${(row.ok ? 'pass' : 'FAIL').padEnd(5)} ${row.theme.padEnd(18)} ${row.pair.padEnd(36)} ${row.ratio.padStart(5)} (min ${row.min})  ${row.what}`);
}
console.log(`\n${rows.length} pairs checked in ${THEME_IDS.length} combinations, ${failures} below WCAG AA.`);
process.exit(failures ? 1 : 0);
