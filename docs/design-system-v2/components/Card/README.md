# Card

The floating white tile everything sits on: `surface`, `radius-xl`, `shadow-card`, `space-7` padding, no border.

**Consumer provides:** `children`; optional `title` (20/26 semibold), `subtitle` (13px `ink-muted`), `actions` (links, segmented control, icon buttons) and `padding` (`none` | `sm` | `md` | `lg`).

**States:** resting · interactive hover (`interactive` or `onClick`: lifts `lift-hover` −2px with `shadow-card-hover` on `spring.smooth`) · pressed (scale 0.99) · focus (ring) when clickable.

```jsx
<Card title="History" subtitle="Last 30 days" actions={<a className="amn-link" href="/transactions">See all</a>}>…</Card>
```

- Only cards that navigate or open something are interactive. Static tiles never react to hover.
- Don't nest cards; use `surface-sunken` panels inside a card instead.
- Don't add coloured borders or left-edge accent bars.
