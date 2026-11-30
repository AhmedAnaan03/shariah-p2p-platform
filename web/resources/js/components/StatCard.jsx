import cx from '../lib/cx';
import { EMPTY, formatAmount, formatPercent } from '../lib/format';
import Icon from './Icon';
import Money from './Money';

/**
 * One figure with its label (component-api.d.ts, StatCard): an overline label, the number in
 * Plex Mono, and an optional line under it. `format` is 'count', 'money' or 'pct'.
 *
 *   <StatCard label="Ready for review" value={3} icon="user-list" action={<Button ...>Open queue</Button>} />
 *   <StatCard label="Payments made on time" value={null}>No payments due yet</StatCard>   shows "—"
 *
 * The card is a size container and its number scales with it (`text-figure-fit`: 15 to 40 px,
 * 11 % of the card's width), so "MVR 21,600.00" fits a narrow card in a 2 × 2 grid on a phone
 * and still reads at full size across a desktop. A label wraps rather than pushing the icon
 * out. `value` null or undefined shows an em dash, for "not applicable yet" rather than 0.
 */
export default function StatCard({ label, value, format = 'count', icon, children, action, className = '' }) {
    const empty = value === null || value === undefined;

    return (
        <section className={cx('@container flex min-w-0 flex-col gap-3 rounded-lg border border-border bg-surface p-5 shadow-xs @bp-sm/shell:p-6', className)}>
            <div className="flex items-start justify-between gap-3">
                <h2 className="min-w-0 text-overline text-text-muted">{label}</h2>
                {icon && <Icon name={icon} className="shrink-0 text-icon" />}
            </div>
            {empty ? (
                <p className="font-mono text-figure-fit text-text-muted">{EMPTY}</p>
            ) : format === 'money' ? (
                <Money value={value} size="fit" />
            ) : (
                <p className="whitespace-nowrap font-mono text-figure-fit text-text">{format === 'pct' ? formatPercent(value) : formatAmount(value, { decimals: 0 })}</p>
            )}
            {children && <div className="text-body text-text-muted">{children}</div>}
            {action && <div className="mt-1">{action}</div>}
        </section>
    );
}

/**
 * A row of StatCards (PB-62 review): one card per row while the grid is narrower than 28rem (a
 * phone below about 480 px, PB-37/38), two across from there, and four across once the grid
 * itself is wide enough (48rem) for each card to hold a full-size figure. It responds to its own
 * width, not the screen's, so it works the same inside a narrow card or a wide dashboard.
 *
 *   <StatGrid><StatCard ... /><StatCard ... /><StatCard ... /><StatCard ... /></StatGrid>
 */
export function StatGrid({ children }) {
    return (
        <div className="@container">
            <div className="grid grid-cols-1 gap-4 @md:grid-cols-2 @3xl:grid-cols-4">{children}</div>
        </div>
    );
}
