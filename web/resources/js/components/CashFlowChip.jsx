import cx from '../lib/cx';
import { DIRECTIONS, MARKER_ICONS } from '../lib/cashFlow';
import { formatCompactMoney } from '../lib/format';
import Icon from './Icon';

// Never colour alone (PB-63): money that has moved sits on a solid sunken pill; money still
// expected has a dashed outline; overdue (or a Mudarabah awaiting its report) adds a warning or
// hourglass icon to its tint; a marker is plain muted text with its own icon.
const LOOK = {
    actual: 'bg-surface-sunken text-ink',
    expected: 'border border-dashed border-control-border text-ink',
    review: 'border border-dashed border-control-border text-ink',
    overdue: 'bg-danger-soft text-danger-ink',
    awaiting: 'bg-info-soft text-info-ink',
    marker: 'text-ink-muted',
};
const FLAG = { overdue: 'warning', awaiting: 'hourglass' };

/**
 * One item in a calendar day cell (PB-63): a direction arrow (or a marker's icon), the amount in
 * short form ("MVR 1.2K") and a short label. Purely visual: the day cell's accessible name already
 * reads every item out, and the day panel has the full amount and words. In a day narrower than
 * 9rem (a tablet, a laptop up to about 1280 px) only the arrow and the figure show; from 9rem the
 * words show too, ending in an ellipsis, never narrower than 1.5rem (PB-70; at 1024 px they were
 * squeezed to nothing). The day cell (CashFlowGrid) is the size container.
 *
 *   <CashFlowChip item={item} />
 */
export default function CashFlowChip({ item }) {
    const icon = item.state === 'marker' ? MARKER_ICONS[item.kind] : DIRECTIONS[item.direction]?.icon;

    return (
        <span aria-hidden="true" className={cx('flex min-w-0 items-center gap-1 rounded-sm px-1.5 py-0.5 text-small', LOOK[item.state] ?? LOOK.marker)}>
            {icon && <Icon name={icon} size={14} />}
            {item.amount && (
                <span className="shrink-0 tabular-nums">
                    <span className="@max-[9rem]:hidden">MVR </span>
                    {formatCompactMoney(item.amount).replace('MVR ', '')}
                </span>
            )}
            <span className={cx('min-w-6 truncate', item.amount && '@max-[9rem]:hidden')}>{item.short}</span>
            {FLAG[item.state] && <Icon name={FLAG[item.state]} size={14} />}
        </span>
    );
}
