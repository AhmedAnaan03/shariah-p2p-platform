# REDESIGN-1 Foundation: tokens, fonts, shell and surfaces

Issue #86 (sub-issue of #85, "REDESIGN Migrate to design system v2"). PR 1 of 3. The other
two restyle the remaining components (REDESIGN-2) and add motion (REDESIGN-3).

## What was built

The app now runs on design system v2 (`docs/design-system-v2/`), migrated **token-first** as v2's
`4-Implementation.md` describes. This PR changes the values under the existing components, the
app shell, and the tiles. Pages keep their widgets, figures and wording. Only the look changes.

### Tokens and theme

- `web/resources/design/tokens.json` is v2's token file, copied unchanged. It holds every colour
  for all four mode × theme combinations, plus type, spacing, radius, shadow, durations and easings.
- `web/resources/design/build-theme.mjs` (ported from v2's `exports/`) writes
  `web/resources/css/theme.css`. The generated file contains:
  - an `@property` registration for each colour, so a switch cross-fades;
  - the four `[data-mode][data-theme]` blocks;
  - the shared scales;
  - the canvas gradient;
  - a Tailwind v4 `@theme inline` block, which gives utilities such as `bg-surface`,
    `text-ink-muted`, `rounded-xl` and `shadow-card`.

  `npm run design:tokens` runs the script, and `npm run build` runs it first. A unit test fails if
  the committed `theme.css` differs from what `tokens.json` produces.
- `theme-reset.css` clears Tailwind's default palette, type sizes, radii, shadows and easings before
  the theme loads. Only design-system tokens exist as utilities.
- `legacy-aliases.css` keeps v1 names working on v2 values (`text-text` → `ink`,
  `bg-primary` → `accent-strong`, `shadow-sm` → `shadow-card`, `text-h3` → the v2 `title` size, and
  so on). REDESIGN-2 moves every component onto the v2 names and deletes the file.
- v1 and v2 share some names with different meanings, which aliases can't fix. In v1, `success`,
  `warning`, `danger` and `info` were text colours. In v2 they are 3:1 mark colours, and light
  `warning` (3.80:1) and `success` (4.36:1) fail as text. So 13 files moved from `text-{tone}` to
  `text-{tone}-ink` in this PR.
- The mode and theme are still written on `<html>` by the server (`app.blade.php`, unchanged), and
  the head script still resolves "follow the device" before the stylesheet loads, so the first
  paint is right. The colour cross-fade now runs over v2's `duration-slow` (320 ms) with
  `easing-standard`, **also with reduced motion**: a colour change is not movement.
- `npm run check:contrast` now reads `tokens.json`. It checks the 280 pairs that v2's contrast table
  promises, plus our interim pairs, in all four combinations.

### Fonts and figures

- Geist Variable (`@fontsource-variable/geist`, OFL) replaces Bricolage Grotesque, Figtree and IBM
  Plex Mono, and those three packages are removed.
- Every `font-mono` (45 uses in 25 files) became `tabular-nums`. None of them was real code.
- `text-figure-fit`, the StatCard figure that scales with its card, was re-fitted for Geist, whose
  figures are narrower than mono: 15 to 28 px at 12 % of the card width (it was 15 to 40 px at 11 %).

### Radius audit

v2 redefines the whole radius scale, not only `rounded-xl`:

| | xs | sm | md | lg | xl | 2xl | pill |
|---|---|---|---|---|---|---|---|
| v1 | 4 | 6 | 8 | 12 | 16 | (none) | (none) |
| v2 | 8 | 12 | 16 | 20 | 24 | 28 | 999 |

I checked every `rounded-*` against v2's radius for that kind of element (from `bundle.css`):

| Where | v1 class | Decision | Why (v2 radius for that element) |
|---|---|---|---|
| Card, StatCard, CampaignCard, WalletCard, Table panel | `rounded-lg` | → `rounded-xl` | tiles are `radius-xl` |
| Dialog | `rounded-xl` | accept (24) | modals are `radius-xl` |
| Alert | `rounded-lg` | → `rounded-md` | inline alerts are `radius-md` |
| Toast, DropdownMenu panel, Popover | `rounded-lg` | → `rounded-md` | floating layers are `radius-md` |
| DropdownMenu item, Select option | `rounded-md` | → `rounded-sm` | an item inside a 16 px menu |
| Select listbox, Term popover, chart tooltips (Donut, RepaymentSchedule) | `rounded-md` | accept (16) | tooltip card `radius-md` |
| Tooltip, RangeSlider value tip | `rounded-xs` | → `rounded-sm` | small tooltip `radius-sm` |
| Button | `rounded-md` | → `rounded-pill` | buttons are pills |
| Badge, Tabs count, DocumentRow icon and action | `rounded-sm` / `rounded-md` | → `rounded-pill` | pills and chips |
| ProgressBar track and fill, FileDropzone progress | `rounded-sm` | → `rounded-pill` | progress track is a pill |
| FileDropzone file row, WalletCard note | `rounded-md` | → `rounded-lg` | inset panels are `radius-lg` |
| RadioCards, DocumentSlot, FileDropzone area, Table stacked row | `rounded-lg` | accept (20) | inset panels / rows `radius-lg` |
| Checkbox, Breadcrumbs link focus | `rounded-xs` | accept (8) | v2 checkbox is 7 px |
| RiskExplanation bars (`rounded-s-sm`, `rounded-e-sm`) | sm | accept (12 on a 20 px bar, so a round end) | bars are rounded at the data end |
| Skeleton default | `sm` | → `xs` | skeleton lines are `radius-xs` |
| `rounded-full` (30 uses) | | unchanged | not part of the scale |
| Sidebar, TopBar, PageBand, MobileNav | | removed | replaced by NavRail and PageHeader |

### App shell (NavRail, PageHeader, PortalLayout)

- **`NavRail`** (new, `index.d.ts` NavRail) is the floating 88 px icon rail.
  - Each item is 64 × 56 px with the label as a tooltip and as the link's accessible name. The
    active item sits on the `accent` pill with `on-accent` text.
  - The top has the placeholder "a" mark (replaced by the "a." logo in feat/logo), and the bottom has the theme toggle.
  - Below 768 px it becomes a floating bottom bar (80 % surface, `blur-nav`) with an icon and a short
    label per item. The bar shows the role's first nav group. Labels that don't fit 390 px use a
    `short` word from the full label ("Financing", "Setup", "KYC", "Reports"), and the full label
    stays the accessible name (WCAG 2.5.3).
  - Items still come from `navigationFor()`, so the role gate and the links agree as before. Icons
    follow v2 where it has the same item: Overview → `squares-four`, Investments → `list`,
    Financing → `bank`, Campaigns → `briefcase`.
- **`PageHeader`** (new, `index.d.ts` PageHeader) puts the page title on the canvas: 44/48 px, and
  32/36 px below 768 px. It has:
  - the breadcrumbs above the title and the page description under it;
  - on the right, the header chips: the investor's Shariah-only switch, the notifications bell (the
    existing widget, now a 56 px round tile) and the profile chip (avatar, name, uppercase role).

  The chip opens the account menu: change password, the theme, sign out, and on phones the admin's
  local-only Demo controls. Each chip is rendered once and reordered with CSS on phones, so no
  control is duplicated in the DOM.
