/**
 * The administrator's Shariah rules page (PB-32): its wording and the summary of a change shown
 * before saving. The wording lives here so lib/shariahRules.test.js can check every string for
 * the banned Shariah and Mudarabah words, though the admin portal itself stays conventional.
 */

export const RULES_COPY = {
    scope: 'Rules apply to new Murabahah and Mudarabah requests from the moment you save. Requests already sent or live keep the rules they were checked against and are not changed.',
    disclaimer: 'This is rule-based screening at sector level, not a formal Shariah certification.',
    contractsTitle: 'Allowed Shariah contracts',
    contractsDescription: 'Switch a contract off to stop new requests using it. At least one stays allowed.',
    lastContract: 'At least one Shariah contract stays allowed.',
    sectorsTitle: 'Prohibited sectors',
    sectorsDescription: 'A business in a ticked sector can still ask for conventional financing, but not a Murabahah or Mudarabah. Individuals have no sector, so they are not affected.',
    reasonLabel: 'Reason for the change',
    reasonHint: '10 to 500 characters. It is kept with this version and in the audit log, e.g. “Mudarabah paused while the profit reports are reviewed.”',
    historyTitle: 'Version history',
    historyDescription: 'Every version ever saved, newest first. Versions are never changed or deleted.',
    cardTitle: 'Shariah rules',
    saveLabel: 'Save changes',
    saveHint: 'Change a contract or sector to save',
    confirmTitle: 'Save these changes to the Shariah rules?',
    affectedTitle: 'Requests already in a newly prohibited sector',
    affectedBody: 'These requests were sent before the change and have not been changed. Open each one to review it, and approve, reject or suspend it as you judge right.',
    noneAffected: 'No Murabahah or Mudarabah requests waiting for review or live are in the sectors you just prohibited.',
};

/** What each Shariah contract is, for its switch. */
export const CONTRACT_SWITCHES = {
    murabahah: { label: 'Murabahah', description: 'Cost-plus sale of a real asset, with a fixed markup disclosed up front.' },
    mudarabah: { label: 'Mudarabah', description: 'Profit-sharing partnership: investors provide capital, the business runs it, and profit is shared at an agreed ratio.' },
};

/** The confirm dialog's sentence, naming the version the save creates. */
export function confirmConsequence(nextVersion) {
    return `This creates version ${nextVersion} of the rules. New Murabahah and Mudarabah requests are checked against it straight away. Requests already sent or live are not changed.`;
}

/** The card's subtitle: "Version 3, saved 2 Dec 2026 at 15:48 by Aminath Nashwa". */
export function versionLine(version, date, time, savedBy) {
    return `Version ${version}, saved ${date} at ${time}${savedBy ? ` by ${savedBy}` : ''}`;
}

const difference = (a, b) => a.filter((value) => !b.includes(value));

/**
 * The [label, value] rows that describe going from the current rules to the draft, for the
 * confirmation dialog. Sector keys become their labels; nothing changed gives no rows.
 */
export function changeRows(current, draft, sectors) {
    const sectorLabel = (value) => sectors.find((sector) => sector.value === value)?.label ?? value;
    const contractLabel = (value) => CONTRACT_SWITCHES[value]?.label ?? value;
    const list = (values, label) => values.map(label).join(', ');

    const prohibited = difference(draft.prohibited_sectors, current.prohibited_sectors);
    const allowedAgain = difference(current.prohibited_sectors, draft.prohibited_sectors);
    const switchedOff = difference(current.allowed_contracts, draft.allowed_contracts);
    const switchedOn = difference(draft.allowed_contracts, current.allowed_contracts);

    return [
        prohibited.length > 0 && ['Newly prohibited', list(prohibited, sectorLabel)],
        allowedAgain.length > 0 && ['Allowed again', list(allowedAgain, sectorLabel)],
        switchedOff.length > 0 && ['Switched off', list(switchedOff, contractLabel)],
        switchedOn.length > 0 && ['Switched on', list(switchedOn, contractLabel)],
    ].filter(Boolean);
}

/** Adds or removes `value` from a list, keeping the order of `order`. */
export function toggle(list, value, on, order) {
    const next = on ? [...new Set([...list, value])] : list.filter((item) => item !== value);
    return order.filter((item) => next.includes(item));
}
