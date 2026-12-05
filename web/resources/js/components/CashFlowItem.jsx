import { DIRECTIONS, MARKER_ICONS, STATES } from '../lib/cashFlow';
import { withReturn } from '../lib/returnUrl';
import Badge from './Badge';
import ContractBadge from './ContractBadge';
import Icon from './Icon';
import Money from './Money';
import TextLink from './TextLink';

/**
 * One cash flow item in full (PB-63), for the day panel (since ACCOUNTS-2 the phone agenda and
 * the dashboard widget are a table, CashFlowTable): the direction as an arrow and words ("Money in"), what it is, the campaign or request
 * as a link to its page with its contract badge (PB-65), the amount, its state as a badge
 * ("Expected", "Paid", "Overdue") and the server's note ("If paid as scheduled.").
 *
 *   <CashFlowItem item={item} returnTo={url} showDate />
 *
 * Money out shows with a minus sign, money in with a plus; a marker's amount (a funding target)
 * has no sign, since it isn't counted. `returnTo` is added to the link so the campaign page's back
 * link returns here (PB-54).
 */
export default function CashFlowItem({ item, returnTo, showDate = false, as: Tag = 'li' }) {
    const direction = DIRECTIONS[item.direction];
    const state = STATES[item.state] ?? STATES.marker;
    const icon = direction?.icon ?? MARKER_ICONS[item.kind] ?? 'calendar-blank';
    const href = item.url && returnTo ? withReturn(item.url, returnTo) : item.url;
    const amount = item.amount && direction && item.counted ? (item.direction === 'out' ? `-${item.amount}` : item.amount) : item.amount;

    return (
        <Tag className="@container">
            {/* Narrow (a phone, the day panel): the amount and state go on their own row under the
                text, full width, so a long state label never squeezes the words. From 32rem they
                sit on the right, where amounts line up. */}
            <div className="grid grid-cols-[auto_minmax(0,1fr)] items-start gap-x-3 gap-y-2 @lg:grid-cols-[auto_minmax(0,1fr)_auto]">
                <span className="grid size-9 shrink-0 place-items-center rounded-full bg-surface-sunken text-ink-muted">
                    <Icon name={icon} size={18} />
                </span>
                <div className="min-w-0">
                    <p className="text-small text-ink-muted">
                        {showDate && <span className="tabular-nums">{item.dateLabel} · </span>}
                        {direction ? `Money ${item.direction}` : item.short}
                    </p>
                    <p className="text-body-strong text-ink">
                        {item.campaign || !href ? item.title : <TextLink href={href}>{item.title}</TextLink>}
                    </p>
                    {item.campaign && (
                        <p className="text-small">
                            {href ? <TextLink href={href}>{item.campaign}</TextLink> : <span className="text-ink-muted">{item.campaign}</span>}
                        </p>
                    )}
                    {/* PB-65: the row is about one contract, so it carries that contract's badge in either mode. */}
                    {item.contract_type && (
                        <div className="mt-1">
                            <ContractBadge type={item.contract_type} size="sm" />
                        </div>
                    )}
                    {item.note && <p className="mt-1 max-w-prose text-small text-ink-muted">{item.note}</p>}
                </div>
                <div className="col-span-2 flex flex-wrap items-center gap-2 @lg:col-span-1 @lg:flex-col @lg:items-end @lg:gap-1.5">
                    {item.amount && <Money value={amount} sign={item.counted && item.direction === 'in'} />}
                    <Badge tone={state.tone} icon={state.icon} size="sm">
                        {item.stateLabel}
                    </Badge>
                </div>
            </div>
        </Tag>
    );
}
