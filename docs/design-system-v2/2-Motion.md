# Motion

Motion should feel like Apple's: subtle, physical and quick. Things are pushed into place by springs and settle without wobbling. Motion explains a change (where something came from, what is now active, that a number changed). It is never decoration.

**Rules**

- Use springs, not linear or bezier timing, for anything that moves. Use bezier easing only for colour and opacity.
- Springs are critically damped (`bounce: 0`). The one exception is `snappy`, which has a barely visible 0.12 for indicators that slide.
- Perceived duration is 160–350ms. Two springs run longer on purpose: `number` (a value rolling, 450ms) and `fill` (a ring or bar filling on first view, 700ms), because there the motion is the information.
- Entrances are ease-out (decelerate). Exits are faster (`duration-fast`, `easing-in`) and never use a spring.
- **Every animation has a reduced-motion fallback: instant, or opacity only.** Colour cross-fades stay, because they are not movement.
- Only `transform` and `opacity` animate. Never animate width, height, top or left on large elements. (The bar fills here animate `width` on 8px tracks, which is fine.)

## Tokens

Motion for React is the source (`npm i motion`, `import { motion } from "motion/react"`). Each spring also has a CSS form (`duration-spring-*` + `easing-spring-*`, a `linear()` curve sampled from the same physics) for CSS-only transitions and for these previews.

| Token | Motion `transition` | CSS form | Use |
|---|---|---|---|
| `spring.press` | `{ type: "spring", visualDuration: 0.16, bounce: 0 }` | 300ms `easing-spring-press` | Press to `scale-press` (0.97) and release |
| `spring.snappy` | `{ type: "spring", visualDuration: 0.26, bounce: 0.12 }` | 403ms `easing-spring-snappy` | Nav pill, tab underline, segmented thumb, toggles |
| `spring.smooth` | `{ type: "spring", visualDuration: 0.30, bounce: 0 }` | 517ms `easing-spring-smooth` | Page and card entry, hover lift, modal, sheet, toast |
| `spring.number` | `{ type: "spring", visualDuration: 0.45, bounce: 0 }` | 734ms `easing-spring-number` | Money rolling to a new value |
| `spring.fill` | `{ type: "spring", visualDuration: 0.70, bounce: 0 }` | 1135ms `easing-spring-fill` | FundingRing, ProgressBar, chart bars on first view |
| `duration-fast` | `{ duration: 0.16, ease: [0.22, 1, 0.36, 1] }` | 160ms `easing-out` | Hover colour, tooltip fade, exits (with `easing-in`) |
| `duration-slow` | `{ duration: 0.32, ease: [0.2, 0, 0, 1] }` | 320ms `easing-standard` | Mode and theme cross-fade (all colour tokens) |
| `duration-stagger` | `staggerChildren: 0.03` | 30ms | Delay between siblings on page entry |
| `scale-press` | `whileTap={{ scale: 0.97 }}` | `0.97` | Buttons, pressable cards (0.99), chips |
| `lift-hover` | `whileHover={{ y: -2 }}` | `-2px` | Interactive cards |
| `blur-backdrop` | `backdropFilter: "blur(12px)"` | `12px` | Scrim behind modals and sheets |

The CSS durations are the time to settle fully. The *visual* duration, when the motion appears done, is the `visualDuration` above.

Put the springs in one module and import them. Never write literal spring values in components:

```ts
// resources/js/design/motion.ts
import type { Transition } from "motion/react";
export const spring = {
  press:  { type: "spring", visualDuration: 0.16, bounce: 0 },
  snappy: { type: "spring", visualDuration: 0.26, bounce: 0.12 },
  smooth: { type: "spring", visualDuration: 0.30, bounce: 0 },
  number: { type: "spring", visualDuration: 0.45, bounce: 0 },
  fill:   { type: "spring", visualDuration: 0.70, bounce: 0 },
} satisfies Record<string, Transition>;
export const fade = { duration: 0.16, ease: [0.22, 1, 0.36, 1] } satisfies Transition;
export const exit = { duration: 0.16, ease: [0.4, 0, 1, 1] } satisfies Transition;
```

