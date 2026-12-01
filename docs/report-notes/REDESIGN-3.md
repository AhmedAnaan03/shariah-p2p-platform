# REDESIGN-3 Motion and v1 styling sweep

Issue #88 (sub-issue of #85). PR 3 of 3. It follows REDESIGN-1 (tokens, fonts, shell, tiles;
PR #89) and REDESIGN-2 (components, aliases removed; PR #90).

## What was built

The app now moves the way design system v2's `2-Motion.md` describes, and every page was swept in
all four mode × theme combinations for anything still drawn the v1 way. Only motion changed: pages
keep their widgets, figures and wording, and nothing from v2's sample content was added. Nothing
on the drop list had to be cut; every pattern shipped.

### Motion foundation

- **`lib/motion.js`** holds v2's five springs (`press`, `snappy`, `smooth`, `number`, `fill`), the
  `fade` in and the `exit` (duration-fast, easing-in: exits never spring), the durations and
  easings, `scale-press` and `lift-hover`. A test reads `tokens.json` and checks every value,
  including that each spring's `visualDuration` and `bounce` are the ones its CSS form was sampled
  from. The v1 names kept as aliases in REDESIGN-1 (`moderate`, `mode`, `count`, `enter`, `exit`)
  are gone.
- **`<MotionConfig reducedMotion="user">`** wraps the app once (AppRoot). With the OS's Reduce
  motion on, Motion drops every transform and layout animation (they jump to the end) and keeps
  opacity and colour. That is v2's fallback, so most patterns need no code of their own.
- **CSS forms of the springs** (`duration-spring-*` with `easing-spring-*`, `linear()` curves from
  the same physics) for what is done in CSS: the theme and Switch knobs, the radio-card dot, the
  upload progress bar, and the small Radix overlays (menus, selects, popovers, Term).
- **Charts:** Recharts can't run a Motion spring, but it accepts an easing function, so the bars
  and slices grow over spring.fill's settle time (1135 ms) on a curve built from
  `easing-spring-fill`'s points (`fillEasing`).

### The patterns

