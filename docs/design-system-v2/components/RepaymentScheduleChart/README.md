# RepaymentScheduleChart

Payments (or distributions) per period as soft rounded bars on full-height tracks, with the next one highlighted, a dashed reference line and a floating tooltip card.

**Consumer provides:** `data` (`label`, `date`, `principal`, `profit`, `status`: `paid` | `due` | `upcoming` | `projected` | `overdue`); optional `highlightIndex`, `reference` + `referenceLabel`, `height`, `formatValue`.

**Encodings:** paid = solid `chart-bar` (principal) with the return segment at 60% above a 2px gap · upcoming/projected = hatched texture · highlighted/hovered = `chart-bar-active` · overdue = `!` marker above the bar and the status word in the tooltip.

```jsx
<RepaymentScheduleChart data={schedule} highlightIndex={5} reference={8240} referenceLabel="Scheduled MVR 8,240" />
```

- Words come from context: Repayment schedule / Payment schedule / Distribution schedule; Principal / Cost price; Interest / Profit / Profit share.
- Mudarabah: pass `principal: 0` and `status: 'projected'` for future quarters; the tooltip then shows only the profit share and "Projected".
- Pair with `ChartFrame table={…}` for exact values.
