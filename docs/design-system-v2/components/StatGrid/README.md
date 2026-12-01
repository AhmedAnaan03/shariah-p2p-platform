# StatGrid

A responsive row of StatCards: 4 across on desktop, 2 on tablet, 1 on mobile, `space-6` gutter.

**Consumer provides:** `StatCard` children, optional `columns` (2–4).

```jsx
<StatGrid columns={3}>{/* 3 StatCards */}</StatGrid>
```

- Keep to one row per screen. More than four headline numbers means the page has no headline.
