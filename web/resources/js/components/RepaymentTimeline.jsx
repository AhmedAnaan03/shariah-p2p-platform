import { useState } from 'react';
import cx from '../lib/cx';
import { SCHEDULE_STATES } from '../lib/schedule';
import Button from './Button';
import Icon from './Icon';
import Money from './Money';
import Reference from './Reference';

// Static class names, so Tailwind can find them. The marker's tone matches Badge.
const MARKER = {
    success: 'bg-success-soft text-success-ink',
    warning: 'bg-warning-soft text-warning-ink',
    danger: 'bg-danger-soft text-danger-ink',
    info: 'bg-info-soft text-info-ink',
    neutral: 'bg-neutral-soft text-neutral-ink',
};

const STATE_TEXT = {
    danger: 'text-danger-ink',
    warning: 'text-warning-ink',
    info: 'text-info-ink',
    success: 'text-success-ink',
    neutral: 'text-ink-muted',
};

/**
 * A schedule as a vertical timeline (component-api.d.ts, RepaymentTimeline; PB-34): one row per
 * instalment or, for a Mudarabah, per planned capital return. Each row has a marker (icon and
 * tone), its label, its state in words (from the server, e.g. "Due 26 Dec 2026", "3 days late",
 * "Planned date passed, awaiting business report") and its amount. State is never shown by
 * colour alone: the icon and the words carry it.
 *
 *   <RepaymentTimeline items={timelineItems(schedule.rows)} />
 *
 * A row with a `ref` (the borrower's own schedule, PB-68) shows it with its copy button under the
 * state; an investor's rows have none.
 *
 * Long schedules show `limit` rows from the one before the next unpaid row, with "Show all".
 */
export default function RepaymentTimeline({ items, limit = 6, label = 'Schedule' }) {
    const [expanded, setExpanded] = useState(false);
    const next = Math.max(
        0,
        items.findIndex((item) => item.state !== 'paid'),
    );
    const start = expanded ? 0 : Math.max(0, Math.min(next - 1, items.length - limit));
    const shown = expanded ? items : items.slice(start, start + limit);

    return (
        <div className="space-y-3">
            <ol aria-label={label}>
                {shown.map((item, index) => {
                    const { tone, icon } = SCHEDULE_STATES[item.state] ?? SCHEDULE_STATES.upcoming;
                    const last = index === shown.length - 1;
                    return (
                        <li key={item.id ?? item.label} className="flex gap-4">
                            <div className="flex flex-col items-center">
                                <span className={cx('flex size-8 shrink-0 items-center justify-center rounded-full', MARKER[tone])}>
                                    <Icon name={icon} size={16} />
                                </span>
                                {!last && <span aria-hidden="true" className="w-px flex-1 bg-line" />}
                            </div>
                            <div className={cx('flex min-w-0 flex-1 flex-wrap items-start justify-between gap-x-4 gap-y-1', !last && 'pb-5')}>
                                <div className="min-w-0">
                                    <p className="text-small-strong text-ink">{item.label}</p>
                                    <p className={cx('text-small', STATE_TEXT[tone])}>{item.stateLabel}</p>
                                    {item.ref && <Reference value={item.ref} size="sm" />}
                                </div>
                                <Money value={item.amount} />
                            </div>
                        </li>
                    );
                })}
            </ol>
            {items.length > limit && (
                <Button variant="ghost" size="sm" iconRight={expanded ? 'caret-down' : 'caret-right'} onClick={() => setExpanded(!expanded)} aria-expanded={expanded}>
                    {expanded ? 'Show fewer' : `Show all ${items.length}`}
                </Button>
            )}
        </div>
    );
}
