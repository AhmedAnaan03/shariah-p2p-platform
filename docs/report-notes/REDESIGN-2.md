# REDESIGN-2 Components restyle and legacy alias removal

Issue #87 (sub-issue of #85). PR 2 of 3. It follows REDESIGN-1 (tokens, fonts, shell, tiles;
PR #89) and comes before REDESIGN-3 (motion).

## What was built

Every shared component now uses design system v2's names and recipes, and the temporary alias
layer from REDESIGN-1 is gone. Component APIs and call sites are unchanged, except for a few
additions: Button `outline`, Tabs `variant="segmented"`, Alert `variant="banner"` / `Banner`, the
new `Sheet`, and RiskGrade `meter`. Pages keep their widgets, figures and wording.

### How the move was done

1. **A scripted rename for the 1:1 names.** Each v1 class or variable became the v2 one it had been
   aliased to: `text-text` → `text-ink`, `bg-surface-subtle` → `bg-surface-sunken`,
   `border-border` → `border-line`, `shadow-sm` → `shadow-card`, `text-h3` → `text-title`,
   `ease-enter` → `ease-out`, `var(--color-chart-raise)` → `var(--color-chart-2)`, and so on.
   Matches were exact and whole-class, longest names first, so `text-figure-fit` (an app utility)
   and `shadow-overlay` (a v2 token) were left alone. 61 files.
2. **Hand restyles** from v2's `components/bundle.css` for the components in the list below.
3. **`legacy-aliases.css` deleted**, plus a guard test (`no-v1-tokens.test.js`) that scans every
   page, component, helper and stylesheet and fails on any v1 name. Without the aliases, a v1
   class produces no CSS at all, so a missed one would otherwise be a silent visual bug.

### Components

| Component | v2 recipe applied |
|---|---|
| **Button** | Pills with no border or shadow. `primary` is the soft accent with on-accent text (no more white on a strong fill). `secondary` is v2's sunken default; new `outline` (surface plus control-border); `ghost`; `danger` (danger with on-danger). 36 / 44 / 52 px; round icon-only buttons. |
| **Inputs** (`control` utility, TextInput, Textarea, Select trigger) | 40 / 48 / 56 px, radius-sm, 1 px control-border on `surface`. The border darkens to ink-muted on hover. Focus is accent-strong with a 3 px accent halo; invalid is danger with a danger-soft halo; disabled is sunken at 60 %. |
| **Checkbox, RadioGroup** | 20 px with a control-border; checked is accent-strong. |
| **RadioCards** | Sunken inset panels with no border. Chosen is the accent with an accent-strong ring and on-accent text, and the radio dot still shows it. |
| **Switch, RangeSlider, FileDropzone** | chart-track for tracks; the drop zone keeps its dashed control-border (it is the drop target); the file row is a sunken panel. |
| **Table** | Sits in a tile, so it has no panel of its own. The header is a sunken pill with rounded ends, there are no grid lines, cells are ink with 18 × 16 px padding, a hovered row gets surface-hover with rounded ends, and figures are tabular and medium weight. The stacked phone cards are sunken panels. ListFilters is built from Input and Select, so it inherits the v2 look. |
| **Badge / StatusBadge** | 26 px (22 px small) pills: a -soft ground with -ink text, no border, a bold 14 px icon plus a word. Our status words unchanged. |
| **RiskGrade** | The letter in ink on the grade's soft ground with a 1.5 px ring in the grade colour, plus v2's 1 to 5 bar meter (hidden at the large size). Told apart by letter and bar count, never colour alone. Our grade words unchanged. |
| **RiskExplanation, RiskGradeCard** | Factor rows separated by hairlines, each direction in a 32 px round icon (lowers risk: success; raises: warning) and in words. The large grade is 44 px. Only our SHAP factors; no added collateral or concentration factors. |
| **FundingRing, ProgressBar** | chart-track tracks; accent-strong fills. |
| **OnboardingStepper** | Done: the accent dot with a tick. Current: a surface dot ringed in accent-strong. Upcoming: sunken with the number in ink-muted. |
| **Alert / Banner** | The soft ground with all text in the tone's ink, no border, radius-md. `Banner` is radius-xl with the icon on a round surface ground. The account-status and KYC-review notices on every portal page now use it. |
| **Toast** | No border, surface-raised and shadow-float, the icon in the tone's 3:1 mark colour. Bottom right, and on phones above the bottom bar. |
| **EmptyState** | The icon in a 52 px sunken circle (the decorative offset ring is gone), 48 px vertical padding. |
| **Skeleton** | The `skeleton` token for the block; radius-xs lines (the shimmer is REDESIGN-3). |
| **Dialog (Modal), ConfirmDialog** | 400 / 520 / 720 px, a borderless surface-raised panel (radius-xl, 28 px padding), a v2 `title`, no footer rule. |
| **Sheet** (new) | Built on Radix Dialog (focus trap, Escape, focus return). The right side sheet floats 12 px from the edge; the bottom sheet has radius-2xl top corners, a grab handle and is at most 85 % tall. On phones the account menu (profile chip) is now a bottom sheet with thumb-sized rows. |
| **Tabs** | Underline: 40 px tabs 20 px apart, the active one in ink over a 2 px ink underline, a neutral count pill. New segmented variant: a sunken pill track with a raised thumb. |
| **Charts** | Tooltip cards with no border (surface-raised, shadow-float). RepaymentScheduleChart has a full-height chart-track behind each month and a rounded stack top. HorizontalBarChart bars are pills on a chart-track. Recharts kept. Fixed the bar values' `fontFamily: 'var(--tabular-nums)'` (an invalid variable left by REDESIGN-1's font rename) to `fontVariantNumeric: 'tabular-nums'`. |
| **Others** | CampaignCard and WalletCard tiles lost their borders (the campaign link card lifts with shadow-card-hover); DocumentSlot is a sunken panel; menus, popovers and Term popovers lost their borders; Tooltip is v2's small inverted tip; DocumentRow's icon is on sunken (the accent is reserved for selection); received amounts in accent-ink. |

