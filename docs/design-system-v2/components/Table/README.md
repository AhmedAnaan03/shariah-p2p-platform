# Table

A roomy, borderless data table on a tile: sunken header pill, 18px rows, soft hover rows, sortable headers, a search icon button that expands and a Filters pill.

**Consumer provides:** `columns` (`key`, `header`, `sortable`, `numeric`, `render`, `sortValue`), `rows`, `rowKey`; optional `title`, `toolbar` (e.g. a segmented filter), `searchable` (+ `onSearch` for server search), `filters` (active count; `0` shows the pill without a count) + `onFiltersClick`, `selectable` (+ controlled `selected`), `sort`/`defaultSort`/`onSortChange`, `onRowClick`, `rowActions`, `loading`, `emptyState`.

**States:** default · row hover (`surface-hover`, rounded row ends) · selected (checkbox, hover ground) · sorted column (header in `ink`, arrow icon, `aria-sort`) · search open (pill widens to 240px on `spring.smooth`) · filters active (pill in `accent` with count) · loading (skeleton rows) · empty (EmptyState in the body).

```jsx
<Table title="All investments" searchable filters={0} selectable defaultSort={{ key: 'invested', dir: 'desc' }}
  columns={[{ key: 'name', header: 'Business', sortable: true, render: r => <EntityCell name={r.name} sub={r.sector} /> },
            { key: 'invested', header: t('invested'), numeric: true, sortable: true, render: r => formatMoney(r.invested) },
            { key: 'status', header: 'Status', render: r => <StatusBadge status={r.status} /> }]}
  rows={rows} />
```

- Numeric columns: `numeric: true` right-aligns and sets tabular figures.
- No zebra stripes, no vertical or horizontal rules.
- Under 768px, collapse to a list of two-line rows (EntityCell + amount + status) rather than scrolling sideways when there are more than 4 columns.
