import cx from '../lib/cx';
import { DIRECTIONS, MARKER_ICONS, STATES, longDate } from '../lib/cashFlow';
import { withReturn } from '../lib/returnUrl';
import Badge from './Badge';
import ContractBadge from './ContractBadge';
import Icon from './Icon';
import Money from './Money';
import Table from './Table';
import TextLink, { linkClasses } from './TextLink';

/**
 * Cash flow items as a compact table (ACCOUNTS-2), for the dashboard's Upcoming cash flow and the
 * phone agenda of the calendar: the date ("5 Dec"), what it's for (its type and the campaign as a
 * link on one line, the server's note under it in small muted text, and the contract's badge), its state as a pill, and the
 * amount, right-aligned with an arrow for money in or out. Overdue rows come first; the rest keep
 * the server's order (by date). It stays a real table on a phone: below 30rem the state column is
 * dropped and its pill moves under the words, and dates and amounts never wrap.
 *
 *   <CashFlowTable items={items} caption="Upcoming cash flow" returnTo={url} />
 *   <CashFlowTable items={items} caption="December 2026" onOpenDay={setOpen} />   (the date opens the day)
 *
 * Every figure and word comes from the server (App\Support\CashFlow\CashFlowCalendar).
 */
export default function CashFlowTable({ items, caption, returnTo, onOpenDay }) {
    const rows = overdueFirst(items);

    const columns = [
        {
            key: 'date',
            label: 'Date',
            nowrap: true,
            render: (item) =>
                onOpenDay ? (
                    <button type="button" onClick={() => onOpenDay(item.date)} className={cx('tabular-nums text-body-strong', linkClasses('inline'))}>
                        {item.dateShort}
                        <span className="sr-only">, open {longDate(item.date)}</span>
                    </button>
                ) : (
                    <span className="tabular-nums">{item.dateShort}</span>
                ),
        },
        { key: 'what', label: 'For', render: (item) => <What item={item} returnTo={returnTo} /> },
        { key: 'state', label: 'Status', nowrap: true, narrow: 'hide', render: (item) => <StatePill item={item} /> },
        { key: 'amount', label: 'Amount', align: 'right', nowrap: true, mono: true, render: (item) => <Amount item={item} /> },
    ];

    return <Table columns={columns} rows={rows} caption={caption} stack="never" density="compact" />;
}

/** Overdue (or awaiting a report) first, then the rest in the order given. */
export function overdueFirst(items) {
    const first = (item) => (item.state === 'overdue' ? 0 : 1);
    return [...items].sort((a, b) => first(a) - first(b));
}

function What({ item, returnTo }) {
    const href = item.url && returnTo ? withReturn(item.url, returnTo) : item.url;

    return (
        <div className="min-w-0 space-y-0.5">
            <p className="text-body text-ink">
                {item.campaign ? (
                    <>
                        {item.title}
                        <span aria-hidden="true" className="text-ink-muted">
                            {' · '}
                        </span>
                        <span className="sr-only">, </span>
                        {href ? <TextLink href={href}>{item.campaign}</TextLink> : item.campaign}
                    </>
                ) : href ? (
                    <TextLink href={href}>{item.title}</TextLink>
                ) : (
                    item.title
                )}
            </p>
            {item.note && <p className="text-small text-ink-muted">{item.note}</p>}
            {/* PB-65: the row is about one contract, so it carries that contract's badge in either
                mode. Below 30rem the state column is dropped, so its pill shows here too. */}
            {item.contract_type && (
                <div className="pt-0.5">
                    <ContractBadge type={item.contract_type} size="sm" />
                </div>
            )}
            <div className="@min-[30rem]:hidden">
                <StatePill item={item} />
            </div>
        </div>
    );
}

function StatePill({ item }) {
    const state = STATES[item.state] ?? STATES.marker;
    return (
        <Badge tone={state.tone} icon={state.icon} size="sm">
            {item.stateLabel}
        </Badge>
    );
}

function Amount({ item }) {
    if (!item.amount) return <span className="text-ink-muted">—</span>;

    const direction = item.counted ? DIRECTIONS[item.direction] : null;
    const value = direction && item.direction === 'out' ? `-${item.amount}` : item.amount;
    const icon = direction?.icon ?? MARKER_ICONS[item.kind] ?? 'calendar-blank';

    return (
        <span className="inline-flex items-center gap-1.5">
            <Icon name={icon} size={16} className="text-ink-muted" />
            {direction && <span className="sr-only">Money {item.direction}: </span>}
            <Money value={value} sign={Boolean(direction) && item.direction === 'in'} className={direction && item.direction === 'in' ? 'text-accent-ink' : ''} />
        </span>
    );
}