### Contrast

`check:contrast` now checks 296 pairs: v2's own pairs, plus the pairings these components add (on-accent
on accent, accent-strong ring on accent, the banner icon on surface, toast icons on surface-raised,
the inverted tooltip, the secondary button label at rest and hovered). REDESIGN-1's interim pairs are
gone along with the aliases.

## Key files

| File | What changed |
|---|---|
| `web/resources/css/legacy-aliases.css` | Deleted |
| `web/resources/css/app.css` | `control` utility on v2; dead drawer animation removed; v2 easings |
| `web/resources/js/lib/no-v1-tokens.test.js` | Guard against v1 names |
| `web/resources/js/components/Sheet.jsx` | New |
| `web/resources/js/lib/useMediaQuery.js` | New: the phone query for the account sheet |
| `web/resources/js/components/*.jsx` | Restyles listed above |
| `web/scripts/check-contrast.mjs` | Pairs for the new components |
| `web/resources/js/components/V2Components.test.jsx` | Tests below |

## Design decisions and alternatives

| Decision | Alternatives | Why |
|---|---|---|
| Rename by script, then restyle by hand | Hand-edit every file | 283 mechanical substitutions across 61 files, done the same way everywhere, which left the hand work for the components whose look actually changes. |
| Guard test instead of keeping the aliases | Permanent aliases | Two names for one thing would last forever; the test makes a v1 name fail the build. |
| Inputs on `surface` | `surface-sunken` (v2 README) | The README and the reference bundle disagree; the bundle keeps disabled (sunken) visibly different from resting. |
| Table without its own panel | v2's Table-in-a-card | Every table already sits in a `Card`, so a second tile would double the padding and shadow. |
| Keep ListFilters' labelled fields | v2's search icon button and Filters pill | ListFilters is our list widget (PB-54) with visible labels and the URL-synced filters. It inherits the v2 control look. |
| Bottom sheet for the phone account menu | Dropdown on phones | v2 pairs Sheet with Modal; rows of 48 px are easier with a thumb than a dropdown. |
| Banner for account-wide notices | Inline alerts | v2's banner is the page-wide notice; same words and actions. |

