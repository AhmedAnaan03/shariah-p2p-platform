# Implementation

This plan migrates the existing Tailwind v4 + React (Inertia) codebase **token-first**. Swap the values under the existing components, then restyle the components, then add motion. Each step ships on its own behind the same markup.

## 0. What you get from this system

| File | Use |
|---|---|
| `tokens.json` | Source of truth: every colour for all four combinations, plus type, spacing, radius, shadow, durations and easings. |
| `exports/build-theme.mjs` | Builds `theme.css` from `tokens.json`. Copy both into the app and run it in the build. |
| `exports/theme.css` | `@property` registrations, the four `[data-mode][data-theme]` blocks, `:root` scales, the canvas, and a Tailwind v4 `@theme inline` block. |
| `fonts/geist-*.woff2` | Geist Variable from Fontsource (OFL). Or install `@fontsource-variable/geist`. |
| `components/index.d.ts` | The component APIs. |
| `components/bundle.js`, `bundle.css` | Reference implementation of every component, driving the previews here. Read it for behaviour and class recipes. Port it into the app's own components. Do not ship it. |

## 1. Tokens (no visual change to layout)

1. Add the files:
   ```
   resources/design/tokens.json
   resources/design/build-theme.mjs   → writes resources/css/theme.css
   ```
   Add `"design:tokens": "node resources/design/build-theme.mjs resources/design/tokens.json resources/css/theme.css"` to `package.json` scripts, and run it before `vite build`.
2. In `resources/css/app.css`:
   ```css
   @import "tailwindcss";
   @import "./theme.css";            /* registers tokens, the four combinations, @theme inline */
   ```
