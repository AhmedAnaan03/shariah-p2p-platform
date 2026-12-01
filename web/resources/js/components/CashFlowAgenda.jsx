import cx from '../lib/cx';
import { byDay, dayLabel, longDate } from '../lib/cashFlow';
import CashFlowChip from './CashFlowChip';
import EmptyState from './EmptyState';

/**
 * The cash flow month on phones (PB-63): only the days that have something, as a list grouped by
 * day. Each day is one button (its accessible name is the day label, starting with the date it shows)
 * that opens the day panel, where each item links to its page.
 *
 *   <CashFlowAgenda items={items} today="2026-12-01" empty="Nothing in December 2026." onOpen={setDay} />
 */
export default function CashFlowAgenda({ items, today, empty, onOpen }) {
    const days = [...byDay(items)];

    if (days.length === 0) {
        return <EmptyState kind="notifications" compact title={empty} />;
    }

    return (
        <ol className="space-y-3">
            {days.map(([date, list]) => (
                <li key={date}>
                    <button
                        type="button"
                        aria-current={date === today ? 'date' : undefined}
                        onClick={() => onOpen(date)}
                        className={cx(
                            'flex w-full flex-col gap-2 rounded-lg p-3 text-left transition-colors duration-(--duration-fast) ease-out hover:bg-surface-hover',
                            date === today ? 'bg-surface-sunken' : 'bg-surface',
                        )}
                    >
                        <span className="sr-only">{dayLabel(date, list, today, { long: true })}</span>
                        <span aria-hidden="true" className="flex items-baseline justify-between gap-2 text-body-strong text-ink">
                            {longDate(date)}
                            {date === today && <span className="text-small text-ink-muted">Today</span>}
                        </span>
                        <span aria-hidden="true" className="flex flex-wrap gap-1.5">
                            {list.map((item) => (
                                <CashFlowChip key={item.id} item={item} />
                            ))}
                        </span>
                    </button>
                </li>
            ))}
        </ol>
    );
}
