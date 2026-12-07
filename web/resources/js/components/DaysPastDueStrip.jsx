import cx from '../lib/cx';

// Each month's look. The sentence under the strip says the same in words, and every cell has
// its month and value for screen readers, so the colours are never the only cue.
function tone(value) {
    if (value === null) return 'bg-neutral-soft';
    if (value === 'OK') return 'bg-success-soft';
    return value >= 90 ? 'bg-danger-soft text-danger-ink' : 'bg-warning-soft text-warning-ink';
}

function describe(value) {
    if (value === null) return 'no data';
    if (value === 'OK') return 'paid on time';
    return `${value} days past due`;
}

/**
 * PB-69: the credit report's 24-month payment history in one row, oldest month on the left:
 * green on time, amber late, red 90 days or more, grey where the report has no data (ND). Late
 * months show their days in the cell.
 *
 *   <DaysPastDueStrip months={[{ label: 'Dec 2024', value: 'OK' }, { label: 'Jan 2025', value: 45 }, ...]} />
 */
export default function DaysPastDueStrip({ months = [] }) {
    const late = months.filter((month) => typeof month.value === 'number');
    const known = months.filter((month) => month.value !== null).length;
    const worst = late.length > 0 ? Math.max(...late.map((month) => month.value)) : 0;
    const summary =
        known === 0
            ? 'No payment history on the report.'
            : late.length === 0
              ? `Paid on time in all ${known} months with data.`
              : `Late in ${late.length} of ${known} months with data, at worst ${worst} days past due.`;

    return (
        <figure className="space-y-2">
            <figcaption className="text-small-strong text-ink">Last 24 months</figcaption>
            <ol className="flex gap-0.5" aria-label="Days past due by month, oldest first">
                {months.map((month) => (
                    <li
                        key={month.label}
                        title={`${month.label}: ${describe(month.value)}`}
                        className={cx('flex h-7 min-w-0 flex-1 items-center justify-center rounded-xs text-small leading-none tabular-nums', tone(month.value))}
                    >
                        <span aria-hidden="true">{typeof month.value === 'number' ? month.value : ''}</span>
                        <span className="sr-only">
                            {month.label}: {describe(month.value)}
                        </span>
                    </li>
                ))}
            </ol>
            <div className="flex justify-between text-small text-ink-muted tabular-nums" aria-hidden="true">
                <span>{months[0]?.label}</span>
                <span>{months[months.length - 1]?.label}</span>
            </div>
            <p className="text-small text-ink-muted">{summary}</p>
        </figure>
    );
}
