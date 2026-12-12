Amanah P2P is a Shariah-compliant P2P financing and SME crowdinvesting platform in the Maldives, with borrower, investor and admin portals. Version 2 is a calm, minimalist fintech interface: white tiles floating on a soft canvas, one quiet accent, large confident titles and figures that are easy to scan.

Build every screen from these tokens and components. The sections after this one hold the full token tables (**Token reference**), the motion spec (**Motion**), the wording rules (**Content rules**) and the migration plan (**Implementation**).

## Modes and themes

The product has two **modes** and two **themes**, so four combinations. Set both on `<html>`:

```html
<html data-mode="shariah" data-theme="light">
```

| Combination | Canvas | Accent | Ink on accent |
|---|---|---|---|
| Conventional · Light | cool grey `#F0F2F5`, a barely visible cooler top | calm blue tint `#D9E6FF` | `#0B2A5E` |
| Shariah · Light | the same canvas with a pale sage top `#E1ECE5` | pale mint `#D5ECDF` | deep green `#092328` |
| Conventional · Dark | near-black `#0B0D11`, slightly lifted top | deep blue tint `#233658` | `#DCE7FF` |
| Shariah · Dark | green-black `#080F0D`, a faint `#0D1E1A` glow at the top | deep sage `#1B3D33` | `#D3EFDF` |

- On this page each combination is one theme (`conventional-light`, `shariah-light`, `conventional-dark`, `shariah-dark`). In the app, `exports/theme.css` maps the same values onto `data-mode` × `data-theme`.
- The mode is a skin, not a different product. Keep layouts, components and density identical between modes. Only the canvas, the accent, the chart's first series and the **wording** change.
- Every colour token is registered with `@property`. A mode or theme switch cross-fades over `duration-slow` (320ms) with `easing-standard`. Never flash.
- Shariah greens are pale tints of the brand palette `#092328`, `#12544F`, `#2A835F` and `#8BBB92`. Never use a saturated "Islamic green".

## Visual foundations

### Canvas and tiles
- The page is `canvas` with a gradient from `canvas-top`, 480px tall: `var(--canvas) linear-gradient(180deg, var(--canvas-top), var(--canvas)) 0 0 / 100% 480px no-repeat`. Only the page title, its subtitle and the header chips sit directly on the canvas.
- Everything else lives on **tiles**: `surface`, `radius-xl` (24px), `shadow-card` and `space-7` (28px) padding. Tiles have no border. Use `radius-2xl` (28px) for hero tiles and bottom sheets.
- Use `surface-sunken` for things set into a tile: the table header pill, input grounds, segmented tracks, term boxes and icon-button grounds.
- Leave space. The gutter between tiles is `space-6` (24px). The gap from page title to the first tiles is `space-8`. Page padding is `space-10` on desktop and `space-4` on mobile.
- Floating layers (tooltips, menus, toasts, modals) use `surface-raised` with `shadow-float` or `shadow-overlay`. In the dark themes `surface-raised` is lighter than `surface`, so layers read as closer to you.

### Colour
- **One accent, used sparingly.** Use `accent` only for the active nav pill, the primary button (once per view), the selected segment or filter, and the "done" step dot. Text and icons on it are always `on-accent`. Never use a white label on `accent`.
- `accent-strong` is for marks that must hold 3:1: progress fills, the FundingRing arc, checkbox ticks and the focus ring. `accent-ink` is for accent-coloured text such as links and "See all".
- Text: `ink` for primary text, `ink-muted` for secondary text (both pass AA on the canvas and on every surface), and `ink-subtle` for placeholders on `surface` and `surface-sunken` only.
- Status pairs: `success`, `warning`, `danger`, `info` and `neutral` each have a `-soft` ground and an `-ink` text colour (4.5:1 or better). The bare token (`success` and so on) is the 3:1 mark colour for icons and dots. Status colours are reserved. Never reuse them as chart series.
- Every pair a usage note promises is checked by script, in all four themes. The results are in Token reference → Contrast.

### Type
- **Geist** (Fontsource `@fontsource-variable/geist`, OFL, variable 100–900) is the only family. Set page titles in `page-title` (44/48, 600, −0.035em; 32/36 below 768px), card titles in `title` (20/26), body in `body` (15/22) and secondary text in `small` (13/18) with `ink-muted`.
- **Figures use Geist's tabular numerals, not a monospace font.** Every amount, percentage, date in a table and count gets `font-variant-numeric: tabular-nums` (class `amn-num`, or Tailwind `tabular-nums`). Right-align amounts in tables.
- Money: `MVR 12,480.50`. Use the ISO code, a space, grouping commas and two decimals. Use `−` (U+2212) for negatives and `+` only where direction matters. At `money-lg` and larger, the currency code becomes a half-size, `ink-muted` prefix (`Money` does this for you).
- Use `caption` (11px uppercase, +0.06em) only for overlines and the role under a name.

### Shape, borders and focus
- Radii: `radius-pill` for buttons, status pills, the Filters pill and segmented controls. `radius-sm` (12px) for inputs. `radius-lg` (20px) for the nav pill, table rows and inset panels. `radius-xl` for tiles.
- No borders on tiles or rows. Rows separate through `space` and a soft `surface-hover`. Use `line` only for hairline dividers inside a card and for the chart grid.
- Inputs, selects, checkboxes and the outline button have a 1px `control-border`, which holds 3:1 on `surface` and `surface-sunken` as WCAG 1.4.11 requires. On focus the border becomes `accent-strong` with a 3px `accent` halo.
- Keyboard focus everywhere else is a 2px solid `focus-ring` with a 2px offset. Never remove it.