Wrap the app once, so Motion honours the OS setting everywhere:

```tsx
import { MotionConfig } from "motion/react";
<MotionConfig reducedMotion="user" transition={spring.smooth}>{children}</MotionConfig>
```

`reducedMotion="user"` turns off transform and layout animations when the user prefers reduced motion. Opacity and colour still animate. That *is* our fallback, so most patterns need no extra code. Where a pattern below says otherwise, do what it says.

## Patterns

### 1. Sidebar pill: shared-layout slide
The active nav item sits on one `accent` pill that slides between items. Render the pill inside the active item with a shared `layoutId`. Motion animates it from the old item to the new one.

```tsx
import { motion, LayoutGroup } from "motion/react";
<LayoutGroup id="nav">
  {items.map((it) => (
    <Link key={it.id} href={it.href} className="relative grid size-14 place-items-center rounded-lg text-ink-muted aria-[current=page]:text-on-accent"
      aria-current={it.id === active ? "page" : undefined}>
      {it.id === active && <motion.span layoutId="nav-pill" transition={spring.snappy} className="absolute inset-0 rounded-lg bg-accent" />}
      <Icon name={it.icon} className="relative" />
    </Link>
  ))}
</LayoutGroup>
```
- Inertia: the rail sits in a **persistent layout** (`Page.layout = AppLayout`), so it does not remount on visits and the pill can travel.
- Reduced motion: the pill jumps (`reducedMotion="user"` drops the layout animation).
- Tooltips: fade with `duration-fast` and a 4px x-shift after a 250ms hover delay. Reduced motion: fade only.

### 2. Page entry: fade and rise, staggered
```tsx
const page = { hidden: {}, show: { transition: { staggerChildren: 0.03 } } };
const tile = { hidden: { opacity: 0, y: 8 }, show: { opacity: 1, y: 0, transition: spring.smooth } };
<motion.div variants={page} initial="hidden" animate="show" className="grid gap-6">
  {tiles.map((t) => <motion.section key={t.id} variants={tile} className="rounded-xl bg-surface shadow-card">…</motion.section>)}
</motion.div>
```
- Rise 8px (the 6–8px band). Stagger 30ms, and stop staggering after about 8 tiles (cap the delay at 240ms) so long pages do not drag.
- Play it on Inertia page visits, not on partial reloads (`only: […]`) or polling.
- Reduced motion: opacity only, `duration-fast`.

### 3. Card hover: lift
```tsx
<motion.a whileHover={{ y: -2 }} whileTap={{ scale: 0.99 }} transition={spring.smooth}
  className="block rounded-xl bg-surface shadow-card transition-shadow hover:shadow-card-hover">…</motion.a>
```
Only cards that navigate or open something lift. Static tiles never react to hover. Reduced motion: no lift. The shadow still deepens.

### 4. Button press
```tsx
<motion.button whileTap={{ scale: 0.97 }} transition={spring.press} className="h-11 rounded-full bg-accent px-5 text-on-accent">Invest</motion.button>
```
CSS-only equivalent (used by `Button` here): `transition: transform var(--duration-spring-press) var(--easing-spring-press); &:active { transform: scale(var(--scale-press)) }`. Reduced motion: no scale. The colour change on hover stays.

### 5. Money rolling to a new value
```tsx
import { useSpring, useTransform, motion } from "motion/react";
function RollingMoney({ value }: { value: number }) {
  const v = useSpring(value, spring.number);
  useEffect(() => { v.set(value); }, [value]);
  const text = useTransform(v, (x) => formatMoney(x));
  return <motion.span className="tabular-nums" aria-label={formatMoney(value)}>{text}</motion.span>;
}
```
- The width cannot jitter because figures are tabular. Put the final value in `aria-label` so screen readers do not hear the frames.
- Roll on *change* (a payment arrives, a top-up lands). Do not roll on first render of a page. First render shows the value.
- Reduced motion: set the value instantly (`useReducedMotion()` → render `formatMoney(value)`).

