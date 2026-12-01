# FundingRing

A campaign's funding progress as a ring with the percentage in the centre and raised / target / days left / investors below. Fills on first view.

**Consumer provides:** `raised`, `target`; optional `daysLeft`, `investors`, `label` (default "funded"), `size`, `stroke`, `currency`.

**States:** filling (first view, `spring.fill` 0.7s) · partial · fully funded (100%, pair with a `funded` StatusBadge nearby).

```jsx
<FundingRing raised={41400} target={60000} daysLeft={12} investors={86} />
```

- Arc is `accent-strong` (3:1) on a `chart-track` ring; so it follows the mode.
- `role="img"` with a full sentence label ("69% funded: MVR 41,400.00 of MVR 60,000.00").
- Reduced motion: renders at its value.
