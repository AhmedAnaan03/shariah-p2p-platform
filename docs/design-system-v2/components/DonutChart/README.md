# DonutChart

Part-to-whole for up to four categories plus "Other", with a centre total and a legend that lists value and share.

**Consumer provides:** `data` (`label`, `value`, optional `color`); optional `centerLabel`, `centerValue`, `formatValue`, `size`, `thickness`.

**States:** drawing (sweeps in on `spring.fill`) · hover (slice +4px, others 35%, centre shows the slice's share; legend row highlights) · default.

```jsx
<DonutChart centerLabel="Invested" centerValue="MVR 216k" data={[{ label: 'Hospitality', value: 86400 }, …]} />
```

- Colours follow the fixed order `chart-1` … `chart-4`, with `chart-5` for Other; anything beyond four folds into Other.
- 2px gaps between slices. Never more than five slices; use HorizontalBarChart for rankings.
