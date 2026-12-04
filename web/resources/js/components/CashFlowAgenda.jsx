import CashFlowTable from './CashFlowTable';
import EmptyState from './EmptyState';

/**
 * The cash flow month on phones (PB-63): since ACCOUNTS-2 a compact table of the month's items
 * (CashFlowTable), overdue first, then by date. Each date is a button that opens the day panel,
 * where everything on that day is listed in full; the campaign name links to its page.
 *
 *   <CashFlowAgenda items={items} empty="Nothing in December 2026." caption="December 2026" onOpen={setDay} />
 */
export default function CashFlowAgenda({ items, empty, caption, onOpen }) {
    if (items.length === 0) {
        return <EmptyState kind="notifications" compact title={empty} />;
    }

    return <CashFlowTable items={items} caption={caption} onOpenDay={onOpen} />;
}
