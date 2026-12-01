// Amanah P2P v2: build theme.css (Tailwind v4 + data-mode/data-theme) from tokens.json.
// Usage: node build-theme.mjs [path/to/tokens.json] [out.css]
// Copy this file and tokens.json into the app (e.g. resources/design/) and run it in your build.
import { readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, resolve } from 'node:path';

const here = dirname(fileURLToPath(import.meta.url));
const src = process.argv[2] || resolve(here, '../tokens.json');
const out = process.argv[3] || resolve(here, 'theme.css');
const tk = JSON.parse(readFileSync(src, 'utf8'));
const T = tk.color.themes.map((t) => t.id);
const v = (t, th) => (typeof t.value === 'string' ? t.value : (t.value[th] ?? t.value[T[0]]));
const resolveVal = (x) => (x.startsWith('{') ? `var(--${x.slice(1, -1)})` : x);

const css = ['/* Amanah P2P v2 — generated from tokens.json by exports/build-theme.mjs. Do not edit by hand. */', '',
  '/* 1. Register every colour token so mode and theme changes interpolate (cross-fade). */'];
for (const t of tk.color.tokens) {
  const iv = v(t, T[0]);
  if (iv.startsWith('{')) continue;
  css.push(`@property --${t.name} { syntax: "<color>"; inherits: true; initial-value: ${iv}; }`);
}
const sel = {
  [T[0]]: ':root, [data-mode="conventional"][data-theme="light"]',
  [T[1]]: '[data-mode="shariah"][data-theme="light"]',
  [T[2]]: '[data-mode="conventional"][data-theme="dark"]',
  [T[3]]: '[data-mode="shariah"][data-theme="dark"]',
};
css.push('', '/* 2. The four combinations. Always set both attributes on <html> (or on a subtree to scope a preview). */');
for (const th of T) {
  css.push(sel[th] + ' {');
  css.push(`  color-scheme: ${th.includes('dark') ? 'dark' : 'light'};`);
  for (const t of tk.color.tokens) css.push(`  --${t.name}: ${resolveVal(v(t, th))};`);
  for (const t of tk.shadow.tokens) css.push(`  --${t.name}: ${t.value[th]};`);
  css.push('}');
}
css.push('', ':root {');
for (const fam of ['spacing', 'radius', 'duration', 'easing', 'blur', 'zIndex', 'scale']) for (const t of tk[fam].tokens) css.push(`  --${t.name}: ${t.value};`);
css.push(`  --font-sans: ${tk.type.families.sans};`);
const names = tk.color.tokens.filter((t) => !v(t, T[0]).startsWith('{')).map((t) => t.name);
css.push('  transition-property: ' + names.map((n) => '--' + n).join(', ') + ';');
css.push('  transition-duration: var(--duration-slow);', '  transition-timing-function: var(--easing-standard);', '}', '');
css.push('/* 3. The canvas: soft grey (Conventional) or pale sage (Shariah) gradient behind floating tiles. */', 'body {',
  '  background: var(--canvas) linear-gradient(180deg, var(--canvas-top), var(--canvas)) 0 0 / 100% 480px no-repeat;', '  color: var(--ink);',
  '  font-family: var(--font-sans);', '  -webkit-font-smoothing: antialiased;', '}', '.amn-num, .tabular-nums { font-variant-numeric: tabular-nums; }', '');
css.push('/* 4. Tailwind v4: expose tokens as utilities (bg-surface, text-ink-muted, rounded-xl, shadow-card, ease-spring-smooth …). */', '@theme inline {');
for (const t of tk.color.tokens) css.push(`  --color-${t.name}: var(--${t.name});`);
css.push('  --font-sans: var(--font-sans);');
for (const t of tk.radius.tokens) css.push(`  --radius-${t.name.slice(7)}: var(--${t.name});`);
for (const t of tk.shadow.tokens) css.push(`  --shadow-${t.name.slice(7)}: var(--${t.name});`);
for (const t of tk.easing.tokens) css.push(`  --ease-${t.name.slice(7)}: var(--${t.name});`);
for (const t of tk.blur.tokens) css.push(`  --blur-${t.name.slice(5)}: var(--${t.name});`);
for (const g of tk.type.groups) for (const s of g.styles) {
  css.push(`  --text-${s.name}: ${s.fontSize};`, `  --text-${s.name}--line-height: ${s.lineHeight};`, `  --text-${s.name}--font-weight: ${s.fontWeight};`);
  if (s.letterSpacing) css.push(`  --text-${s.name}--letter-spacing: ${s.letterSpacing};`);
}
css.push('}', '', '/* 5. Fonts (self-host the Fontsource files, or `import "@fontsource-variable/geist"`). */');
for (const f of tk.type.fonts) css.push(`@font-face { font-family: "${f.family}"; font-style: normal; font-display: swap; font-weight: ${f.weight}; src: url("../fonts/${f.file.split('/').pop()}") format("woff2-variations"); unicode-range: ${f.unicodeRange}; }`);
css.push('', '@media (prefers-reduced-motion: reduce) {', '  *, *::before, *::after { animation-duration: 0.01ms !important; animation-iteration-count: 1 !important; scroll-behavior: auto !important; }', '}');
writeFileSync(out, css.join('\n') + '\n');
console.log(`wrote ${out} (${css.length} lines)`);
