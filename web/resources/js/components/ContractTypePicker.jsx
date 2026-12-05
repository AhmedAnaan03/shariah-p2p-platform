import { CONTRACTS } from '../lib/contracts';
import RadioCards from './RadioCards';
import ShariahBadge from './ShariahBadge';

/**
 * The borrower's choice of contract (component-api.d.ts, ContractTypePicker): conventional,
 * Murabahah or Mudarabah, as three RadioCards. The two Shariah contracts carry the
 * ShariahBadge (khatam and the word), so the choice never relies on colour.
 *
 *   <ContractTypePicker value={form.data.contract_type}
 *       onChange={(contract) => form.setData('contract_type', contract)} error={form.errors.contract_type} />
 *
 * The card text comes from lib/contracts.js, where a test checks it never says "interest" or
 * "guaranteed": the cards stay on screen when the page switches to Shariah mode.
 *
 * PB-32: `unavailable` maps a contract the Shariah rules refuse to the reason (from the server).
 * Its card is disabled and says it is not available; the page shows the reason beside the picker.
 *
 * PB-65: `shariahOnly` (Shariah mode) leaves the conventional card out, so only Murabahah and
 * Mudarabah are offered; the page says how to get conventional financing.
 */
export const UNAVAILABLE_NOTE = 'Not available under the platform’s Shariah rules.';

export default function ContractTypePicker({ name = 'contract_type', legend = 'Contract type', value, defaultValue, onChange, error, disabled, unavailable = {}, shariahOnly = false }) {
    const contracts = shariahOnly ? CONTRACTS.filter((contract) => contract.shariah) : CONTRACTS;

    return (
        <RadioCards
            name={name}
            legend={legend}
            columns={contracts.length}
            value={value}
            defaultValue={defaultValue}
            onChange={onChange}
            error={error}
            disabled={disabled}
            options={contracts.map((contract) => ({
                value: contract.value,
                label: contract.label,
                icon: contract.icon,
                description: unavailable[contract.value] ? UNAVAILABLE_NOTE : contract.description,
                disabled: Boolean(unavailable[contract.value]),
                badge: contract.shariah ? <ShariahBadge size="sm" /> : null,
            }))}
        />
    );
}