## Sample code

The guard that keeps v1 names out now that the aliases are gone:

```js
it('TC-R2-L02 finds none of them', () => {
    const hits = files.flatMap((file) =>
        readFileSync(file, 'utf8')
            .split('\n')
            .flatMap((line, i) => (V1_PATTERNS.some((rx) => rx.test(line)) ? [`${file.slice(ROOT.length)}:${i + 1}: ${line.trim().slice(0, 120)}`] : [])),
    );
    expect(hits).toEqual([]);
});
```

The RiskGrade meter: grade and bar count carry the meaning together with the letter, never colour
alone:

```jsx
<span aria-hidden="true" className="inline-flex h-3.5 items-end gap-0.5">
    {BAR_HEIGHTS.map((height, i) => (
        <span key={height} className={cx('w-1 rounded-full', height, i < LEVEL[grade] ? METER_ON[grade] : 'bg-line')} />
    ))}
</span>
```

## Unit test tables

### v2 components (`resources/js/components/V2Components.test.jsx`)

| TC No | Input | Expected output | Actual output | Result |
|---|---|---|---|---|
| TC-R2-B01 | `<Button>` (primary) | `bg-accent text-on-accent`, never white text | As expected | Pass |
| TC-R2-B02 | secondary / outline / ghost / danger | sunken / control-border / sunken hover / danger with on-danger | As expected (4 cases) | Pass |
| TC-R2-B03 | size sm / md / lg | `h-9` / `h-11` / `h-13`, pill | As expected (3 cases) | Pass |
| TC-R2-B04 | Icon-only "Close" | Round `w-11`, `aria-label` kept | As expected | Pass |
| TC-R2-S01 | Badge in each of 5 tones | `bg-{tone}-soft text-{tone}-ink`, no border | As expected (5 cases) | Pass |
| TC-R2-S02 | `status="pending"` | An icon and "Awaiting review" | As expected | Pass |
| TC-R2-S03 | `status="mystery"` (invalid) | Neutral pill with the raw word | As expected | Pass |
| TC-R2-G01 | Grades A, C, E | 1, 3, 5 of 5 bars lit | As expected (3 cases) | Pass |
| TC-R2-G02 | Grade B | Soft ground, ink letter, risk-b ring; "Risk grade B, low risk" | As expected | Pass |
| TC-R2-G03 | Grade D, large | No meter | As expected | Pass |
| TC-R2-G04 | Grade undefined, '' (blank), 'F' (invalid) | Renders nothing | Nothing (3 cases) | Pass |
| TC-R2-A01 | Warning alert | Soft ground, tone ink text, radius-md, no border | As expected | Pass |
| TC-R2-A02 | Danger banner | radius-xl, icon on round surface ground | As expected | Pass |
| TC-R2-T01 | Underline tabs with a count | 2 px ink underline, neutral count pill | As expected | Pass |
| TC-R2-T02 | Segmented tabs | Sunken pill track, raised thumb | As expected | Pass |
| TC-R2-T03 | `variant="pills"` (invalid) | Falls back to underline | As expected | Pass |
| TC-R2-D01 | Table with 1 row | No panel border; sunken header pill with rounded ends | As expected | Pass |
| TC-R2-D02 | Same | Ink cells, 18 px padding; tabular right-aligned figures | As expected | Pass |
| TC-R2-D03 | Table with no rows (blank) | Header still rendered | As expected | Pass |
| TC-R2-P01 | ProgressBar 40 % | chart-track track, accent-strong fill | As expected | Pass |
| TC-R2-P02 | FundingRing 25 % | chart-track track, accent-strong arc | As expected | Pass |
| TC-R2-P03 | EmptyState | 52 px sunken icon circle | As expected | Pass |
| TC-R2-P04 | Closed Sheet | Renders nothing | Nothing | Pass |
| TC-R2-M01 | No `matchMedia` (blank) | The fallback | As expected | Pass |
| TC-R2-M02 | Fake `matchMedia` | Its answer for the phone query | As expected | Pass |