### Iconography
- Use **Lucide** (`lucide-react` in the app, ISC licence) at 1.75 stroke: 22px in the nav, 18–20px in controls, 14px in pills. The `Icon` component carries the subset used here.
- Status is **never colour alone**. Every status pill has an icon and a word. Risk grades always show the letter and a 1–5 bar meter. Projected bars are hatched, not just paler.
- No emoji, no illustrations of people, no stock photography in the product UI.

### Charts
- Single-series bars use `chart-bar` with a full-height `chart-track` behind each bar. The highlighted or hovered bar uses `chart-bar-active`, and the others dim to 60%. Bars are rounded at the data end and anchored to the baseline.
- Reference lines are dashed `chart-ref`. Tooltips are a floating `surface-raised` card with `shadow-float` that sits beside the bar, never on top of it.
- Categorical order is fixed: `chart-1` (follows the mode accent hue), `chart-2` orange, `chart-3` aqua or blue, `chart-4` plum, `chart-5` grey for "Other". A fifth real category folds into Other. The set was validated all-pairs for colour-vision deficiency in all four themes.
- Risk grades A–E use `risk-a` … `risk-e` (teal → green → ochre → orange → red) and are also told apart by letter and meter count.
- Give every chart a legend when it has two or more series, and a Chart / Table toggle (`ChartFrame table={…}`) as the accessible alternative.

### Layout
- AppShell: an 88px floating `NavRail` on the left, then the content column. Below 768px the rail becomes a bottom bar and the page padding drops to `space-4`.
- PageHeader: a large title on the canvas. Notifications (56px round tile) and a profile chip (avatar, name, uppercase role) sit on the right.
- Grids: four stat tiles across on desktop, two on tablet, one on mobile. Main + side panels use 2:1.

## Motion

Motion is subtle and kinetic. It uses springs, not linear easing, and they are mostly critically damped. Entrances feel like 200–350ms. Every animation has a reduced-motion fallback: instant, or opacity only. The full spec with Motion for React code is in **Motion**. In short:

- `spring.snappy` (visualDuration 0.26, bounce 0.12) for sliding indicators: the nav pill, tab underline and segmented thumb.
- `spring.smooth` (0.30, no bounce) for entrances, card hover lift, modals, sheets and toasts.
- `spring.press` (0.16) for pressing a button to `scale-press` 0.97.
- `spring.number` (0.45) for money rolling to a new value. `spring.fill` (0.70) for rings and bars filling on first view.
- Page entry: fade in and rise 8px, with tiles staggered by `duration-stagger` (30ms).

## Content fundamentals

- **Voice:** plain, calm and exact. Short sentences. Say what happens and when: "MVR 8,240.00 on 5 December from your account ending 4417."
- **Person:** address the user as "you" and "your". The platform is "Amanah" or "we". Avoid "I".
- **Casing:** sentence case everywhere: buttons ("Invest capital"), titles ("Review queue") and tabs. Uppercase only in `caption`.
- **Buttons** start with a verb and name the outcome: "Pay now", "Request changes", "Choose files". Never "Click here" or "Submit".
- **Dates:** "5 Dec 2026" in tables, "5 December" in sentences, and "30 Nov, 09:12" with a 24-hour time.
- **No hype, no emoji, no exclamation marks.** Never promise an outcome: grades describe risk, and projections are estimates.
- **Shariah wording is a rule, not a style.** In Shariah mode never write "interest" or "guaranteed". On Mudarabah screens also never write "owed", "instalment" or "late". Components take their words from `useAmanah().t()`. The full replacement table is in **Content rules**.

## Logo

The logo is **"a."**: a lowercase Geist Bold "a" in `--ink` followed by a round dot in `--accent-strong` (blue in conventional mode, sage in Shariah mode), set with tight spacing so the dot sits like a full stop. It was added after the redesign (feat/logo), replacing the earlier placeholder "a". In the app it is one component, `<Logo />` (`web/resources/js/components/Logo.jsx`): the mark alone in the nav rail and the phone header, and "a. Amanah P2P" (`wordmark`) in the public headers, the landing page and the sign-in, register and error pages. It is always the link home, named "Amanah P2P home".

The source files are in `web/resources/brand/`: the mark, the mark on a rounded tile, and the wordmark, each in the four colour variants. They are outlines traced from Geist by `web/scripts/brand/build-logo.py`, so they don't need the font installed. Don't redraw or restyle it; regenerate from the script.

## Intentional additions

These go beyond the listed v1 inventory. Each exists because a requested behaviour needed it:

- `Money`: tabular figures, the half-size currency prefix and the rolling-number animation in one place.
- `Icon`: the Lucide subset as one component, so stroke and size stay consistent.
- `Sheet`: listed with Modal ("Modal/Sheet"). It covers the right-hand side sheet and the mobile bottom sheet.
- `AmanahProvider` / `useAmanah`: holds mode, contract and reduced motion, and supplies mode-correct wording to every component.
- `AppShell`, `Stagger`, `Avatar`, `Checkbox`, `EntityCell`, `ToastProvider`, `Banner` (Alert with `variant="banner"`): small helpers the screens need.
- `Amanah.Examples` and `Amanah.Demos` in the bundle exist only to drive the previews here. Do not ship them.
