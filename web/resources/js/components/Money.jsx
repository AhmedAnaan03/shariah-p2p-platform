import { EMPTY, formatAmount } from '../lib/format';
import { useRollingNumber } from '../lib/useRollingNumber';

const FIGURE = {
    figure: 'text-money',
    'figure-lg': 'text-money-lg',
    'figure-xl': 'text-money-hero',
    // PB-62 review: scales with its container (StatCard).
    fit: 'text-figure-fit',
    // The same, up to the hero size: a card's main figure.
    'fit-xl': 'text-figure-fit-xl',
};

// The currency code is smaller and muted, before the figure; at money-lg and larger it is a
// half-size prefix (v2 Money).
const CODE = {
    figure: 'text-money-sm',
    'figure-lg': 'text-small-strong',
    'figure-xl': 'text-title font-medium',
    fit: 'text-figure-fit-code',
    'fit-xl': 'text-figure-fit-xl-code',
};

/**
 * An amount of money in Geist with tabular figures: `MVR 12,500.00`
 * (README, "Numbers are the interface"). Right-align it in tables.
 *
 *   <Money value={12500} />                       MVR 12,500.00
 *   <Money value={5000} decimals={0} size="figure-lg" />
 *   <Money value={1200} sign />                   MVR +1,200.00 (received money)
 *   <Money value={21600} size="fit" />            scales with its container (StatCard)
 *   <Money value={21600} size="fit-xl" />         the same, up to the 40 px hero size
 *
 * An amount never wraps (ACCOUNTS-2): the code and the figure stay on one line at every size. The
 * "fit" sizes follow the nearest size container (`@container`), which must be exactly as wide as
 * the space the amount has; only where even the smallest size can't fit does "MVR" go above the
 * figure, which itself never breaks.
 *   <Money value={balance} roll />                rolls to a new value when it changes (REDESIGN-3)
 *
 * `roll` (2-Motion.md, pattern 5): when the value changes while the page is open, the figure rolls
 * to it on spring.number; the first render shows the value. Tabular figures keep the width from
 * jittering. Screen readers get only the final amount (a hidden copy), never the frames. Reduced
 * motion: the new value at once.
 */
export default function Money({ value, size = 'figure', code = 'MVR', decimals = 2, sign = false, roll = false, className = '' }) {
    const shown = useRollingNumber(value, roll);
    const amount = formatAmount(value, { decimals, sign });

    if (amount === EMPTY) {
        return <span className={`tabular-nums ${FIGURE[size]} text-ink-muted ${className}`}>{EMPTY}</span>;
    }

    const fit = size === 'fit' || size === 'fit-xl';

    const figure = (
        <span
            aria-hidden={roll || undefined}
            className={`${fit ? 'flex max-w-full flex-wrap gap-x-1' : 'inline-flex gap-1'} items-baseline tabular-nums whitespace-nowrap ${className}`}
        >
            <span className={`${CODE[size]} text-ink-muted`}>{code}</span>
            <span className={`${FIGURE[size]} whitespace-nowrap`}>{roll ? formatAmount(shown, { decimals, sign }) : amount}</span>
        </span>
    );

    if (!roll) {
        return figure;
    }

    return (
        <>
            <span className="sr-only">
                {code} {amount}
            </span>
            {figure}
        </>
    );
}
