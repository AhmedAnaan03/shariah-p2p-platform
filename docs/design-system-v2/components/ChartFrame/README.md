# ChartFrame

The tile every chart sits in: title, subtitle, actions, a legend, and an optional Chart / Table toggle as the accessible alternative.

**Consumer provides:** `children` (a chart); optional `title`, `subtitle`, `actions`, `legend` (`label`, `color`, `opacity`, `pattern`), `table` (`columns`, `rows`) and `footer`.

```jsx
<ChartFrame title={t('schedule')} legend={[{ label: t('principal'), color: 'var(--chart-bar)' }, { label: 'Upcoming', pattern: true }]}
  table={{ columns, rows }}>
  <RepaymentScheduleChart data={data} />
</ChartFrame>
```

- Legend whenever there are two or more series; legend text is `ink-muted`, never the series colour.
- Supply `table` for every chart a user might need exact values from.
