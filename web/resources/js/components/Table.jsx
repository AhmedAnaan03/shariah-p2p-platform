import { router } from '@inertiajs/react';
import { AnimatePresence, motion } from 'motion/react';
import cx from '../lib/cx';
import { rowExit, useReducedMotion } from '../lib/motion';
import Icon from './Icon';

/**
 * A data table that turns into stacked cards when its container is narrower than 720 px
 * (README, "Layout across devices"), instead of scrolling sideways.
 *
 *   <Table
 *       columns={[{ key: 'name', label: 'Name' }, { key: 'amount', label: 'Amount', align: 'right', mono: true },
 *                 { key: 'open', label: <span className="sr-only">Actions</span>, render: (row) => <Button ... /> }]}
 *       rows={applicants}
 *       caption="Accounts waiting for verification"
 *   />
 *
 * A column shows row[key] unless it has render(row). `align: 'right'` and `mono` are for
 * figures (tabular, medium weight). Design system v2 Table (bundle.css .amn-table): it sits in a
 * tile, so it has no panel of its own; the header is a sunken pill with rounded ends, there are
 * no grid lines, cells are 18 × 16 px, and every other row is shaded surface-stripe (ACCOUNTS-2) with
 * rounded ends; a hovered row gets the stronger surface-hover-strong, so it shows on a striped row too.
 * `stack="wide"` stacks below 960 px instead, for tables with many columns that would not fit
 * at 720 (the design system's rule is a minimum: every table narrower than 720 px stacks).
 * `stack="never"` keeps a real table at every width, for a short table built to fit a phone
 * (the cash flow table, ACCOUNTS-2), with `density="compact"` rows (40 px), `nowrap` columns
 * (amounts, dates) and `narrow: 'hide'` for a column whose content another cell repeats on phones.
 *
 * A row that disappears from `rows` (an approved user leaving the queue) closes up and fades out,
 * an exit at duration-fast with easing-in; with reduced motion it only fades.
 *
 * PB-68, dense tables (the admin lists and the user's own long lists):
 * - `sort` ({ key, dir }) and `onSort(key)`: a column with `sortable: true` has a button in its
 *   header that sorts by it (the server sorts; lib/tableQuery.js), and the header cell carries
 *   aria-sort, so a screen reader hears "sorted ascending".
 * - `rowHref(row)`: the whole row opens the record. The real, keyboard-reachable link is in the
 *   first column (the page renders it, e.g. <Reference href>); a click anywhere else on the row
 *   follows the same address, except on a link, a button or while selecting text.
 * - `stickyHeader`: the header row stays at the top of the window while the rows scroll. The
 *   table is then not wrapped in its own sideways scroll, so it must fit; give it `stack="wide"`.
 */
// Static class names, so Tailwind can find them.
const STACK = {
    default: { table: '@table-stack:block', list: '@table-stack:hidden' },
    wide: { table: '@table-wide:block', list: '@table-wide:hidden' },
    never: { table: 'block', list: 'hidden' },
};

// Static class names, so Tailwind can find them. `narrow: 'hide'` drops a column below 30rem of
// table width (its content then belongs in another cell, shown only there).
const HIDE_NARROW = 'hidden @min-[30rem]:table-cell';

// ACCOUNTS-2: amounts never wrap. A figures column (right-aligned or tabular) keeps its content
// on one line, like any column marked `nowrap`.
const nowrap = (column) => column.nowrap || column.mono || column.align === 'right';