3. Set the attributes **server-side**, so the first paint is correct (no flash). In the Inertia root view (`app.blade.php`):
   ```html
   <html data-mode="{{ $mode }}" data-theme="{{ $theme }}">
   ```
   Share `mode` (from the user's account or the portal) and `theme` (a stored preference, else `light`) through `HandleInertiaRequests::share()`. On the client, `AmanahProvider` keeps the attributes in sync when the user switches. The `@property` transitions cross-fade the switch.
   For "follow system" dark mode, resolve it in a tiny inline script before CSS loads: `if (pref === 'system') document.documentElement.dataset.theme = matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'`.
4. **Alias the old tokens** so nothing breaks while components move over. For each v1 variable, point it at its v2 equivalent in one file, then delete the aliases as components migrate:
   ```css
   /* resources/css/legacy-aliases.css — delete when empty */
   :root { --color-primary: var(--accent-strong); --color-bg: var(--canvas); --color-card: var(--surface); /* … */ }
   ```
5. **Tailwind name collisions:** `theme.css` redefines `--radius-xs…2xl` (so `rounded-xl` becomes 24px, not 12px) and adds `--radius-pill`. Search for `rounded-` usages before merging, and accept or adjust them in the same PR.

Tailwind utilities you now have: `bg-canvas`, `bg-surface`, `bg-surface-sunken`, `text-ink`, `text-ink-muted`, `bg-accent text-on-accent`, `bg-success-soft text-success-ink`, `ring-focus-ring`, `rounded-xl`, `rounded-pill`, `shadow-card`, `shadow-float`, `text-page-title`, `text-money-lg`, `ease-spring-smooth`, `backdrop-blur-backdrop`. Spacing needs no mapping: the 4px scale is Tailwind's default `--spacing: 0.25rem` (`p-7` = 28px card padding, `gap-6` = 24px gutter).

## 2. Type and numbers

1. Load Geist (`import "@fontsource-variable/geist"` in `app.tsx`, or self-host `fonts/`). `--font-sans` already points to it.
2. **Replace monospace figures.** Find every `font-mono` (and `--font-mono` usage) on amounts, percentages, references and dates, and replace it with `tabular-nums`. Keep mono only for code or IDs that are actually code. Grep:
   ```
   rg -n "font-mono|font-family:.*mono" resources/js resources/css
   ```
3. Use one `Money` component (see `Money` in the bundle) for every amount at 28px and larger, so the currency prefix and rolling behave the same everywhere. Table cells can keep `formatMoney()` strings with `tabular-nums text-right`.
4. Page titles use `text-page-title` (`max-md:text-[32px] max-md:leading-9`).

## 3. Components (restyle, keep APIs)

The props in `index.d.ts` are a proposal. Where a v1 prop already exists under another name, keep the v1 name and map it inside the component, so call sites do not change. Order of work, from the largest visual change per hour:

1. **Shell:** `AppShell`, `NavRail` (rail + bottom bar, role item sets in `NAV`), `PageHeader`. Move the rail into an Inertia persistent layout so it does not remount.
2. **Surfaces:** `Card`, `StatCard`, `StatGrid`. Remove card borders and use `shadow-card` and `rounded-xl p-7`.
3. **Data:** `Table` (sunken header pill, no grid lines, 18px row padding, hover rows, sortable headers, search icon button + Filters pill), `StatusBadge` (icon + word, tones), `RiskGrade`, `RiskExplanation`.
4. **Forms:** `Button` (pill, variants), `Input`, `Select`, Checkbox (1px `control-border`, 3:1).
5. **Progress and feedback:** `FundingRing`, `ProgressBar`, `Stepper`, `Alert`/`Banner`, `Toast`, `EmptyState`, `Skeleton`.
6. **Overlays:** `Modal`, `Sheet`.
7. **Charts:** `ChartFrame` (legend, Chart / Table toggle), `DonutChart`, `HorizontalBarChart`, `RepaymentScheduleChart`. If the app uses Recharts, keep it. Map bars to `chart-bar` / `chart-bar-active` with `radius={[999, 999, 0, 0]}`, draw the `chart-track` as a background bar, use `strokeDasharray="4 4"` on `ReferenceLine` in `chart-ref`, and render the tooltip as `content={<TooltipCard/>}`.

Class recipes live in `components/bundle.css` (`.amn-*`). Translate them to Tailwind utilities or keep them as component CSS. Either way, reference only token variables.

## 4. Wording

1. Move product strings into keyed copy files per context (`conventional`, `murabahah`, `mudarabah`). The key list is in **Content rules**.
2. Provide `mode` and `contract` through `AmanahProvider` (from Inertia props: the campaign's or investment's `contract_type`).
3. Add the `lintCopy` unit test and the end-to-end text lint for every Shariah and Mudarabah page. Fail CI on a hit.

## 5. Motion

1. `npm i motion`. Add `resources/js/design/motion.ts` (springs from **Motion**) and wrap the app in `<MotionConfig reducedMotion="user">`.
2. Add the patterns in this order: button press, nav pill (`layoutId`), tabs and segmented indicators, page entry stagger, card hover, modal and sheet, toasts, money roll, progress fill, skeleton.
3. QA every screen with OS *Reduce motion* on. Everything must be instant or fade only.

## 6. Verify

- **Contrast:** re-run the contrast script whenever a colour token changes. Every pair in Token reference → Contrast must pass in all four combinations.
- **Visual regression:** capture each page in Playwright four times (`data-mode` × `data-theme`) at 1280px and 390px.
- **Accessibility:** keyboard-only pass (focus ring visible on every control, tabs work with arrow keys, Escape closes modals and sheets, focus returns to the trigger). Screen-reader pass on tables (`aria-sort`), status pills (text, not colour), charts (`aria-label` summary plus the Table view).
- **Copy lint:** green on every Shariah and Mudarabah page.

## Checklist per migrated screen

- [ ] Canvas gradient visible, tiles borderless with `shadow-card`
- [ ] One `accent` primary action at most
- [ ] Figures `tabular-nums`, amounts right-aligned, no mono
- [ ] Status = icon + word; grades = letter + meter
- [ ] Works in all 4 combinations; mode switch cross-fades
- [ ] Copy lint passes (Shariah / Mudarabah)
- [ ] Reduced motion: instant or fade