- **`PortalLayout`** keeps its props and every call site (`Page.layout = { title }`). Inside it is
  now v2's AppShell grid: the sticky rail, then the content column (header, notices, page). Phones
  get 16 px padding and 112 px of room at the bottom for the bar. The sidebar collapse (and its
  `localStorage` key) is gone, because the rail is already compact.
- `AuthLayout`, `SiteHeader` and `Welcome` sit on the canvas: no band, the form or the role cards
  in tiles.
- **Removed:** `Sidebar`, `MobileNav`, `TopBar`, `PageBand`, `BackgroundPattern`, the ripple and
  khatam tiles, and `EmptyState`'s `banded` option. `ModePanel` is now a plain tile. The khatam stays
  only as the icon on the Shariah-only switch.

### Surfaces

- **Card:** a borderless `surface` tile with `rounded-xl`, `shadow-card`, 28 px padding (20 on
  phones) and a v2 `title` heading.
- **StatCard:** a small `ink-muted` label, the icon in a 32 px sunken circle, and the figure in
  tabular Geist at up to `money-lg`. v2's `delta` isn't used, because none of our figures has one.
- **StatGrid:** 1, 2 then 4 across by its own width. One card per row below 36 rem, so every phone
  keeps the one-card-per-row rule.

### Tooling

