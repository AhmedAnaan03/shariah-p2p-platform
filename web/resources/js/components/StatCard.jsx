import { Link } from '@inertiajs/react';
import { motion } from 'motion/react';
import cx from '../lib/cx';
import { EMPTY, formatAmount, formatPercent } from '../lib/format';
import Icon from './Icon';
import { tileVariants, useReducedMotion } from '../lib/motion';
import Money from './Money';

/**
 * One figure with its label (design system v2, StatCard): the label in small ink-muted text, an
 * optional icon in a 32 px sunken circle, the number in Geist tabular figures, and an optional
 * line under it. `format` is 'count', 'money' or 'pct'. v2's `delta` is not used: none of our
 * figures has a "change since" value.
 *
 *   <StatCard label="Ready for review" value={3} icon="user-list" action={<Button ...>Open queue</Button>} />
 *   <StatCard label="Payments made on time" value={null}>No payments due yet</StatCard>   shows "—"
 *
 * The figure sits in a size container, the space inside the card's padding, and scales with it
 * (`text-figure-fit`: 15 to 28 px, 12 % of that space), so "MVR 99,999,999.99" fits a narrow card
 * and still reads at full money-lg size across a desktop. A label wraps rather than pushing the icon
 * out. `value` null or undefined shows an em dash, for "not applicable yet" rather than 0.
 *
 * A tile of the page entry (REDESIGN-3). A money figure rolls when it changes while the page is
 * open (Money `roll`), never on the first render.
 *
 * PB-40, for the admin overview:
 *   - `compact`: a shorter tile (less padding, no gap above the line under the figure);
 *   - `href`: the whole tile is one link (its label, figure and line are the link's name), with
 *     a hover surface and the focus ring around the tile;
 *   - `emptyLabel`: when the value is 0, the tile is muted and shows this text ("Nothing waiting")
 *     instead of the figure, and is not a link;
 *   - `nested`: a sunken tile with no shadow, for tiles inside a Card.
 *
 *   <StatCard compact label="Reports to review" value={0} emptyLabel="Nothing waiting" href="/admin/reports" />
 */
export default function StatCard({ label, value, format = 'count', icon, children, action, compact = false, href, emptyLabel, nested = false, className = '' }) {
    const empty = value === null || value === undefined;
    const reduced = useReducedMotion();
    const quiet = emptyLabel !== undefined && !empty && Number(value) === 0;
    const link = href && !quiet ? href : null;

    const body = (
        <>
            <div className={cx('flex items-center justify-between gap-2', compact ? 'min-h-6' : 'min-h-8')}>
                <h2 className="min-w-0 text-small text-ink-muted">{label}</h2>
                {icon && (
                    <span
                        className={cx(
                            'grid',
                            compact ? 'size-6' : 'size-8',
                            'shrink-0 place-items-center rounded-full',
                            nested ? 'bg-surface' : 'bg-surface-sunken',
                            'text-ink-muted',
                        )}
                    >
                        <Icon name={icon} size={compact ? 14 : 18} />
                    </span>
                )}
            </div>
            {/* The container is around the figure, not the card: a linked tile's padding is inside
                its link, so the card itself is wider than the space the figure has. */}
            <div className="@container">
                {quiet ? (
                    <p className="text-body text-ink-muted">{emptyLabel}</p>
                ) : empty ? (
                    <p className="tabular-nums text-figure-fit text-ink-muted">{EMPTY}</p>
                ) : format === 'money' ? (
                    <Money value={value} size="fit" roll />
                ) : (
                    <p className="whitespace-nowrap tabular-nums text-figure-fit text-ink">{format === 'pct' ? formatPercent(value) : formatAmount(value, { decimals: 0 })}</p>
                )}
            </div>
            {children && !quiet && <div className="text-small text-ink-muted">{children}</div>}
            {action && !quiet && <div className="mt-1">{action}</div>}
        </>
    );
    const padding = compact ? 'p-4 @bp-sm/shell:px-5 @bp-sm/shell:py-4' : 'p-5 @bp-sm/shell:px-7 @bp-sm/shell:py-6';
    const layout = cx('flex min-w-0 flex-col', compact ? 'gap-1.5' : 'gap-3');

    return (
        <motion.section
            variants={tileVariants(reduced)}
            className={cx('min-w-0 rounded-xl', nested ? 'bg-surface-sunken' : 'bg-surface shadow-card', link ? 'flex flex-col' : cx(layout, padding), className)}
        >
            {link ? (
                <Link
                    href={link}
                    className={cx(
                        layout,
                        padding,
                        'flex-1 rounded-xl transition-colors duration-(--duration-fast) ease-out',
                        nested ? 'hover:bg-surface-hover-strong' : 'hover:bg-surface-hover',
                    )}
                >
                    {body}
                </Link>
            ) : (
                body
            )}
        </motion.section>
    );
}

/**
 * A row of StatCards (design system v2, StatGrid: four across, two, then one): one card per row
 * while the grid is narrower than 36rem (every phone, PB-37/38's one-card-per-row rule), two
 * across from there, and four across once the grid itself is wide enough (48rem) for each card to
 * hold a full-size figure. It responds to its own width, not the screen's, so it works the same
 * inside a narrow card or a wide dashboard. Gutter 24 px (v2 space-6), 16 px on phones.
 *
 *   <StatGrid><StatCard ... /><StatCard ... /><StatCard ... /><StatCard ... /></StatGrid>
 */
export function StatGrid({ children }) {
    return (
        <div className="@container">
            <div className="grid grid-cols-1 gap-4 @xl:grid-cols-2 @xl:gap-6 @3xl:grid-cols-4">{children}</div>
        </div>
    );
}
