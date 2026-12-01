# REDESIGN-4 Link variants and the conventional canvas tint

A small polish pass after the three REDESIGN PRs: links get three looks in one component, and
conventional mode gets a cool blue canvas tint to mirror Shariah's sage.

## What was built

### Three link variants in TextLink

`TextLink` used to have one look: accent-coloured (`accent-ink`, blue in conventional mode) and
underlined. It now takes a `variant`:

| Variant | Where | Look |
|---|---|---|
| `action` | Standalone links: "View all requests", "Go to wallet", "Change", "Top up your wallet", "Go to Update KYC" on the KYC card | `ink`, weight 500, no underline, a trailing Phosphor arrow that slides 2 px right on hover (`spring.snappy`) |
| `inline` (default) | Links in sentences ("New here? Create an account"), form helpers ("Forgot password?"), titles in table cells, legend and stepper links | `ink` with a 1 px underline 4 px below the text, in ink at 35 % opacity, solid on hover and keyboard focus |
| `back` | Back links above a page title, and (without the chevron) breadcrumbs | `ink-muted` with a leading caret, `ink` on hover and focus |

All three keep the global 2 px focus ring from `app.css`. Under reduced motion the arrow doesn't
move; colour changes stay, since they aren't movement.

Every existing link was given a variant. Three small secondary buttons in card headers that only
navigate ("View all requests", "View all investments", "View wallet") and the KYC card's
"Go to Update KYC" became action links, since v2 puts "See all" links in that spot. Buttons that
start something stay buttons: empty-state calls to action ("Browse the marketplace", "New
request"), per-row "Open" buttons in list tables, banner and alert actions, and form submits.
Also left as they are: the nav rail and logo links (navigation, not text links), the document
row's "View" (styled as a ghost button to sit beside its "Replace" button) and the skip link.

Things that look like links but aren't, use the same classes through `linkClasses()`: the
"Choose a file" words in `FileDropzone`, and `Button variant="link"` (the range slider's
"Reset"). `Term`'s dotted underline now darkens to ink on hover instead of the accent.

A guard test (`no-accent-underline-links.test.js`) scans every page, component, helper and
stylesheet and fails if any line outside `TextLink.jsx` pairs an accent colour with an
underline, so the old style can't creep back.

### Conventional canvas tint

In `tokens.json` (regenerated into `theme.css` with `npm run design:tokens`):

| Token | Theme | Before | After |
|---|---|---|---|
| `canvas` | conventional light | `#F0F2F5` | `#EEF1F6` |
| `canvas-top` | conventional light | `#E6E9EE` | `#E2E9F5` |
| `canvas-top` | conventional dark | `#131823` | `#0F192C` |

Shariah is unchanged. The light top is now a pale cool blue, the same lightness and strength as
Shariah's sage `#E1ECE5`; dark gets a faint navy glow where Shariah has its green one.

## Key files

| File | What changed |
|---|---|
| `web/resources/js/components/TextLink.jsx` | The three variants, `LINK_VARIANTS` and `linkClasses()` |
| `web/resources/js/lib/motion.js` | `arrowNudge` and `nudgeProps(reduced)` |
| `web/resources/js/components/TextLink.test.jsx` | Variant and motion tests |
| `web/resources/js/lib/no-accent-underline-links.test.js` | The guard test |
| `web/resources/js/components/Breadcrumbs.jsx`, `FileDropzone.jsx`, `Button.jsx`, `Term.jsx`, `KycReviewCard.jsx` | Moved onto the new looks |
| 17 pages | Each link given its variant |
| `web/resources/design/tokens.json`, `web/resources/css/theme.css` | The canvas tint |
| `docs/decisions.md` | Two rows |

## Design decisions and alternatives

- **Ink, not the accent, for links.** v2 uses `accent-ink` for links and "See all". Keeping
  the accent for the one primary action per view makes that action easier to find. The
  alternative was keeping v2's blue links. Logged in `decisions.md`.
- **Only inline links are underlined.** WCAG 1.4.1 asks that a link inside text is told apart
  by more than colour. A standalone action or back link has no surrounding text to be
  confused with, and its arrow or chevron is a further cue. A 35 % underline keeps the inline
  cue without making paragraphs busy; it goes solid on hover and focus.
- **The nudge is a Motion variant on the arrow, driven by the link's hover.** The alternative,
  a CSS `translate` on `group-hover`, can't use the spring; v2 asks for springs for anything that
  moves. Putting the props in `lib/motion.js` beside `pressProps` and `liftProps` makes reduced
  motion a pure function that is easy to test.
- **Breadcrumbs use the back look without the chevron**, since the caret separators already
  point the way and a chevron on every crumb would double them.
- **Card-header "View all" buttons became links.** They only navigate; a button suggests an
  action. Empty-state CTAs stay as buttons because there they are the view's main action.
- **Canvas values chosen to mirror Shariah's**, rather than a stronger blue, so the two modes
  differ by hue at the same quiet strength.

## Sample code

`TextLink.jsx`, the variants as data, with the arrow's motion only on the action variant:

```jsx
export const LINK_VARIANTS = {
    action: 'inline-flex items-center gap-1 rounded-xs font-medium text-ink',
    inline: 'rounded-xs text-ink underline decoration-ink/35 decoration-1 underline-offset-4 hover:decoration-ink focus-visible:decoration-ink',
    back: 'inline-flex items-center gap-1 rounded-xs text-ink-muted hover:text-ink focus-visible:text-ink',
};

export default function TextLink({ href, variant = 'inline', external = false, className = '', children, ...props }) {
    const reduced = useReducedMotion();
    const kind = LINK_VARIANTS[variant] ? variant : 'inline';
    // ...
    return (
        <Element href={href} className={classes} data-variant={kind} {...(kind === 'action' ? nudgeProps(reduced) : {})} {...props}>
            {kind === 'back' && <Icon name="caret-left" size={16} />}
            {children}
            {kind === 'action' && (
                <motion.span className="inline-flex" variants={arrowNudge}>
                    <Icon name="arrow-right" size={16} />
                </motion.span>
            )}
        </Element>
    );
}
```

The link sets `whileHover: 'hover'`; Motion passes the label down to the arrow, whose
`arrowNudge.hover` is `{ x: 2, transition: spring.snappy }`. With reduced motion `nudgeProps`
returns `{}`, so nothing triggers the variant.

## Unit test tables

### TextLink (`web/resources/js/components/TextLink.test.jsx`)

| TC No | Input | Expected output | Actual output | Result |
|---|---|---|---|---|
| TC-R4-L01 | No `variant` (blank) | Inline: `text-ink`, `underline`, `decoration-1`, `decoration-ink/35`, `underline-offset-4`, solid on hover and focus | As expected | Pass |
| TC-R4-L02 | `variant="fancy"` (invalid) | Falls back to inline, underlined | As expected | Pass |
| TC-R4-L03 | `variant="action"` | `text-ink`, `font-medium`, no underline, arrow after the words and hidden from screen readers | As expected | Pass |
| TC-R4-L04 | `variant="back"` | `text-ink-muted`, ink on hover and focus, no underline, chevron before the words | As expected | Pass |
| TC-R4-L05 | Each variant's classes | No class removes the focus outline; none uses the accent | As expected | Pass |
| TC-R4-L06 | `external` with `variant="action"` | A plain `<a href>` with the action look | As expected | Pass |
| TC-R4-L07 | `nudgeProps(false)`, `arrowNudge` | `whileHover: 'hover'`; hover is x 2 on `spring.snappy`, rest is x 0 | As expected | Pass |
| TC-R4-L08 | `nudgeProps(true)` (reduced motion) | `{}`: no hover animation | As expected | Pass |

### Guard (`web/resources/js/lib/no-accent-underline-links.test.js`)

| TC No | Input | Expected output | Actual output | Result |
|---|---|---|---|---|
| TC-R4-G01 | The old class string, the old `Button` link variant, a CSS rule with `var(--accent-ink)` and `underline` (invalid); the new inline classes, an accent eyebrow with no underline, an empty string (valid, blank) | `true` for the three invalid ones, `false` for the rest | As expected | Pass |
| TC-R4-G02 | Every `.js`, `.jsx` and `.css` file under `resources/` except tests | More than 100 files, including `Breadcrumbs.jsx` and `app.css` | As expected | Pass |
| TC-R4-G03 | Every line of those files, outside `TextLink.jsx` | No line pairs an accent colour with an underline | No hits | Pass |

### Tokens and suites

| TC No | Input | Expected output | Actual output | Result |
|---|---|---|---|---|
| TC-R4-T01 | `npm run check:contrast` after the token change | All pairs pass WCAG AA; ink-muted on canvas-top at least 4.5:1 | 296 pairs, 0 below AA; ink-muted on canvas-top 5.16:1 (light), 7.59:1 (dark) | Pass |
| TC-R4-T02 | `theme.css` regenerated with `npm run design:tokens` | The staleness test (REDESIGN-1) passes | As expected | Pass |
| TC-R4-T03 | `PAO_DISABLE=1 php artisan test` | Exit 0, no warnings | 1544 passed, exit 0 | Pass |
| TC-R4-T04 | `npm test` | Exit 0 | 456 passed, exit 0 | Pass |
| TC-R4-T05 | `pytest` | Exit 0 | 324 passed, exit 0 | Pass |

## Accessibility

`npm run check:a11y -- --all --theme=conventional,shariah,conventional-dark,shariah-dark` (axe-core
WCAG 2.2 AA, reduced motion, no screenshots saved): every page at 1440, 820 and 390 px in all four
combinations, 600 checks, **all passed**, including the rendered contrast of the ink links on
every surface and of ink-muted on the new canvas top. Axe found nothing to fix.

| TC No | Input | Expected output | Actual output | Result |
|---|---|---|---|---|
| TC-R4-A01 | `check:a11y --all` in all four combinations | No axe violations, console errors or v1 drawing on any page | 600 checks, all passed, exit 0 | Pass |

## Viva: what to be ready to explain

- **Why only inline links are underlined.** WCAG 1.4.1 (Use of Colour): a link inside text needs a
  cue besides colour. A standalone link isn't sitting in text, so its position and arrow do that job.
- **Motion variants propagate.** Setting `whileHover="hover"` on the parent makes every child with a
  `hover` entry in its `variants` animate too, without the child listening for hover itself.
- **Tailwind's `/35` opacity modifier.** `decoration-ink/35` compiles to a `color-mix()` of the ink
  variable and transparent, so it follows the theme (light and dark) with no new token.
- **Why the guard test reads source files.** A visual regression like a blue underline wouldn't
  fail any behaviour test; scanning the source turns it into a failing build, the same idea as
  REDESIGN-2's `no-v1-tokens.test.js`.
