import { AnimatePresence, motion } from 'motion/react';
import { Fragment, useId, useState } from 'react';
import cx from '../lib/cx';
import { spring, useReducedMotion } from '../lib/motion';
import Button from './Button';
import Icon from './Icon';
import { openRow, SortButton } from './Table';

/**
 * A list of thin rows that open in place (PB-68): each record is one 56 px row with just enough
 * to identify it, and its other details open in a panel underneath. Used by the admin lists and
 * the user's own long lists.
 *
 *   <ExpandableTable
 *       caption="Live campaigns"
 *       columns={[
 *           { key: 'ref', label: 'Ref', show: 'wide', sortable: true, render: (row) => <Reference value={row.ref} size="sm" /> },
 *           { key: 'title', label: 'Title', grow: true, sortable: true, render: (row) => <TruncatedLink href={row.url}>{row.title}</TruncatedLink> },
 *           { key: 'amount', label: 'Amount', align: 'right', mono: true, sortable: true, render: ... },
 *       ]}
 *       rows={campaigns.data}
 *       details={(row) => ({ items: [{ label: 'Tenure', value: '12 months', mono: true }], action: <Button href={row.url}>Open review</Button> })}
 *       rowHref={(row) => row.url}
 *       sort={controls.sort} onSort={controls.onSort} stickyHeader
 *   />
 *
 * Columns (the Table's names, plus):
 * - `show`: 'always' (default); 'phone', only below the `list` width (640 px of the list); 'wide',
 *   from 640 px; 'wider', from 896 px; 'roomy', from 1120 px; 'widest', from 1344 px (PB-69).
 *   Give each tier no more columns than fit its width at their minimums (the title's 10rem
 *   included): a column with no room waits in the row's details for a wider list.
 * A phone column usually combines two wide ones (title and reference, amount and status), so a
 *   phone keeps the same thin row instead of stacked cards.
 * - `grow`: the column takes the room left, at least 10rem, or 7rem while the list is narrower than
 *   `list` (a phone, where a 390 px screen leaves the list 318 px for the title, the amount and its
 *   status, and the chevron), and its content truncates only when it must (the title, in a
 *   TruncatedLink). The minimum is on the cell itself, so the browser can't squeeze the column
 *   below it and let the text run into the next cell (PB-69: it did, once the Credit report column
 *   was added). On a phone the cells' side padding is 8 px instead of 12, for the same reason.
 *   A title column's second line must fit 7rem: a reference there goes without its copy button,
 *   which is in the details.
 * - `truncate`: a text column (a borrower's name) that fits its content up to 12rem, then ends
 *   in an ellipsis, never less than 6rem. Every other column is sized to its content and never
 *   wraps.
 * - `fullText(row)`: the column's whole text, for a column that may truncate. It becomes the
 *   cell's `title` (shown on hover) and an item at the top of the row's details, so the whole
 *   text can always be read.
 * - `sortKey`: what `onSort` receives when it differs from `key` (a phone column sorting by title).
 *
 * `details(row)` returns `{ items, notice, action }` (or null for a row with nothing more): items
 * are `{ label, value, mono, hideFrom }` in a 2, 3 or 4 column grid on a sunken surface (`hideFrom:
 * 'wide' | 'wider'` drops an item once its own column shows in the row), `notice` an Alert,
 * `action` usually "Open review". Without `details` there is no expand column at all.
 * `expandOn="narrow"` is for a list whose row already shows everything at full width (wallet
 * entries, activity history): only below the `list-full` width (896 px), where columns are
 * dropped, can a row open to show them.
 *
 * Interaction: a click anywhere on the row opens the record (`rowHref`, the same page as the
 * title's link; Cmd or Ctrl opens a new tab; a click on a link, a button or while selecting text
 * is left alone). Only the chevron opens and closes the row: a real button with aria-expanded and
 * aria-controls, whose click stops there so it never also opens the record. By keyboard, the
 * title's link is the row's one link (Enter opens it), then the chevron. Any number of rows can
 * be open; "Expand all" and "Collapse all" sit above. The panel opens on spring.smooth; with
 * reduced motion it is instant. Rows keep the alternating shading, counted per record, so an open
 * panel never shifts the stripes.
 */
/** A truncating column's cell: a plain string gets the ellipsis itself; components truncate on their own. */
export function cellContent(column, row) {
    const content = column.render ? column.render(row) : row[column.key];
    if ((column.grow || column.truncate) && (typeof content === 'string' || typeof content === 'number')) {
        return <span className="block min-w-0 truncate">{content}</span>;
    }
    return content;
}