- `scripts/screenshots.mjs` (`check:a11y`, `screenshots`):
  - always emulates `prefers-reduced-motion: reduce`, so charts, rings and counters are at their
    final values when axe runs;
  - adds `--all`, `--widths=` and `--motion=full` (for REDESIGN-3's extra run);
  - retries a width once if the page navigates mid-check (seen once in a long run, not
    reproducible).
- The theme round-trip check now finds the switch in the rail.

## Key files

| File | What it does |
|---|---|
| `web/resources/design/tokens.json` | v2 tokens, the source of the theme |
| `web/resources/design/build-theme.mjs` | `buildTheme(tokens)` → `theme.css` (CLI and testable function) |
| `web/resources/css/theme.css` | Generated theme (never edited by hand) |
| `web/resources/css/theme-reset.css` | Clears Tailwind's defaults |
| `web/resources/css/legacy-aliases.css` | v1 names on v2 values until REDESIGN-2 |
| `web/resources/css/app.css` | Imports, container sizes, shell sizes, `control` utility, figure fit, animations |
| `web/resources/js/components/NavRail.jsx` | Rail and bottom bar |
| `web/resources/js/components/PageHeader.jsx` | Title on the canvas, header chips, account menu |
| `web/resources/js/components/PortalLayout.jsx` | AppShell grid |
| `web/resources/js/components/Card.jsx`, `StatCard.jsx` | v2 tiles and StatGrid |
| `web/resources/js/components/navigation.js` | v2 icons and `short` bar labels |
| `web/resources/js/lib/motion.js` | Duration and easing values on v2 tokens (springs come in REDESIGN-3) |
| `web/scripts/check-contrast.mjs` | v2 contrast pairs from `tokens.json` |
| `web/scripts/screenshots.mjs` | Reduced motion, `--all`, `--widths`, `--motion` |

## Design decisions and alternatives

| Decision | Alternatives | Why |
|---|---|---|
| Token-first with a temporary alias layer | Restyle page by page; one big-bang PR | Each PR merges green on its own, and components move over without breaking pages in between. |
| Generate `theme.css` from `tokens.json` and test it is current | Hand-edit CSS as in v1 | One source for the app, the docs and the contrast check, so values can't drift. |
| Keep the generated self-references (`--radius-xl: var(--radius-xl)`) | Patch the generator | Tailwind writes the self-reference in a cascade layer, and `theme.css`'s own `:root` value is unlayered, so it wins. Checked in the built CSS and in Chrome (`--radius-xl` computes to 24px). Leaving the generator as exported keeps it easy to compare with v2. |
| Phosphor kept, v2's Lucide names mapped onto it | `lucide-react` | Phosphor is already behind one registry; two sets would mix stroke styles. Mapping below. |
| Bands and patterns removed | Keep the khatam band | v2 changes only canvas, accent, first chart series and wording between modes. |
| Bar labels shortened where needed, full label as the accessible name | Icon-only bar; truncated labels | v2's bar shows labels. Truncation hides meaning, and a word of the full label keeps voice control working. |
| Theme toggle in the rail, and in the account menu (for phones) | Only one place | The bottom bar has no room for it. |
| Cross-fade kept under reduced motion | Cut to 1 ms as in v1 | A colour change is not movement (v2 Motion, pattern 11; agreed for this redesign). |

### v2 icon names on Phosphor

Used now: `layout-grid` → `squares-four` (Overview). The full mapping that REDESIGN-2 uses as
components move over:

| v2 (Lucide) | Phosphor |
|---|---|
| `layout-grid` | `SquaresFour` |
| `list` | `List` |
| `chart-column` | `ChartBar` |
| `settings` | `Gear` |
| `circle-help` | `Question` |
| `search` | `MagnifyingGlass` |
| `sliders-horizontal` | `SlidersHorizontal` |
| `list-filter` | `Funnel` |
| `chevron-down` | `CaretDown` |
| `chevron-left` / `chevron-right` | `CaretLeft` / `CaretRight` |
| `chevrons-up-down` | `CaretUpDown` |
| `triangle-alert` | `Warning` |
| `refresh-cw` | `ArrowsClockwise` |
| `calendar` | `CalendarBlank` |
| `calendar-clock` | `CalendarDots` |
| `upload` | `UploadSimple` |
| `arrow-up-right` / `arrow-down-right` | `ArrowUpRight` / `ArrowDownRight` |
| `ellipsis-vertical` | `DotsThreeVertical` |
| `building-2` | `Buildings` |
| `id-card` | `IdentificationCard` |
| `log-out` | `SignOut` |
| `landmark` | `Bank` |
| `circle-check` / `circle-x` | `CheckCircle` / `XCircle` |
| `inbox` | `Tray` |
| `store` | `Storefront` |
| `loader-circle` | `CircleNotch` |
| `badge-check` | `SealCheck` |
| `banknote` | `Money` |
| `file-search` | `FileMagnifyingGlass` |
| `clipboard-check` | `ClipboardText` |
| `chart-pie` | `ChartPieSlice` |
| `scale` | `Scales` |
| `circle-dashed` | `CircleDashed` |
| `clock-alert` | `ClockCountdown` |
| `circle-pause` | `PauseCircle` |
| `file-check` | `FileText` (Phosphor has no file-with-tick) |

The same name in both sets: `wallet`, `briefcase`, `file-text`, `users`, `shield-check`, `bell`,
`check`, `x`, `clock`, `eye`, `plus`, `info`, `lock`, `coins`, `hand-coins`, `hourglass`, `user`,
`map-pin`, `camera`, `trending-up` (`TrendUp`), `piggy-bank`, `sun`, `moon`, `arrow-left`,
`percent`, `gauge`, `house`, `arrow-up`, `arrow-down`, `minus`. I checked every Phosphor name
against the installed package (2.1.10).

### Where v2's content rules differ from ours (ours win)

1. **Murabahah wording:** v2 says "Profit rate". We say "markup".
2. **Mudarabah banned words:** `RiskWording` also bans "repay" and "default".
3. **"Guarantee":** v2 bans every form of the word in Shariah mode. We allow it where it names
   something that isn't a return.
4. **Shariah board:** v2 has "as the Shariah board approves" copy. We are not certified, so we have
   none.
5. **Buttons:** v2 uses "Invest capital". Ours name the action and the amount ("Pledge MVR 5,000").

Nothing in this PR changes product wording. One exception: two messages pointed at "the switch in
the top bar", which no longer exists. They now say "at the top of the page" (the marketplace
notice and `CampaignPolicy::SHARIAH_ONLY_HIDDEN`).

