# NavRail

The floating, rounded icon rail on the left, with tooltips and an accent pill that slides to the active item; below 768px it becomes a bottom bar with labels.

**Consumer provides:** `role` (`investor` | `borrower` | `admin`, picks the item set from `NAV`) or custom `items`; `value`/`onChange` (or links via `href`); optional `footerItems` (Settings, Help), `layout` (`auto` default, `rail`, `bar`), `brand`.

| Role | Items |
|---|---|
| Investor | Overview · Marketplace · Investments · Wallet · Statements |
| Borrower | Overview · Financing · Payments · Documents |
| Admin | Overview · Review queue (badge) · Campaigns · Users · Shariah board · Reports |

**States:** item default (`ink-muted`) · hover (`ink`, tooltip after 250ms) · active (on the `accent` pill, `on-accent` icon, `aria-current="page"`) · pressed (icon 0.92) · focus (ring + tooltip) · badge (count in `danger`).

```jsx
<NavRail role="admin" value="review" />
```

- 88px wide, `surface`, `radius-xl`, `shadow-card`, sticky with 24px insets.
- Bottom bar: 5 items max, labels always shown, safe-area inset at the bottom.
- In Inertia, render it in a persistent layout so the pill can slide between pages.
