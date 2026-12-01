import { EMPTY, formatAmount } from '../lib/format';

const FIGURE = {
    figure: 'text-money',
    'figure-lg': 'text-money-lg',
    'figure-xl': 'text-money-hero',
    // PB-62 review: scales with its container (StatCard).
    fit: 'text-figure-fit',
};

// The currency code is smaller and muted, before the figure; at money-lg and larger it is a
// half-size prefix (v2 Money).
const CODE = {
    figure: 'text-money-sm',
    'figure-lg': 'text-small-strong',
    'figure-xl': 'text-title font-medium',
    fit: 'text-figure-fit-code',
};

/**
 * An amount of money in Geist with tabular figures: `MVR 12,500.00`
 * (README, "Numbers are the interface"). Right-align it in tables.
 *
 *   <Money value={12500} />                       MVR 12,500.00
 *   <Money value={5000} decimals={0} size="figure-lg" />
 *   <Money value={1200} sign />                   MVR +1,200.00 (received money)
 *   <Money value={21600} size="fit" />            scales with its container (StatCard); if even
 *                                                 the smallest size can't fit, "MVR" goes on its
 *                                                 own line rather than the figure leaving the card
 */
export default function Money({ value, size = 'figure', code = 'MVR', decimals = 2, sign = false, className = '' }) {
    const amount = formatAmount(value, { decimals, sign });

    if (amount === EMPTY) {
        return <span className={`tabular-nums ${FIGURE[size]} text-ink-muted ${className}`}>{EMPTY}</span>;
    }

    const fit = size === 'fit';

    return (
        <span className={`${fit ? 'flex max-w-full flex-wrap gap-x-1' : 'inline-flex gap-1 whitespace-nowrap'} items-baseline tabular-nums ${className}`}>
            <span className={`${CODE[size]} text-ink-muted`}>{code}</span>
            <span className={`${FIGURE[size]} whitespace-nowrap`}>{amount}</span>
        </span>
    );
}
