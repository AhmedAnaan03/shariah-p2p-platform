# HorizontalBarChart

Ranked magnitudes as rounded bars on pale tracks, with labels left and values right; optionally coloured by risk grade.

**Consumer provides:** `data` (`label`, `value`, optional `grade` or `color`); optional `highlight` (index), `max`, `formatValue`, `barHeight`.

```jsx
<HorizontalBarChart data={[{ label: 'Lowest', grade: 'A', value: 52000 }, …]} formatValue={v => formatMoney(v, { compact: true, decimals: 0 })} />
```

- With `grade`, each row shows the grade letter chip, so colour is never the only key.
- Bars grow from the left on first view (`spring.fill`); hover dims the other rows.
