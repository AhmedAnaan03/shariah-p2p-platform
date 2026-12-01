# StatCard

One headline figure with its label, an optional delta pill and hint, inside a tile.

**Consumer provides:** `label`, `value` (number or preformatted string), `format` (`money` default, `percent`, `count`), optional `delta` (number = %), `deltaLabel` or `hint`, `icon`, `hero`, `loading`.

**States:** default · hero (40px figure for the one number a dashboard is about) · loading (skeleton in place of the figure) · delta up (`success-soft`) · delta down (`danger-soft`). Deltas always carry an arrow icon, not colour alone.

```jsx
<StatCard label={t('returnEarned')} value={18412.75} delta={1.8} deltaLabel="this year" />
```

- Money values roll to new values (`spring.number`); first render shows the value without rolling.
- Label is mode-aware wording (`t('returnEarned')`), never a hard-coded "Interest earned".
