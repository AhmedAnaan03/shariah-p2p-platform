# Sheet

A panel that slides in from the right (desktop) or up from the bottom (mobile), for filters, details and secondary tasks without leaving the page.

**Consumer provides:** `open`, `onClose`, `title`, `side` (`right` | `bottom`); optional `description`, `children`, `footer`.

**States:** entering (right: x 32px → 0 + fade; bottom: from 100%) on `spring.smooth` · open · leaving (fast). Bottom sheets show a grab handle and close on a downward drag past 30%.

```jsx
<Sheet open={open} side="right" onClose={close} title="Filters" footer={<Button variant="primary">Show 4 results</Button>}>…</Sheet>
```

- Right sheet: 440px wide, inset 12px, `radius-xl`. Bottom sheet: top corners `radius-2xl`, max 85% height.
- Same focus rules as Modal. Reduced motion: fade only.