## Sample code

The shell's rail and bar come from one list. The bar keeps a short visible label, but the
accessible name is always the full label, and the short one is a word of it:

```jsx
{primary.map((item) => (
    <Link
        key={item.href}
        href={item.href}
        aria-label={item.label}
        aria-current={item.active ? 'page' : undefined}
        className={cx(
            'flex h-(--rail-item) min-w-14 flex-1 flex-col items-center justify-center gap-0.5 rounded-lg px-1 ...',
            item.active ? 'bg-accent text-on-accent' : 'text-ink-muted hover:text-ink',
        )}
    >
        <Icon name={item.icon} size={22} />
        <span aria-hidden="true" className="text-caption tracking-normal whitespace-nowrap normal-case">
            {item.short ?? item.label}
        </span>
    </Link>
))}
```

The test that the generated theme is never stale:

```js
it('TC-R1-T01 the committed theme.css is exactly what tokens.json produces (no hand edits, not stale)', () => {
    expect(committed).toBe(buildTheme(tokens));
});
```

## Unit test tables

### Theme build (`resources/js/lib/theme-build.test.js`)

| TC No | Input | Expected output | Actual output | Result |
|---|---|---|---|---|
| TC-R1-T01 | Committed `theme.css`, `tokens.json` | Identical to `buildTheme(tokens)` | Identical | Pass |
| TC-R1-T02 | `theme.css`, each of the 4 combinations | A `[data-mode][data-theme]` block for each | 4 blocks | Pass |
| TC-R1-T03 | Every literal colour token (49) | An `@property … "<color>"` registration each | All registered | Pass |
| TC-R1-T04 | `:root` transition | `duration-slow` (320 ms), `easing-standard` | As expected | Pass |
| TC-R1-T05 | Reduced-motion block | Cuts CSS animations; no `transition` (cross-fade stays) | As expected | Pass |
| TC-R1-T06 | Radius scale | `--radius-xl: 24px`, `--radius-pill: 999px` | As expected | Pass |
| TC-R1-T07 | Font rules | No `@font-face`; `--font-sans` is Geist | As expected | Pass |
| TC-R1-T08 | `canvas` changed to `#000000` (invalid edit) | Output differs from committed file | Differs | Pass |

### NavRail (`resources/js/components/NavRail.test.jsx`)