### 6. Progress rings and bars: fill on first view
```tsx
const ref = useRef(null); const inView = useInView(ref, { once: true, margin: "-10% 0px" });
<motion.circle ref={ref} strokeDasharray={C} initial={{ strokeDashoffset: C }}
  animate={{ strokeDashoffset: inView ? C * (1 - pct) : C }} transition={spring.fill} />
<motion.div className="h-full rounded-full bg-accent-strong" initial={{ width: 0 }} animate={{ width: inView ? `${pct * 100}%` : 0 }} transition={spring.fill} />
```
Once per mount. Later value changes use `spring.smooth`. Reduced motion: render the final value.

### 7. Modals and sheets: scale in from the trigger
```tsx
<AnimatePresence>
  {open && (<>
    <motion.div className="fixed inset-0 bg-scrim backdrop-blur-[12px]" initial={{ opacity: 0 }} animate={{ opacity: 1 }} exit={{ opacity: 0, transition: exit }} />
    <motion.div role="dialog" style={{ transformOrigin: origin /* trigger centre, relative to the panel */ }}
      initial={{ opacity: 0, scale: 0.94 }} animate={{ opacity: 1, scale: 1, transition: spring.smooth }}
      exit={{ opacity: 0, scale: 0.97, transition: exit }} className="rounded-xl bg-surface-raised shadow-overlay" />
  </>)}
</AnimatePresence>
```
- Origin: record the trigger's centre on open (`getBoundingClientRect()`), then subtract the panel's top-left.
- Side sheet: `x: 32 → 0` with opacity. Bottom sheet (mobile): `y: "100%" → 0`, with drag-to-dismiss past 30% of its height or a downward flick.
- Reduced motion: scrim and panel fade only. No scale, no slide.

### 8. Toasts: slide in
```tsx
<motion.div layout initial={{ opacity: 0, y: 16, scale: 0.98 }} animate={{ opacity: 1, y: 0, scale: 1, transition: spring.smooth }}
  exit={{ opacity: 0, x: 12, transition: exit }} />
```
Toasts stack bottom-right (bottom-centre on mobile, above the nav bar). The `layout` prop lets the stack close up smoothly. Show at most 3. Reduced motion: fade.

### 9. Tabs and segmented controls: sliding indicator
Same technique as the nav pill: `layoutId="tabs-underline-<group>"` for the 2px `ink` underline, `layoutId="segment-<group>"` for the `surface-raised` thumb with `shadow-pill`, both on `spring.snappy`. The label colour cross-fades over `duration-fast`. Reduced motion: the indicator jumps.

### 10. Skeleton shimmer
```css
.skeleton { background: linear-gradient(90deg, var(--skeleton) 35%, var(--skeleton-shine) 50%, var(--skeleton) 65%) var(--skeleton);
  background-size: 300% 100%; animation: shimmer var(--duration-shimmer) var(--easing-standard) infinite; }
@keyframes shimmer { from { background-position: 150% 0 } to { background-position: -50% 0 } }
```
Show skeletons only after 150ms, so fast loads never flash. Cross-fade to content over `duration-fast`. Reduced motion: a static `skeleton` block with no shimmer.

### 11. Mode and theme cross-fade
All colour tokens are registered with `@property … syntax: "<color>"`, and `:root` transitions them over `duration-slow` with `easing-standard`. Switching `data-mode` or `data-theme` therefore cross-fades the canvas gradient, tiles, text and accent together. Shadows (not interpolable as tokens) switch at the midpoint, which is not noticeable. This applies with reduced motion too.

### 12. Charts
- Tooltip card: fades in over `duration-fast`, then follows the hovered bar on `spring.smooth`.
- Hovered bar: siblings dim to 60% over `duration-fast`. Donut slice: its stroke grows 4px on `spring.smooth`.
- Bars grow from the baseline on first view with `spring.fill`. Data updates after that use `spring.smooth`.
- Reduced motion: no growth. Bars render at their values. Tooltips still fade.

## Checklist before shipping a motion
1. Does it explain a change? If not, remove it.
2. Does it use a token from `spring` (or `duration-fast` for colour)?
3. Does it animate only transform and opacity?
4. With *Reduce motion* turned on in the OS, does it become instant or a fade?
5. Can the user act before it finishes? It must never block input.