/** The details' first items: the whole text of every column that may truncate, once each. */
export function fullTextItems(columns, row) {
    const items = [];
    for (const column of columns) {
        if (!column.fullText) continue;
        const value = column.fullText(row);
        if (value === null || value === undefined || value === '') continue;
        const label = column.fullTextLabel ?? column.label;
        const existing = items.find((item) => item.value === value);
        // A phone column repeats a wide one: keep the wide column's label.
        if (existing) {
            if (column.show !== 'phone') existing.label = label;
            continue;
        }
        items.push({ label, value, full: true });
    }
    return items;
}

// Static class names: the room each kind of column may take.
const CELL_WIDTH = {
    grow: 'w-full max-w-0 min-w-28 @list:min-w-40',
    // A phone column is only shown below `list`.
    growPhone: 'w-full max-w-0 min-w-28',
    truncate: 'w-px min-w-24 max-w-48',
    fit: 'w-px',
};

function cellWidth(column) {
    if (column.grow) return column.show === 'phone' ? CELL_WIDTH.growPhone : CELL_WIDTH.grow;
    return column.truncate ? CELL_WIDTH.truncate : CELL_WIDTH.fit;
}

const SHOW = {
    always: '',
    phone: '@list:hidden',
    wide: 'hidden @list:table-cell',
    wider: 'hidden @list-full:table-cell',
    roomy: 'hidden @list-roomy:table-cell',
    widest: 'hidden @list-widest:table-cell',
};

// The tiers a column is visible in, for the rounded ends of the first and last visible cell.
const TIERS = {
    always: ['phone', 'wide', 'wider', 'roomy', 'widest'],
    phone: ['phone'],
    wide: ['wide', 'wider', 'roomy', 'widest'],
    wider: ['wider', 'roomy', 'widest'],
    roomy: ['roomy', 'widest'],
    widest: ['widest'],
    narrow: ['phone', 'wide'],
};
// Static class names, one per width band, so Tailwind can find them.
const ROUND_LEFT = {
    phone: '@max-list:rounded-l-lg',
    wide: '@list:@max-list-full:rounded-l-lg',
    wider: '@list-full:@max-list-roomy:rounded-l-lg',
    roomy: '@list-roomy:@max-list-widest:rounded-l-lg',
    widest: '@list-widest:rounded-l-lg',
};
const ROUND_RIGHT = {
    phone: '@max-list:rounded-r-lg',
    wide: '@list:@max-list-full:rounded-r-lg',
    wider: '@list-full:@max-list-roomy:rounded-r-lg',
    roomy: '@list-roomy:@max-list-widest:rounded-r-lg',
    widest: '@list-widest:rounded-r-lg',
};

/** Rounded-end classes for each column: left on the first visible cell of each width, right on the last. */
export function roundedEnds(columns, expandable, narrowOnly = false) {
    const all = expandable ? [...columns, { key: '__expand', show: narrowOnly ? 'narrow' : 'always' }] : columns;
    return all.map((column) =>
        cx(
            ...Object.keys(ROUND_LEFT).map((tier) => {
                const visible = all.filter((c) => (TIERS[c.show ?? 'always'] ?? TIERS.always).includes(tier));
                return cx(visible[0] === column && ROUND_LEFT[tier], visible.at(-1) === column && ROUND_RIGHT[tier]);
            }),
        ),
    );
}

/** A row's click handler: open `href` (Table's openRow: not from a link, a button or a text selection; Cmd or Ctrl for a new tab). */
export function rowClick(href) {
    return href ? (event) => openRow(event, href) : undefined;
}

/** The chevron's click: open or close the row, and stop there so the row's own click doesn't open the record. */
export function chevronClick(event, toggle) {
    event.stopPropagation();
    toggle();
}

/** The set with `key` added or removed. */
export function toggled(set, key) {
    const next = new Set(set);
    if (next.has(key)) {
        next.delete(key);
    } else {
        next.add(key);
    }
    return next;
}

/** The panel's opening: spring.smooth, or instant with reduced motion (it is movement). */
export function panelTransition(reduced) {
    return reduced ? { duration: 0 } : spring.smooth;
}

