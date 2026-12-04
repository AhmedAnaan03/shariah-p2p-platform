import { TEXT } from '../lib/cashFlow';
import Card from './Card';
import CashFlowItem from './CashFlowItem';
import EmptyState from './EmptyState';
import TextLink from './TextLink';

/**
 * "Upcoming cash flow" on both dashboards (PB-63): anything overdue first (or, for a Mudarabah,
 * awaiting its business report), then what is expected in the next 14 days, at most 5 in all.
 * The server (CashFlowCalendar::upcoming) picks and orders them.
 *
 *   <UpcomingCashFlow items={dashboard.cashFlow} href="/individual/cash-flow" returnTo={url} />
 *
 * `returnTo` (the dashboard's own URL) goes on each item's link, so the campaign page's back link
 * returns to the dashboard (PB-54).
 */
export default function UpcomingCashFlow({ items, href, returnTo, className = '' }) {

    return (
        <Card
            title={TEXT.widgetTitle}
            description="Anything overdue, then the next 14 days."
            className={className}
            actions={
                <TextLink variant="action" href={href}>
                    {TEXT.viewCalendar}
                </TextLink>
            }
        >
            {items.length === 0 ? (
                <EmptyState kind="notifications" compact title={TEXT.widgetEmpty} />
            ) : (
                <ul className="space-y-5">
                    {items.map((item) => (
                        <CashFlowItem key={item.id} item={item} returnTo={returnTo} showDate />
                    ))}
                </ul>
            )}
        </Card>
    );
}
