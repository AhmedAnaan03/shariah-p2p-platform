import { useEffect, useId, useRef, useState } from 'react';
import cx from '../lib/cx';
import { TEXT, WEEKDAYS, byDay, dayLabel, dayNumber, monthDays, monthWeeks, moveDate } from '../lib/cashFlow';
import CashFlowChip from './CashFlowChip';

/** How many chips a day cell shows before "+n more". */
export const CHIPS_PER_DAY = 2;

/** Where the keyboard focus starts in a month: today if it is in it, else the first day with something, else the 1st. */
export function startDay(month, items, today) {
    const days = monthDays(month);
    if (days.includes(today)) return today;
    return items?.find((item) => days.includes(item.date))?.date ?? days[0];
}

/**
 * The cash flow month on desktop (PB-63): a real <table> (caption, a column header per weekday)
 * with one button per day. Each button's accessible name says the day, how many items and the
 * money in and out ("5 December: 2 items, MVR 1,240.50 out"), and Enter or a click opens the day.
 * The name comes from a visually hidden copy of that text, not aria-label, so it never replaces
 * the visible day number (axe, label-content-name-mismatch).
 *
 * Roving tabindex: only one day is in the Tab order. The arrow keys move a day or a week, Home
 * and End to the start or end of the week, never out of the month (Previous and Next do that).
 *
 *   <CashFlowGrid month="2026-12" label="December 2026" items={items} today="2026-12-01" onOpen={setDay} />
 */
export default function CashFlowGrid({ month, label, items, today, onOpen }) {
    const days = byDay(items);
    const hint = useId();
    const buttons = useRef(new Map());
    const [focus, setFocus] = useState(() => startDay(month, items, today));

    // A new month starts again from its own first day (or today).
    useEffect(() => setFocus(startDay(month, items, today)), [month]); // eslint-disable-line react-hooks/exhaustive-deps

    function onKeyDown(event, date) {
        const next = moveDate(date, event.key, month);
        if (!next) return;
        event.preventDefault();
        setFocus(next);
        buttons.current.get(next)?.focus();
    }

    return (
        <>
            <p id={hint} className="sr-only">
                {TEXT.keys}
            </p>
            <table className="w-full table-fixed border-separate border-spacing-1.5" aria-describedby={hint}>
                <caption className="sr-only">{label}</caption>
                <thead>
                    <tr>
                        {WEEKDAYS.map(([short, full]) => (
                            <th key={short} scope="col" abbr={full} className="pb-1 text-small font-normal text-ink-muted">
                                {short}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {monthWeeks(month).map((week, w) => (
                        <tr key={w}>
                            {week.map((date, d) => {
                                if (date === null) return <td key={`pad-${w}-${d}`} />;
                                const list = days.get(date) ?? [];
                                const isToday = date === today;
                                const more = list.length - CHIPS_PER_DAY;

                                return (
                                    <td key={date} className="align-top">
                                        <button
                                            type="button"
                                            ref={(node) => (node ? buttons.current.set(date, node) : buttons.current.delete(date))}
                                            tabIndex={date === focus ? 0 : -1}
                                            aria-current={isToday ? 'date' : undefined}
                                            onClick={() => onOpen(date)}
                                            onFocus={() => setFocus(date)}
                                            onKeyDown={(event) => onKeyDown(event, date)}
                                            className={cx(
                                                // ACCOUNTS-2: every day is its own filled cell (surface-hover, with
                                                // the table's spacing between cells), a darker fill on hover, and
                                                // today keeps its ring. No row striping on the calendar.
                                                // A size container: its chips follow the day's own width.
                                                '@container flex h-30 w-full flex-col gap-1 overflow-hidden rounded-lg bg-surface-hover p-1.5 text-left transition-colors duration-(--duration-fast) ease-out hover:bg-surface-hover-strong',
                                                isToday && 'ring-2 ring-accent-strong ring-inset',
                                            )}
                                        >
                                            {/* The button's name comes from this text, which starts with the
                                                visible day number (WCAG 2.5.3); the rest is drawn for sight only. */}
                                            <span className="sr-only">{dayLabel(date, list, today)}</span>
                                            <span aria-hidden="true" className="flex items-center gap-1.5">
                                                <span
                                                    className={cx(
                                                        'grid size-7 place-items-center rounded-full tabular-nums text-small-strong',
                                                        isToday ? 'bg-ink text-surface' : 'text-ink',
                                                    )}
                                                >
                                                    {dayNumber(date)}
                                                </span>
                                                {isToday && <span className="text-small text-ink-muted">Today</span>}
                                            </span>
                                            {list.slice(0, CHIPS_PER_DAY).map((item) => (
                                                <CashFlowChip key={item.id} item={item} />
                                            ))}
                                            {more > 0 && (
                                                <span aria-hidden="true" className="px-1.5 text-small text-ink-muted">
                                                    +{more} more
                                                </span>
                                            )}
                                        </button>
                                    </td>
                                );
                            })}
                        </tr>
                    ))}
                </tbody>
            </table>
        </>
    );
}