| TC No | Input | Expected output | Actual output | Result |
|---|---|---|---|---|
| TC-R1-N01 | Borrower on `/borrower` | Only the 4 `/borrower…` links | As expected | Pass |
| TC-R1-N01 | Investor on `/investor` | Only the 5 `/investor…` links | As expected | Pass |
| TC-R1-N01 | Admin on `/admin` | Only the 5 `/admin…` links | As expected | Pass |
| TC-R1-N02 | Investor on `/investor/wallet` | Wallet `aria-current="page"` in rail and bar, nothing else | 2 marks, both Wallet | Pass |
| TC-R1-N03 | Auto layout | Rail `hidden @bp-md/shell:flex`; bar `fixed … @bp-md/shell:hidden` | As expected | Pass |
| TC-R1-N04 | Borrower | Name "Financing requests", visible bar label "Financing" | As expected | Pass |
| TC-R1-N05 | Admin with demo tools, rail / bar | Demo link in the rail, not in the 5-item bar | As expected | Pass |
| TC-R1-N06 | Rail | Home link "Amanah P2P, home" with the "a" mark, no drawn logo (later, feat/logo: the "a." logo, named "Amanah P2P home", collapsed and expanded) | As expected | Pass |
| TC-R1-N07 | Verified borrower on `/borrower/kyc` | "Update KYC" (bar "KYC"), no "Account setup" | As expected | Pass |
| TC-R1-N08 | No role (blank) | No links | No links | Pass |

### PageHeader (`resources/js/components/PageHeader.test.jsx`)

| TC No | Input | Expected output | Actual output | Result |
|---|---|---|---|---|
| TC-R1-H01 | Title "Marketplace" | `<h1>` at 32 px, `page-title` from 768 px | As expected | Pass |
| TC-R1-H02 | With and without subtitle (blank) | Subtitle only when given | As expected | Pass |
| TC-R1-H03 | `modeSwitch` given / not given | Switch for investors only | As expected | Pass |
| TC-R1-H04 | User Aishath, role Investor | Name, uppercase role, ", account menu" | As expected | Pass |
| TC-R1-H05 | Unread 0 / 2 | "none unread" / "2 unread" | As expected | Pass |
| TC-R1-H06 | Investor with switch | One switch and one bell in the DOM (reordered, not duplicated) | One each | Pass |
| TC-R1-H07 | No user (guest) | No account menu | None | Pass |
| TC-R1-H08 | Breadcrumb | Rendered before the `<h1>` | As expected | Pass |

### Tiles (`resources/js/components/Card.test.jsx`, `StatCard.test.jsx`)

| TC No | Input | Expected output | Actual output | Result |
|---|---|---|---|---|
| TC-R1-C01 | `<Card>` | `rounded-xl bg-surface`, `shadow-card`, no border | As expected | Pass |
| TC-R1-C01 | `<StatCard>` | Same | As expected | Pass |
| TC-R1-C02 | `<Card>` | `p-5`, `@bp-sm/shell:p-7` | As expected | Pass |
| TC-R1-C03 | Card title as h2 / h1 | `text-title` / `text-title-lg` | As expected | Pass |
| TC-R1-C04 | StatCard value 1250 | `tabular-nums`, no `font-mono`, "1,250" | As expected | Pass |
| TC-R1-C05 | StatCard with icon | Icon in `size-8 rounded-full bg-surface-sunken` | As expected | Pass |
| TC-3738-J01 (updated) | StatGrid | `grid-cols-1`, `@xl:grid-cols-2`, `@3xl:grid-cols-4`, never 2 on a phone | As expected | Pass |
| TC-62-Y02 (updated) | StatCard money | `tabular-nums` (was mono), "MVR", "1,250,000.00" | As expected | Pass |

### Motion tokens (`resources/js/lib/motion.test.js`)

| TC No | Input | Expected output | Actual output | Result |
|---|---|---|---|---|
| duration.* (7) | JS durations | Equal to the v2 token each maps to (fast 160 ms, base 240, slow 320, count = spring-number 734) | Equal | Pass |
| ease.* (4) | JS easings | Equal to `easing-standard` / `-out` / `-in` | Equal | Pass |
| Page change | Not reduced | Rises 8 px over 240 ms | As expected | Pass |

### Tooling and contrast