export default function Table({ columns, rows, caption, stack = 'default', density = 'default', rowKey = (row) => row.id, sort, onSort, rowHref, stickyHeader = false }) {
    const breakpoint = STACK[stack] ?? STACK.default;
    const compact = density === 'compact';
    const reduced = useReducedMotion();
    const exit = rowExit(reduced);
    // Every cell's content collapses together, so the whole row closes up.
    const cell = { exit: { ...exit, paddingTop: 0, paddingBottom: 0 } };
    const actionColumn = columns.find((column) => column.render && typeof column.label !== 'string');

    return (
        <div className="@container">
            {/* Wide: a real table. `relative` keeps the sr-only header text inside the clip; if a
                table is still too wide for its space it scrolls inside its own border, never the page. */}
            <div className={cx('relative hidden', !stickyHeader && 'overflow-x-auto', breakpoint.table)}>
                <table className="w-full border-separate border-spacing-0 text-left">
                    {caption && <caption className="sr-only">{caption}</caption>}
                    <thead>
                        <tr>
                            {columns.map((column) => (
                                <th
                                    key={column.key}
                                    scope="col"
                                    aria-sort={column.sortable && sort?.key === column.key ? (sort.dir === 'asc' ? 'ascending' : 'descending') : undefined}
                                    className={cx(
                                        'bg-surface-sunken px-4 align-middle text-small font-normal text-ink-muted first:rounded-l-lg first:pl-5 last:rounded-r-lg last:pr-5',
                                        compact ? 'h-10' : 'h-12',
                                        stickyHeader && 'sticky top-0 z-1',
                                        column.align === 'right' && 'text-right',
                                        nowrap(column) && 'whitespace-nowrap',
                                        column.narrow === 'hide' && HIDE_NARROW,
                                    )}
                                >
                                    {column.sortable && onSort ? <SortButton column={column} sort={sort} onSort={onSort} /> : column.label}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        <AnimatePresence initial={false}>
                            {rows.map((row) => (
                                <motion.tr
                                    key={rowKey(row)}
                                    exit="exit"
                                    className={cx('group', rowHref && 'cursor-pointer')}
                                    onClick={rowHref ? (event) => openRow(event, rowHref(row)) : undefined}
                                >
                                    {columns.map((column) => (
                                        <td
                                            key={column.key}
                                            className={cx(
                                                'p-0 align-middle transition-colors duration-(--duration-fast) ease-out group-first:pt-1 group-even:bg-surface-stripe group-hover:bg-surface-hover-strong first:rounded-l-lg last:rounded-r-lg',
                                                column.narrow === 'hide' && HIDE_NARROW,
                                            )}
                                        >
                                            <motion.div
                                                variants={cell}
                                                className={cx(
                                                    'flex items-center overflow-hidden px-4 text-body text-ink',
                                                    compact ? 'min-h-(--row-compact) py-2.5' : 'min-h-(--row) py-4.5',
                                                    nowrap(column) ? 'whitespace-nowrap' : 'break-words',
                                                    column === columns[0] && 'pl-5',
                                                    column === columns.at(-1) && 'pr-5',
                                                    column.align === 'right' && 'justify-end text-right',
                                                    column.mono && 'tabular-nums text-money',
                                                )}
                                            >
                                                {column.render ? column.render(row) : row[column.key]}
                                            </motion.div>
                                        </td>
                                    ))}
                                </motion.tr>
                            ))}
                        </AnimatePresence>
                    </tbody>
                </table>
            </div>

            {/* Narrow: one card per row, label beside value. A stack="never" table has none. */}
            {stack !== 'never' && (
                <ul aria-label={caption} className={cx('space-y-3', breakpoint.list)}>
                    <AnimatePresence initial={false}>
                        {rows.map((row) => (
                            <motion.li
                                key={rowKey(row)}
                                exit={exit}
                                className={cx('overflow-hidden rounded-lg bg-surface-sunken', compact ? 'p-3' : 'p-4', rowHref && 'cursor-pointer')}
                                onClick={rowHref ? (event) => openRow(event, rowHref(row)) : undefined}
                            >
                                <dl className="space-y-2">
                                    {columns
                                        .filter((column) => column !== actionColumn)
                                        .map((column) => (
                                            <div key={column.key} className="flex justify-between gap-4">
                                                <dt className="text-small text-ink-muted">{column.label}</dt>
                                                <dd className={cx('text-right text-body text-ink', column.mono && 'tabular-nums text-money')}>
                                                    {column.render ? column.render(row) : row[column.key]}
                                                </dd>
                                            </div>
                                        ))}
                                </dl>
                                {actionColumn && <div className="mt-3 flex justify-end">{actionColumn.render(row)}</div>}
                            </motion.li>
                        ))}
                    </AnimatePresence>
                </ul>
            )}
        </div>
    );
}

/**
 * A click on a row opens its record, unless it landed on something interactive of its own (the
 * first column's link, a copy button) or the user is selecting text to copy. Ctrl/Cmd-click opens
 * a new tab, as on a link.
 */
export function openRow(event, href) {
    if (!href || event.defaultPrevented || event.target.closest('a, button, input, select, textarea, label')) return;
    if (window.getSelection()?.toString()) return;
    if (event.metaKey || event.ctrlKey) {
        window.open(href, '_blank', 'noopener');
        return;
    }
    router.visit(href);
}

/** A sortable column's header: its label and an arrow showing the order, as one button. */
export function SortButton({ column, sort, onSort }) {
    const active = sort?.key === column.key;
    const icon = active ? (sort.dir === 'asc' ? 'caret-up' : 'caret-down') : 'caret-up-down';

    return (
        <button
            type="button"
            onClick={() => onSort(column.key)}
            className={cx('-mx-1 inline-flex items-center gap-1 rounded-xs px-1 hover:text-ink', active && 'text-ink', column.align === 'right' && 'flex-row-reverse')}
        >
            {column.label}
            <Icon name={icon} size={12} />
        </button>
    );
}
