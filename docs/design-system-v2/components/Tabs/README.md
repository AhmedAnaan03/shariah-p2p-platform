# Tabs

Two looks, one behaviour: an **underline** tab bar for sections of a page, and a **segmented** control for switching a view or filter. The indicator slides on `spring.snappy`.

**Consumer provides:** `items` (`id`, `label`, optional `count`, `icon`, `disabled`), `value`/`onChange` or `defaultValue`, `variant`, `size`, `aria-label`.

**States:** default (`ink-muted`) · hover (`ink`) · active (`ink`, indicator under/behind it) · disabled · focus (ring). Arrow keys move between tabs (roving tabindex).

```jsx
<Tabs variant="segmented" size="sm" aria-label="Range" defaultValue="12m" items={[{ id: '3m', label: '3M' }, { id: '12m', label: '12M' }, { id: 'all', label: 'All' }]} />
```

- Underline: 2px `ink` bar. Segmented: `surface-raised` thumb with `shadow-pill` on a `surface-sunken` track.
- Use segmented for 2–4 short options that change the same view; underline for page sections.
- Reduced motion: the indicator jumps.