| Pattern (2-Motion.md) | Where | Motion | Reduced motion |
|---|---|---|---|
| 1. Nav pill | NavRail (rail and bottom bar) | The accent pill is one element shared by `layoutId`; it slides to the new item on spring.snappy. The rail sits in the persistent layout, so it never remounts | Jumps |
| Tooltips | Tooltip | Fade over duration-fast with a 4 px shift from its side, after a 250 ms hover | Fade only |
| 2. Page entry | PageTransition, Card, StatCard, CampaignCard, WalletCard | The old page fades out (exit); the new page's tiles fade and rise 8 px on spring.smooth, 30 ms apart, capped at 240 ms. Keyed by path, so partial reloads and polls don't replay it | All tiles fade in at once over duration-fast |
| 3. Card hover | CampaignCard (the only tile that links) | Lifts 2 px and presses to 0.99 on spring.smooth; shadow-card-hover | No lift; the shadow still deepens |
| 4. Button press | Button | Scale 0.97 on spring.press | None |
| 5. Money rolling | Money `roll` (WalletCard balance, StatCard money figures) | Rolls to a new value on spring.number when it changes while the page is open; the first render shows the value. Screen readers get the final amount once (a hidden copy), never the frames | The new value at once |
| 6. Fills | FundingRing, ProgressBar (`useFill`), RiskExplanation factor bars | Fill from 0 on spring.fill the first time 10 % is in view; later changes on spring.smooth | The final value at once |
| 7. Modal | Dialog, ConfirmDialog | Scrim fades; the panel scales from 0.94 out of the button that opened it, on spring.smooth; leaves to 0.97 over duration-fast | Scrim and panel fade |
| 7. Sheets | Sheet | Side sheet: 32 px from the right; bottom sheet: up from below the screen; both on spring.smooth, exit over duration-fast. The bottom sheet can be dragged down by its handle or header and closes past 30 % of its height or on a flick (otherwise springs back) | Fade; a released drag snaps back at once |
| 8. Toasts | Toast | Rise 16 px on spring.smooth, leave 12 px right over duration-fast, the stack closes up (`layout`), at most 3 | Fade |
| 9. Indicators | Tabs (underline and segmented) | One underline or thumb per Tabs, shared by `layoutId`, slides on spring.snappy; labels cross-fade over duration-fast | Jumps |
| 10. Skeleton | Skeleton | Shows after 150 ms (was 300); v2's shine band sweeps every duration-shimmer (1.4 s) | A still block |
| 11. Mode and theme | theme.css (REDESIGN-1) | Colour cross-fade over duration-slow | Unchanged (colour isn't movement) |

### Two fixes found on the way

- **Focus didn't return after a dialog or sheet closed.** Radix only returns focus to its own
  `Dialog.Trigger`, and ours are opened from state, so focus landed on `<body>`. REDESIGN-2's viva
  notes said Radix handled it; it didn't, for us. `lib/triggerOrigin.js` now captures the control
  that opened the modal (the focused element, or in Safari, which doesn't focus a clicked button,
  the control under the last pointer press) and Dialog and Sheet focus it again on close. The same
  capture gives the modal its scale-from-trigger origin.
- **The wallet's Top up and Withdraw dialog** was mounted only while open, so it could not play
  its exit. It now stays mounted while it leaves; a counter keys each opening, so the form still
  starts empty every time.

Smaller ones: a focused invalid input now keeps its danger border (it turned accent-strong on
focus); the shimmer read an easing variable through a Tailwind name rather than the token.

### The v1 styling sweep

The a11y script (`scripts/screenshots.mjs`) now also fails a page, in every mode, theme and width
it checks, on anything still drawn the v1 way:

- text in a font other than Geist, or any monospace font (v1 used Bricolage, Figtree and Plex Mono);
- a tile (`shadow-card`) with a border (v2 tiles are borderless);
- a background pattern (`url()` background or a mask: v1's khatam and ripple bands);
- a page that isn't on v2's canvas gradient.

It was checked against a page with all four planted: it reported each one, and nothing on a clean
page. Two static checks ran as well: every class name in the source was matched against the built
CSS (none produces nothing; a v1 name would) and every `var(--…)` in the built CSS against what is
defined (none missing). Pages use colour classes only for text, as before.

## Key files

| File | What it does |
|---|---|
| `web/resources/js/lib/motion.js` | Springs, fade, exit, durations, easings, scale, lift; page and tile variants, `pressProps`, `liftProps`, `useFill`, `fillEasing` |
| `web/resources/js/lib/useRollingNumber.js` | A figure rolling to a new value on spring.number (replaces `useCountUp`) |
| `web/resources/js/lib/triggerOrigin.js` | The control that opened a modal: its scale origin and focus return |
| `web/resources/js/components/AppRoot.jsx` | `MotionConfig reducedMotion="user"`; tooltips at 250 ms |
| `web/resources/js/components/PageTransition.jsx` | Page entry variants, exit, keyed by path |
| `web/resources/js/components/NavRail.jsx`, `Tabs.jsx` | Shared-layout pill, underline and thumb |
| `web/resources/js/components/Dialog.jsx`, `Sheet.jsx`, `Toast.jsx` | Radix kept mounted through Motion exits (`forceMount` inside `AnimatePresence`) |
| `web/resources/js/components/Money.jsx`, `WalletCard.jsx`, `StatCard.jsx` | Rolling money |
| `web/resources/js/components/FundingRing.jsx`, `ProgressBar.jsx`, `RiskExplanation.jsx`, the three charts | Fills on spring.fill |
| `web/resources/css/app.css` | Overlay, tooltip and shimmer keyframes on the spring tokens |
| `web/scripts/screenshots.mjs` | `checkV1Styling` sweep |
| `web/resources/js/components/Motion.test.jsx`, `lib/motion.test.js` | Tests below |

## Design decisions and alternatives

| Decision | Alternative | Why |
|---|---|---|
| Motion springs with `reducedMotion="user"` | v1's duration and bezier tweens | v2 asks for springs for movement; Motion's own reduced-motion switch is v2's fallback, so it can't be forgotten in one component |
| Tiles carry the entry variants; pages don't change | Wrap every page's tiles in `motion` elements | Motion passes variant labels through plain elements, so Card and StatCard stagger in render order on every page without touching 50 pages |
| CSS forms for toggles and small overlays | Rewrite them in Motion | The tokens include the CSS forms for exactly this; a CSS knob needs no JS animation |
| Recharts with an easing built from `easing-spring-fill` | Keep `ease-out` | The bars grow on the same curve as the rings |
| Focus return and origin from one captured trigger | Add `Dialog.Trigger` to every call site | Call sites open dialogs from state (a row's action, a form result); one capture in the component fixes all of them |
| Money rolls only on change | Keep v1's count-up from 0 | v2's rule; a count-up also misreads the balance while it runs |
| Chart hover (siblings dim, donut stroke grows) not added | Add it | Not in this PR's list; Recharts' own active shape and tooltip still apply |

## Sample code

The page entry needs no change to any page: the page wrapper staggers whatever tiles render
inside it.

```js
export const staggerDelay = (index) => Math.min(index, STAGGER_CAP) * duration.stagger;

export function pageVariants(reduced) {
    return {
        hidden: {},
        show: { transition: { delayChildren: reduced ? 0 : staggerDelay } },
        leave: { opacity: 0, transition: exit },
    };
}

export function tileVariants(reduced) {
    return reduced
        ? { hidden: { opacity: 0 }, show: { opacity: 1, transition: fade } }
        : { hidden: { opacity: 0, y: 8 }, show: { opacity: 1, y: 0, transition: spring.smooth } };
}
```

```jsx
// PageTransition: keyed by path, so partial reloads and polls don't replay it.
<AnimatePresence mode="wait">
    <motion.div key={path} variants={pageVariants(reduced)} initial="hidden" animate="show" exit="leave">
        {children}
    </motion.div>
</AnimatePresence>

// Card: a tile of the page entry.
<motion.section variants={tileVariants(reduced)} className="min-w-0 rounded-xl bg-surface p-5 shadow-card ...">
```

## Unit test tables

### Motion tokens and fallbacks (`resources/js/lib/motion.test.js`)

| TC No | Input | Expected output | Actual output | Result |
|---|---|---|---|---|
| TC-R3-M01 | Each of `duration.instant/fast/base/slow/stagger/shimmer` | Equals `duration-*` in tokens.json | As expected (6 cases) | Pass |
| TC-R3-M02 | Each of `ease.out/in/standard` | Equals `easing-*` | As expected (3 cases) | Pass |
| TC-R3-M03 | Each spring | `visualDuration` and `bounce` as in its CSS form's token; settle time as `duration-spring-*`; a `linear()` curve exists | As expected (5 cases) | Pass |
| TC-R3-M04 | All springs | Only snappy bounces, at most 0.12 | As expected | Pass |
| TC-R3-M05 | `scale.press`, `lift.hover` | 0.97, -2px | As expected | Pass |
| TC-R3-M06 | `exit`, `fade`, row exit, page leave | duration-fast with easing-in / easing-out; no spring on any exit | As expected | Pass |
| TC-R3-M07 | Tile variants, motion and reduced | Rise 8 px on spring.smooth; reduced: opacity only, fade | As expected | Pass |
| TC-R3-M08 | Tile index 0, 1, 8, 20 | 0, 0.03, 0.24, 0.24 s (capped) | As expected (4 cases) | Pass |
| TC-R3-M09 | Page variants, reduced | No stagger | As expected | Pass |
| TC-R3-M10 | `pressProps` normal / reduced / disabled | 0.97 on spring.press / none / none | As expected | Pass |
| TC-R3-M11 | `liftProps` normal / reduced | -2 px, 0.99 on spring.smooth / none | As expected | Pass |
| TC-R3-M12 | `fillTransition` first / later / reduced | spring.fill / spring.smooth / instant | As expected | Pass |
| TC-R3-M13 | `rowExit` reduced / normal | Keeps height / closes up | As expected | Pass |

### Patterns (`resources/js/components/Motion.test.jsx`)

| TC No | Input | Expected output | Actual output | Result |
|---|---|---|---|---|
| TC-R3-P01 | NavRail, Dashboard active | One pill in the rail and one in the bar; the link itself has no accent | As expected | Pass |
| TC-R3-P02 | NavRail, no active item (blank) | No pill | As expected | Pass |
| TC-R3-P03 | Tabs, second tab selected | Exactly one indicator, inside the selected tab | As expected | Pass |
| TC-R3-P04 | Card outside a page transition | Renders fully visible | As expected | Pass |
| TC-R3-P05 | `<Money value={17500} roll />` first render | Shows 17,500.00, no count from 0 | As expected | Pass |
| TC-R3-P06 | Same | Hidden copy "MVR 17,500.00" for screen readers; the figure is `aria-hidden` | As expected | Pass |
| TC-R3-P07 | Money without `roll` | No hidden copy | As expected | Pass |
| TC-R3-P08 | `<Money value={null} roll />` (invalid) | The dash | As expected | Pass |
| TC-R3-P09 | `FILL_CURVE` | Equals tokens.json `easing-spring-fill` | As expected | Pass |
| TC-R3-P10 | `fillEasing` at -1, 0, 0.5, 1, 2 | 0, 0, the middle point, 1, 1 | As expected (5 cases) | Pass |
| TC-R3-P11 | `curveEasing([0, 1])(0.25)`; 101 samples | 0.25; never decreasing | As expected | Pass |
| TC-R3-P12 | Trigger at (700, 320), panel 520 × 300 in 1440 × 900 | Origin `240px 20px` | As expected | Pass |
| TC-R3-P13 | No trigger (blank) | `50% 50%` | As expected | Pass |
| TC-R3-P14 | Focused button / body with a recent press / stale press / no document | The button / the pressed control / null / null | As expected | Pass |
| TC-R3-P15 | Trigger element / press point / nothing | Its centre / the press / null | As expected | Pass |
| TC-R3-P16 | `returnFocus` on a connected, a removed and no element | Focuses only the connected one | As expected | Pass |
| TC-R3-P17 | Bottom sheet 400 px: drag 0, 119, 121 px; 40 px at 600 px/s; up 50 px (invalid) | Stays, stays, closes, closes, stays | As expected (5 cases) | Pass |
| TC-R3-P18 | Closed Dialog and closed Sheet | Render nothing | As expected | Pass |
| TC-R3-P19 | `MAX_TOASTS` | 3 | As expected | Pass |
| TC-R3-P20 | Skeleton default | Waits 150 ms (invisible at first) | As expected | Pass |
| TC-R3-P21 | Skeleton `delay={0}` | Shimmers, `aria-hidden` | As expected | Pass |

Updated: TC-R2-T01 to T03 (the underline and thumb are now one sliding element, not a border or
background on the tab) and the WalletCard balance test (the first render shows the balance, with
one hidden copy for screen readers).

### Browser checks (headless Chrome, `--motion=full` and reduced)

These ran against the built app to confirm the patterns move, and stop moving with reduced motion.
They are evidence for this PR, not committed tests.

| TC No | Input | Expected output | Actual output | Result |
|---|---|---|---|---|
| TC-R3-B01 | Investor: Overview → Wallet, pill sampled every 40 ms | Slides 120 → 312 px | 131, 197, 239, 284, 305, 311, 312, 313 | Pass |
| TC-R3-B02 | Same, reduced motion | Jumps | 120, then 312 | Pass |
| TC-R3-B03 | Wallet tiles 150 ms after the visit / settled | Mid-rise / opacity 1, no transform | opacity 0.94 to 0.96, the last 0.3 to 0.4 px of the rise left / 1, none | Pass |
| TC-R3-B04 | Same, reduced motion | No transform | none | Pass |
| TC-R3-B05 | Top up dialog after 60 ms | Scaling from the button (origin set) | scale 0.956, origin 279px 150px | Pass |
| TC-R3-B06 | Same, reduced motion | Fade only | No transform, opacity 0.88 | Pass |
| TC-R3-B07 | Dialog, side sheet, bottom sheet: Escape | Exit plays, then focus on the opening button | Mid-exit sampled; focus on "Open dialog", "Open side sheet", "Open bottom sheet" (was `<body>` before the fix) | Pass |
| TC-R3-B08 | Bottom sheet dragged past 30 % | Closes | Closed | Pass |
| TC-R3-B09 | Four toasts in a row | Three settle; the oldest leaves to the right | 3 settled; the first sampled leaving at x 2.7 px | Pass |
| TC-R3-B10 | Console during all of the above | No errors or warnings | None | Pass |

### Tooling and suites

| TC No | Input | Expected output | Actual output | Result |
|---|---|---|---|---|
| TC-R3-K01 | `npm run check:contrast` | Every pair at AA in 4 combinations | 296 pairs, 0 below AA, exit 0 | Pass |
| TC-R3-K02 | `check:a11y --all --widths=1440,390`, 4 combinations, reduced motion, with the v1 sweep | Every page passes | 50 pages × 4 combinations × 2 widths = 400 checks, 0 problems, exit 0 (after the canvas check was made to confirm itself; see Accessibility) | Pass |
| TC-R3-K03 | Same with `--motion=full`, checked after animations settle | Every page passes | 400 checks, 0 problems, exit 0 | Pass |
| TC-R3-K04 | Sweep against a page with a monospace paragraph, a bordered tile, a patterned block and no canvas gradient (invalid) | All four reported | All four reported; 0 on the clean page | Pass |
| TC-R3-K05 | `PAO_DISABLE=1 php artisan test` | All pass, exit 0, no warnings | 1544 passed, exit 0 | Pass |
| TC-R3-K06 | `npm test` | All pass, exit 0 | 445 passed (41 files), exit 0 | Pass |
| TC-R3-K07 | `pytest` | All pass, exit 0 | 324 passed, exit 0 | Pass |

## Accessibility

Three full runs of `npm run check:a11y -- --all --widths=1440,390 --theme=conventional,shariah,conventional-dark,shariah-dark`
on 1 Dec 2026. Each covered every page in the list (50, including the design preview), all four
combinations, at 1440 and 390 px: 400 checks per run (axe-core WCAG 2.2 A/AA, console errors,
sideways scrolling, layout checks, and the new v1 sweep), plus the mode-switch, theme-toggle and
no-flash checks.

1. **Reduced motion, first run: 1 problem in 400.** The sweep said `onboarding-borrower-review`
   at 1440 in Shariah dark was not on the canvas gradient. The other three combinations of that
   page passed, and three re-runs of the page in all four passed. A real v1 leftover would fail
   every time, so this reads like the intermittent mid-check navigation already seen once in
   REDESIGN-1 (on `register`), caught before the stylesheet applied. The canvas check now looks
   again after 500 ms before failing, and names the URL if it ever fails again.
2. **Motion on (`--motion=full`), checked after the animations settle: 0 problems, exit 0.**
3. **Reduced motion again, with that change: 0 problems, exit 0.** No retries were needed.

`npm run check:contrast`: 296 pairs, 0 below AA (no token changed in this PR).

No screenshots were saved.

## Where our rules differ from v2's

None of v2's motion rules conflicted with ours. The wording rules are unchanged from REDESIGN-1
and 2 (ours win: "markup", the `RiskWording` list, buttons that name the amount).

## Limitations

- Chart hover effects (siblings dimming to 60 %, the donut stroke growing) were not added; they
  were not on this PR's list.
- The skeleton doesn't cross-fade into the content; the content's own tile entry does that job on
  page visits.
- The money roll is tested for its first render and its screen-reader copy; the roll itself is
  checked in the browser, not by a unit test (the test renderer runs no effects).

## Viva: what to be ready to explain

- **What a spring is, and why v2 prefers it.** A spring is described by how long it looks
  (`visualDuration`) and how much it overshoots (`bounce`), not by a fixed curve. It starts from
  wherever the element is, so an interrupted animation (a second click) carries on smoothly. Our
  springs don't overshoot, except `snappy`'s tiny 0.12 for sliding indicators.
- **`reducedMotion="user"`.** One setting at the top of the app makes Motion skip every movement
  when the OS asks, while fades and colour still happen. That is why most components have no
  reduced-motion code; the ones that do (fills, money, the page fade) animate things Motion doesn't
  count as movement, such as a stroke offset or a width.
- **Shared layout (`layoutId`).** The nav pill and the tab indicator are drawn only inside the
  active item. When the active item changes, Motion sees the same `layoutId` appear somewhere else,
  measures both positions and animates between them. It works because the layout is persistent:
  Inertia keeps the rail mounted between pages.
- **Variant propagation.** The page wrapper says "hidden, then show"; every Card and StatCard below
  it, however deep, picks the labels up and runs its own variant, in render order, which is what
  makes the stagger work without any page changing.
- **Radix with Motion exits.** Radix normally unmounts a closed dialog at once. `forceMount` keeps
  it rendered and `AnimatePresence` decides when it really goes, after the exit animation.
- **Focus return.** Without `Dialog.Trigger`, Radix doesn't know where to send focus back. We
  capture the opening control ourselves, during the render that opens the dialog, before an
  `autoFocus` field inside it takes focus.
- **CSS forms of springs.** `linear()` in CSS can list many points of a curve; tokens.json samples
  each spring into one, so a CSS transition can follow the same physics without JavaScript.