| TC No | Input | Expected output | Actual output | Result |
|---|---|---|---|---|
| TC-R1-K01 | `npm run check:contrast` | All v2 pairs ≥ 4.5:1 text / 3:1 marks in 4 combinations, exit 0 | 280 pairs, 0 below AA, exit 0 | Pass |
| TC-R1-K02 | `check:a11y` with no page names (blank) | Usage message, exit 2 | Exit 2 | Pass |
| TC-R1-K03 | `--widths=abc` (invalid) | "--widths takes whole pixel widths…", exit 2 | Exit 2 | Pass |
| TC-R1-K04 | `--widths=200` (invalid, below 320) | Same message, exit 2 | Exit 2 | Pass |
| TC-R1-K05 | `nosuchpage` (invalid) | "Unknown page name(s)", exit 2 | As expected | Pass |
| TC-R1-K06 | `--all --widths=1440,390`, 4 combinations (valid) | Every page passes axe and the layout checks | 50 pages × 4 combinations × 2 widths = 400 checks, 0 problems, exit 0 | Pass |

The four server-side combinations and the head script running before the stylesheet (no flash)
are covered by the existing `ThemePreferenceTest` and `PlatformModeTest`, which pass unchanged.

### Full suites

| Suite | Result |
|---|---|
| `PAO_DISABLE=1 php artisan test` | 1544 passed, exit 0, no warnings |
| `npm test` | 350 passed (38 files), exit 0 |
| `pytest` | 324 passed, exit 0 |

## Accessibility

`npm run check:a11y -- --all --widths=1440,390 --theme=conventional,shariah,conventional-dark,shariah-dark`
on 1 Dec 2026, with `prefers-reduced-motion: reduce` emulated:

- every page in the script's list (50, including the design preview);
- all four combinations, at 1440 and 390 px;
- 400 checks in all: axe-core WCAG 2.2 A/AA (including the contrast of the rendered text), console
  errors, horizontal scrolling and the layout checks;
- **0 problems, exit 0.** Nothing needed fixing after the shell work.

The first attempt at the full run stopped once on `register` at 390 px with "Execution context was
destroyed" (the page navigated during the check). Running that page again on its own passed in
all eight checks, and it didn't happen again, so the script now retries a width once in that case
instead of ending the whole run. A second occurrence still counts as a failure.

`npm run check:contrast`: 280 pairs, 0 below AA. No screenshots were saved.

## Limitations

- Components other than the shell and the tiles still have their v1 shape on v2 colours (for
  example the primary button is an `accent-strong` pill with white text, not v2's soft `accent`
  pill). That is REDESIGN-2's job, so this PR doesn't restyle them half-way.
- Motion is unchanged apart from the duration values. The nav pill jumps and nothing springs yet
  (REDESIGN-3).

## Viva: what to be ready to explain

- **Design tokens and token-first migration.** A token is a named design value (`surface`,
  `radius-xl`). Components use the names, never raw values. Changing the values under the names
  restyles the whole app at once, which is why tokens come before components.
- **How one stylesheet serves four looks.** `theme.css` sets the same variables (`--surface`,
  `--accent`, …) in four blocks, selected by `data-mode` and `data-theme` on `<html>`. Tailwind's
  `bg-surface` always means `var(--surface)`, so switching an attribute re-colours everything.
- **Why the switch cross-fades.** Custom properties normally can't animate, because the browser
  doesn't know they are colours. `@property --surface { syntax: "<color>" }` tells it, so a
  `transition` on `:root` blends old to new over 320 ms.
- **Why there is no flash on first paint.** The server writes the attributes into the HTML, and a
  tiny inline script fixes "follow the device" before the CSS loads. React never has to correct
  the colours after the page appears.
- **`@theme inline` and cascade layers.** Tailwind puts its copy of each theme variable in a
  cascade layer. Our generated `:root` values are unlayered, and unlayered rules beat layered ones,
  so `--radius-xl: var(--radius-xl)` never becomes a loop.
- **Why the aliases exist and why some names couldn't be aliased.** Aliases let old class names
  run on new values for one PR. `text-warning` couldn't be aliased because v2 uses the same name
  for a 3:1 icon colour, so those moved to `text-warning-ink`.
- **Tabular figures instead of monospace.** `font-variant-numeric: tabular-nums` makes every digit
  the same width in a proportional font, so columns line up without a second typeface.
- **Container queries.** The shell is `@container/shell`, so the rail becomes a bar based on the
  shell's own width (`@bp-md/shell:`), not the screen's. The same goes for StatGrid inside a card.
- **Accessible names (WCAG 2.5.3).** The bar shows "Financing" but the link's name is "Financing
  requests". Because the visible word is part of the name, a voice-control user can say what they
  see.
