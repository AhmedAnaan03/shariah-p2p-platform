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
 * The card is a size container and its number scales with it (`text-figure-fit`: 15 to 28 px,
 * 12 % of the card's width), so "MVR 21,600.00" fits a narrow card and still reads at full
 * money-lg size across a desktop. A label wraps rather than pushing the icon
 * out. `value` null or undefined shows an em dash, for "not applicable yet" rather than 0.
 *
 * A tile of the page entry (REDESIGN-3). A money figure rolls when it changes while the page is
 * open (Money `roll`), never on the first render.
 */
export default function StatCard({ label, value, format = 'count', icon, children, action, className = '' }) {
    const empty = value === null || value === undefined;
    const reduced = useReducedMotion();

    return (
        <motion.section
            variants={tileVariants(reduced)}
            className={cx('@container flex min-w-0 flex-col gap-3 rounded-xl bg-surface p-5 shadow-card @bp-sm/shell:px-7 @bp-sm/shell:py-6', className)}
        >
            <div className="flex min-h-8 items-center justify-between gap-2">
                <h2 className="min-w-0 text-small text-ink-muted">{label}</h2>
                {icon && (
                    <span className="grid size-8 shrink-0 place-items-center rounded-full bg-surface-sunken text-ink-muted">
                        <Icon name={icon} size={18} />
                    </span>
                )}
            </div>
            {empty ? (
                <p className="tabular-nums text-figure-fit text-ink-muted">{EMPTY}</p>
            ) : format === 'money' ? (
                <Money value={value} size="fit" roll />
            ) : (
                <p className="whitespace-nowrap tabular-nums text-figure-fit text-ink">{format === 'pct' ? formatPercent(value) : formatAmount(value, { decimals: 0 })}</p>
            )}
            {children && <div className="text-small text-ink-muted">{children}</div>}
            {action && <div className="mt-1">{action}</div>}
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