export default function ExpandableTable({
    columns,
    rows,
    caption,
    details,
    rowKey = (row) => row.id,
    rowLabel = (row) => row.title ?? row.name ?? row.ref,
    rowHref,
    sort,
    onSort,
    stickyHeader = false,
    defaultExpanded = [],
    expandOn = 'always',
}) {
    const reduced = useReducedMotion();
    const id = useId();
    const [open, setOpen] = useState(() => new Set(defaultExpanded));
    const [closing, setClosing] = useState(() => new Set());
    const expandable = typeof details === 'function';
    // Static class names: with expandOn="narrow" the chevron, its column and the panels go at 896 px.
    const narrowOnly = expandOn === 'narrow';
    const expandShow = narrowOnly ? '@list-full:hidden' : '';
    const withDetails = expandable ? rows.filter((row) => details(row)) : [];
    const ends = roundedEnds(columns, expandable, narrowOnly);
    const span = columns.length + (expandable ? 1 : 0);

    function toggle(key) {
        if (open.has(key)) {
            setClosing((current) => new Set(current).add(key));
        }
        setOpen((current) => toggled(current, key));
    }

    function expandAll() {
        setOpen(new Set(withDetails.map(rowKey)));
    }

    function collapseAll() {
        setClosing(new Set(open));
        setOpen(new Set());
    }

    const allOpen = withDetails.length > 0 && withDetails.every((row) => open.has(rowKey(row)));

    return (
        <div className="@container space-y-3">
            {withDetails.length > 1 && (
                <div className={cx('flex flex-wrap justify-end gap-2', expandShow)}>
                    <Button variant="ghost" size="sm" iconLeft="arrows-out-line-vertical" onClick={expandAll} disabled={allOpen}>
                        Expand all
                    </Button>
                    <Button variant="ghost" size="sm" iconLeft="arrows-in-line-vertical" onClick={collapseAll} disabled={open.size === 0}>
                        Collapse all
                    </Button>
                </div>
            )}
            <table className="w-full border-separate border-spacing-0 text-left" data-expandable-table>
                {caption && <caption className="sr-only">{caption}</caption>}
                <thead>
                    <tr>
                        {columns.map((column, index) => (
                            <th
                                key={column.key}
                                scope="col"
                                data-show={column.show ?? 'always'}
                                aria-sort={column.sortable && sort?.key === (column.sortKey ?? column.key) ? (sort.dir === 'asc' ? 'ascending' : 'descending') : undefined}
                                className={cx(
                                    'h-10 bg-surface-sunken px-3 align-middle text-small font-normal whitespace-nowrap text-ink-muted',
                                    stickyHeader && 'sticky top-0 z-1',
                                    column.align === 'right' && 'text-right',
                                    SHOW[column.show ?? 'always'],
                                    ends[index],
                                )}
                            >
                                {column.sortable && onSort ? <SortButton column={{ ...column, key: column.sortKey ?? column.key }} sort={sort} onSort={onSort} /> : column.label}
                            </th>
                        ))}
                        {expandable && (
                            <th scope="col" className={cx('h-10 w-12 bg-surface-sunken px-3', stickyHeader && 'sticky top-0 z-1', expandShow, ends.at(-1))}>
                                <span className="sr-only">Details</span>
                            </th>
                        )}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row, index) => {
                        const key = rowKey(row);
                        const detail = expandable ? details(row) : null;
                        const isOpen = Boolean(detail) && open.has(key);
                        const panelId = `${id}-panel-${key}`;
                        const stripe = index % 2 === 1 && 'bg-surface-stripe';
                        const href = rowHref ? rowHref(row) : null;

                        return (
                            <Fragment key={key}>
                                <tr className={cx('group', href && 'cursor-pointer')} data-row onClick={rowClick(href)}>
                                    {columns.map((column, c) => (
                                        <td
                                            key={column.key}
                                            className={cx(
                                                'p-0 align-middle transition-colors duration-(--duration-fast) ease-out group-hover:bg-surface-hover-strong',
                                                stripe,
                                                SHOW[column.show ?? 'always'],
                                                cellWidth(column),
                                                ends[c],
                                            )}
                                            title={column.fullText ? (column.fullText(row) ?? undefined) : undefined}
                                            data-cell={column.grow || column.truncate ? 'truncates' : undefined}
                                        >
                                            <div
                                                className={cx(
                                                    'flex min-h-(--row-thin) min-w-0 items-center gap-2 px-2 py-1 text-body text-ink @list:px-3',
                                                    // The title takes the room left and the borrower fits up to its
                                                    // maximum, both ending in an ellipsis; the rest fit their content.
                                                    !column.grow && 'whitespace-nowrap',
                                                    column.align === 'right' && 'justify-end text-right',
                                                    column.mono && 'tabular-nums text-money',
                                                )}
                                            >
                                                {cellContent(column, row)}
                                            </div>
                                        </td>
                                    ))}
                                    {expandable && (
                                        <td
                                            className={cx(
                                                'w-px p-0 align-middle transition-colors duration-(--duration-fast) ease-out group-hover:bg-surface-hover-strong',
                                                stripe,
                                                expandShow,
                                                ends.at(-1),
                                            )}
                                        >
                                            {detail && (
                                                <div className="flex min-h-(--row-thin) items-center justify-center px-0.5 @list:px-2">
                                                    <button
                                                        type="button"
                                                        aria-expanded={isOpen}
                                                        aria-controls={panelId}
                                                        aria-label={`${isOpen ? 'Hide' : 'Show'} details for ${rowLabel(row)}`}
                                                        onClick={(event) => chevronClick(event, () => toggle(key))}
                                                        className="grid size-9 place-items-center rounded-full text-ink-muted transition-colors duration-(--duration-fast) ease-out hover:bg-surface-sunken hover:text-ink"
                                                    >
                                                        <Icon
                                                            name="caret-down"
                                                            size={16}
                                                            className={cx(!reduced && 'transition-transform duration-(--duration-base) ease-out', isOpen && 'rotate-180')}
                                                        />
                                                    </button>
                                                </div>
                                            )}
                                        </td>
                                    )}
                                </tr>
                                {detail && (
                                    <tr id={panelId} hidden={!isOpen && !closing.has(key)} className={expandShow || undefined} data-panel>
                                        <td colSpan={span} className="p-0">
                                            <AnimatePresence
                                                initial={false}
                                                onExitComplete={() =>
                                                    setClosing((current) => {
                                                        const next = new Set(current);
                                                        next.delete(key);
                                                        return next;
                                                    })
                                                }
                                            >
                                                {isOpen && (
                                                    <motion.div
                                                        key="panel"
                                                        initial={{ height: 0, opacity: 0 }}
                                                        animate={{ height: 'auto', opacity: 1 }}
                                                        exit={{ height: 0, opacity: 0 }}
                                                        transition={panelTransition(reduced)}
                                                        className="overflow-hidden"
                                                    >
                                                        <DetailPanel detail={detail} full={fullTextItems(columns, row)} />
                                                    </motion.div>
                                                )}
                                            </AnimatePresence>
                                        </td>
                                    </tr>
                                )}
                            </Fragment>
                        );
                    })}
                </tbody>
            </table>
        </div>
    );
}