### Guard (`resources/js/lib/no-v1-tokens.test.js`)

| TC No | Input | Expected output | Actual output | Result |
|---|---|---|---|---|
| TC-R2-L01 | `resources/js`, `resources/css` | More than 100 files scanned, including PortalLayout and app.css | As expected | Pass |
| TC-R2-L02 | Every scanned line | No v1 name | None | Pass |
| TC-R2-L03 | `bg-primary`, `hover:text-text-muted`, `border-border/50`, `var(--color-chart-raise)`, `text-h3`, `shadow-md`, `font-mono`, `bg-overlay` (invalid) | Flagged | Flagged (8 cases) | Pass |
| TC-R2-L03 | `bg-accent-strong`, `text-ink-muted`, `text-figure-fit`, `shadow-card`, `border-line`, `shadow-overlay` (valid) | Not flagged | Not flagged (6 cases) | Pass |

### Tooling and suites

| TC No | Input | Expected output | Actual output | Result |
|---|---|---|---|---|
| TC-R2-K01 | `npm run check:contrast` | Every pair at AA in 4 combinations, exit 0 | 296 pairs, 0 below AA, exit 0 | Pass |
| TC-R2-K02 | `check:a11y --all --widths=1440,390`, 4 combinations | Every page passes | 50 pages × 4 combinations × 2 widths = 400 checks, 0 problems, exit 0 | Pass |
| TC-R2-K03 | `PAO_DISABLE=1 php artisan test` | All pass, exit 0, no warnings | 1544 passed, exit 0 | Pass |
| TC-R2-K04 | `npm test` | All pass, exit 0 | 404 passed (40 files), exit 0 | Pass |
| TC-R2-K05 | `pytest` | All pass, exit 0 | 324 passed, exit 0 | Pass |

## Accessibility

`npm run check:a11y -- --all --widths=1440,390 --theme=conventional,shariah,conventional-dark,shariah-dark`
on 1 Dec 2026, with reduced motion emulated:

- every page in the list (50, including the design preview, which now also shows the outline
  button, the banner, segmented tabs and the sheet triggers);
- all four combinations, at 1440 and 390 px;
- 400 checks (axe-core WCAG 2.2 A/AA, console errors, sideways scrolling, layout checks);
- **0 problems, exit 0.** No retries were needed.

`npm run check:contrast`: 296 pairs, 0 below AA. No screenshots were saved.

## Limitations

- Nothing slides or springs yet: the tab underline, segmented thumb and nav pill jump, and modals,
  sheets and toasts still use the CSS fade and scale from v1 (REDESIGN-3).
- The Sheet is only used for the phone account menu; no page needed a side sheet.

## Viva: what to be ready to explain

- **Why the aliases could be deleted safely.** Every class name in the source is checked against the
  list of v1 names. Tailwind only generates CSS for names it knows, so a leftover v1 name would make
  no CSS at all; the test catches that before it ships.
- **Recipe to utility classes.** v2's reference CSS (`.amn-btn--primary { background: var(--accent);
  color: var(--on-accent) }`) becomes Tailwind classes on our component (`bg-accent text-on-accent`),
  because the theme exposes every token as a utility. Pages never see these classes; they still pass
  `variant="primary"`.
- **Why the primary button changed from white-on-blue to dark-on-pale.** v2 has one soft accent with
  its own ink colour (`on-accent`), at 11:1 or better in every combination. A white label on the
  accent would fail contrast in the light themes.
- **Not colour alone (WCAG 1.4.1).** Status pills have an icon and a word; grades a letter and a
  bar count; a chosen radio card its dot as well as its colour.
- **Radix and accessibility.** Dialog, Sheet, Tabs, Select and the menus come from Radix, which
  provides focus trapping, Escape, arrow keys and focus return. The redesign only changes their
  classes, so that behaviour is untouched.
- **Container versus media queries.** Layout uses container queries (the shell's width), but the
  phone account sheet uses a media query (`useMediaQuery`), because it is about the device (a thumb
  on a phone), not the space the component has.
