import { TEXT } from '../lib/cashFlow';
import Card from './Card';
import CashFlowTable from './CashFlowTable';
import EmptyState from './EmptyState';
import TextLink from './TextLink';

/**
 * "Upcoming cash flow" on both dashboards (PB-63): anything overdue first (or, for a Mudarabah,
 * awaiting its business report), then what is expected in the next 14 days, at most 5 in all.
 * The server (CashFlowCalendar::upcoming) picks and orders them; since ACCOUNTS-2 they show as a
 * compact table (CashFlowTable): date, what it's for, status and amount.
 *
 *   <UpcomingCashFlow items={dashboard.cashFlow} href="/individual/cash-flow" returnTo={url} />
 *
 * `returnTo` (the dashboard's own URL) goes on each item's link, so the campaign page's back link
 * returns to the dashboard (PB-54).
 */
export default function UpcomingCashFlow({ items, href, returnTo, fill = false, className = '' }) {
    const empty = items.length === 0;
    const link = (
        <TextLink variant="action" href={href}>
            {TEXT.viewCalendar}
        </TextLink>
    );

    return (
        <Card title={TEXT.widgetTitle} description="Anything overdue, then the next 14 days." fill={fill} className={className} actions={empty ? null : link}>
            {/* PB-65: nothing overdue and nothing in the next 14 days: the spec's empty state, with
                the calendar link in it (like the other dashboard empty states) instead of the header. */}
            {empty ? (
                <EmptyState kind="calendar" compact title={TEXT.widgetEmpty}>
                    {link}
                </EmptyState>
            ) : (
                <CashFlowTable items={items} caption={TEXT.widgetTitle} returnTo={returnTo} />
            )}
        </Card>
    );
}