// Static class names: a detail item that is also a column leaves the panel once that column shows.
const HIDE_FROM = { wide: '@list:hidden', wider: '@list-full:hidden', roomy: '@list-roomy:hidden', widest: '@list-widest:hidden' };

/**
 * The open row's other fields on a sunken surface: a compact grid, any notice, and the action. One
 * field a row until the panel is 28rem wide: in two columns of a phone's ~127 px, a pill pair
 * ("Murabahah" "Shariah", ~180 px) or a long status ran over the field beside it.
 */
function DetailPanel({ detail, full = [] }) {
    const { notice, action } = detail;
    // The whole title (and any other text a column may cut short) comes first, across the row.
    const shown = new Set(full.map((item) => item.label));
    const items = [...full, ...(detail.items ?? []).filter((item) => !shown.has(item.label))];

    return (
        <div className="mx-1 my-2 space-y-4 rounded-lg bg-surface-sunken p-4">
            {notice}
            {items.length > 0 && (
                <dl className="grid grid-cols-1 gap-x-6 gap-y-3 @md:grid-cols-2 @list:grid-cols-3 @list-full:grid-cols-4">
                    {items.map((item) => (
                        <div key={item.label} className={cx('min-w-0', item.full && 'col-span-full', HIDE_FROM[item.hideFrom])}>
                            <dt className="text-small text-ink-muted">{item.label}</dt>
                            <dd className={cx('text-body break-words text-ink', item.mono && 'tabular-nums text-money')}>{item.value}</dd>
                        </div>
                    ))}
                </dl>
            )}
            {action && <div className="flex flex-wrap gap-2">{action}</div>}
        </div>
    );
}

/**
 * A cell with two lines, for a phone column that combines two wide ones: the title over its
 * reference, or the amount over its status (`align="right"`). The second line is small and muted
 * (a date), in tabular figures; a component there (Reference, StatusBadge) keeps its own look.
 * The first line stays on one line and truncates; put its full text in the row's details too.
 */
export function CellStack({ children, secondary, align = 'left' }) {
    return (
        <span className={cx('flex min-w-0 flex-col gap-0.5', align === 'right' && 'items-end')}>
            <span className="block max-w-full min-w-0 truncate">{children}</span>
            {secondary !== null && secondary !== undefined && <span className="flex text-small text-ink-muted tabular-nums">{secondary}</span>}
        </span>
    );
}

/** Text with a small muted note beside it, on one line: a borrower's name and account type. */
export function CellNote({ children, note }) {
    return (
        <span className="flex min-w-0 items-baseline gap-2">
            <span className="min-w-0 truncate">{children}</span>
            {note && <span className="text-small whitespace-nowrap text-ink-muted">{note}</span>}
        </span>
    );
}
