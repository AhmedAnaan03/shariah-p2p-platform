// Builds resources/css/theme.css (Tailwind v4 + data-mode / data-theme) from tokens.json.
//
//   npm run design:tokens        (from web/; `npm run build` runs it first)
//
// Ported from docs/design-system-v2/exports/build-theme.mjs (REDESIGN-1). The output is the
// same as the export's theme.css except for one thing: the export ends with @font-face rules
// that point at its own fonts/ folder. The app loads Geist from @fontsource-variable/geist
// (imported in app.jsx), so those rules are left out here.
//
// buildTheme() is exported so a unit test can check that the committed theme.css is what the
// committed tokens.json produces (resources/js/lib/theme-build.test.js).
import { readFileSync, writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

/** The four combinations, in tokens.json order, and the selector each one is written under. */
const SELECTORS = [
    ':root, [data-mode="conventional"][data-theme="light"]',
    '[data-mode="shariah"][data-theme="light"]',
    '[data-mode="conventional"][data-theme="dark"]',
    '[data-mode="shariah"][data-theme="dark"]',
];

export function buildTheme(tk) {
    const T = tk.color.themes.map((t) => t.id);
    const v = (t, th) => (typeof t.value === 'string' ? t.value : (t.value[th] ?? t.value[T[0]]));
    const resolveVal = (x) => (x.startsWith('{') ? `var(--${x.slice(1, -1)})` : x);

    const css = ['/* Amanah P2P v2: generated from resources/design/tokens.json by build-theme.mjs. Do not edit by hand. */', ''];

    // 1. Register every colour token so a mode or theme change interpolates (cross-fades).
    css.push('/* 1. Register every colour token so mode and theme changes interpolate (cross-fade). */');
    for (const t of tk.color.tokens) {
        const iv = v(t, T[0]);
        if (iv.startsWith('{')) continue;
        css.push(`@property --${t.name} { syntax: "<color>"; inherits: true; initial-value: ${iv}; }`);
    }

    // 2. The four combinations: colours and shadows.
    css.push('', '/* 2. The four combinations. Always set both attributes on <html> (or on a subtree to scope a preview). */');
    T.forEach((th, i) => {
        css.push(`${SELECTORS[i]} {`);
        css.push(`  color-scheme: ${th.includes('dark') ? 'dark' : 'light'};`);
        for (const t of tk.color.tokens) css.push(`  --${t.name}: ${resolveVal(v(t, th))};`);
        for (const t of tk.shadow.tokens) css.push(`  --${t.name}: ${t.value[th]};`);
        css.push('}');
    });

    // Scales shared by all four, plus the colour cross-fade.
    css.push('', ':root {');
    for (const fam of ['spacing', 'radius', 'duration', 'easing', 'blur', 'zIndex', 'scale']) {
        for (const t of tk[fam].tokens) css.push(`  --${t.name}: ${t.value};`);
    }
    css.push(`  --font-sans: ${tk.type.families.sans};`);
    const names = tk.color.tokens.filter((t) => !v(t, T[0]).startsWith('{')).map((t) => t.name);
    css.push('  transition-property: ' + names.map((n) => '--' + n).join(', ') + ';');
    css.push('  transition-duration: var(--duration-slow);', '  transition-timing-function: var(--easing-standard);', '}', '');

    // 3. The canvas.
    css.push(
        '/* 3. The canvas: soft grey (Conventional) or pale sage (Shariah) gradient behind floating tiles. */',
        'body {',
        '  background: var(--canvas) linear-gradient(180deg, var(--canvas-top), var(--canvas)) 0 0 / 100% 480px no-repeat;',
        '  color: var(--ink);',
        '  font-family: var(--font-sans);',
        '  -webkit-font-smoothing: antialiased;',
        '}',
        '.amn-num, .tabular-nums { font-variant-numeric: tabular-nums; }',
        '',
    );

    // 4. Tailwind utilities.
    css.push('/* 4. Tailwind v4: expose tokens as utilities (bg-surface, text-ink-muted, rounded-xl, shadow-card, ease-spring-smooth …). */', '@theme inline {');
    for (const t of tk.color.tokens) css.push(`  --color-${t.name}: var(--${t.name});`);
    css.push('  --font-sans: var(--font-sans);');
    for (const t of tk.radius.tokens) css.push(`  --radius-${t.name.slice(7)}: var(--${t.name});`);
    for (const t of tk.shadow.tokens) css.push(`  --shadow-${t.name.slice(7)}: var(--${t.name});`);
    for (const t of tk.easing.tokens) css.push(`  --ease-${t.name.slice(7)}: var(--${t.name});`);
    for (const t of tk.blur.tokens) css.push(`  --blur-${t.name.slice(5)}: var(--${t.name});`);
    for (const g of tk.type.groups) {
        for (const s of g.styles) {
            css.push(`  --text-${s.name}: ${s.fontSize};`, `  --text-${s.name}--line-height: ${s.lineHeight};`, `  --text-${s.name}--font-weight: ${s.fontWeight};`);
            if (s.letterSpacing) css.push(`  --text-${s.name}--letter-spacing: ${s.letterSpacing};`);
        }
    }
    css.push('}', '');

    // 5. Reduced motion: CSS animations end at once. Transitions (the colour cross-fade) stay.
    // PB-65: the user's setting overrides the device: <html data-motion="reduce"> always reduces,
    // data-motion="full" never does, and with neither the device's setting decides.
    const stop = '{ animation-duration: 0.01ms !important; animation-iteration-count: 1 !important; scroll-behavior: auto !important; }';
    css.push(
        '@media (prefers-reduced-motion: reduce) {',
        `  :root:not([data-motion="full"]) *, :root:not([data-motion="full"]) *::before, :root:not([data-motion="full"]) *::after ${stop}`,
        '}',
        `:root[data-motion="reduce"] *, :root[data-motion="reduce"] *::before, :root[data-motion="reduce"] *::after ${stop}`,
    );

    return css.join('\n') + '\n';
}

// CLI: node build-theme.mjs [tokens.json] [out.css]
if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    const here = dirname(fileURLToPath(import.meta.url));
    const src = process.argv[2] || resolve(here, 'tokens.json');
    const out = process.argv[3] || resolve(here, '../css/theme.css');
    writeFileSync(out, buildTheme(JSON.parse(readFileSync(src, 'utf8'))));
    console.log(`wrote ${out}`);
}
