import cx from '../lib/cx';
import { CONTRACTS } from '../lib/contracts';
import Badge from './Badge';
import ShariahBadge from './ShariahBadge';

// The visible label at each style. A compact badge keeps its icon and shows a short label
// ("Murab."); the full name is still read out (sr-only) and shown on hover (title).
const LABEL = {
    full: { full: '', short: 'hidden' },
    compact: { full: 'hidden', short: '' },
    // In a thin-row list (ExpandableTable): compact until the list is 1120 px wide.
    auto: { full: 'hidden @list-roomy:inline', short: '@list-roomy:hidden' },
};

/**
 * A campaign's contract type (component-api.d.ts, ContractBadge): its icon and name in a
 * neutral badge, followed by the ShariahBadge for Murabahah and Mudarabah, so a campaign's
 * Shariah status is always the badge with the word "Shariah" (README, "Modes"). It already
 * includes that badge: never add another beside it.
 *
 * The two badges stay on one line. Where room is tight (a list row), `compact` shows the
 * contract's icon and a short label instead of wrapping; `compact="auto"` does so only while the
 * thin-row list it sits in is narrower than 1120 px.
 *
 *   <ContractBadge type="murabahah" size="sm" />
 *   <ContractBadge type={row.contract_type} size="sm" compact="auto" />
 */
export default function ContractBadge({ type, size = 'md', compact = false }) {
    const contract = CONTRACTS.find((c) => c.value === type);

    if (!contract) {
        return null;
    }

    const label = LABEL[compact === true ? 'compact' : compact === 'auto' ? 'auto' : 'full'];

    return (
        <span className="inline-flex flex-nowrap items-center gap-1.5 whitespace-nowrap" data-contract-badges title={compact ? contract.label : undefined}>
            <Badge tone="neutral" icon={contract.icon} size={size}>
                {compact ? (
                    <>
                        <span className="sr-only">{contract.label}</span>
                        <span aria-hidden="true" className={label.full}>
                            {contract.label}
                        </span>
                        <span aria-hidden="true" className={label.short}>
                            {contract.short}
                        </span>
                    </>
                ) : (
                    contract.label
                )}
            </Badge>
            {contract.shariah && <ShariahBadge size={size} />}
        </span>
    );
}
