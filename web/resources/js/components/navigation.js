/**
 * The pages each role's nav rail (and phone bottom bar) links to. Every link stays inside that role's portal, so the
 * role gate on the routes and the links here always agree. Account links (change password,
 * sign out) are in the page header's account menu. Profile, documents and (for investors) the risk
 * acknowledgement are steps of one "Account setup" wizard since PB-53.
 *
 * REDESIGN-1: icons follow design system v2 where it has the same item (Overview, Investments,
 * Financing, Campaigns), mapped onto Phosphor. `short` is the label under the icon in the phone
 * bottom bar where the full one doesn't fit 390 px; it is always a word of the full label, which
 * stays the link's accessible name. `bar: false` keeps an item out of the bottom bar (it goes in the
 * phone account menu instead) where the bar has no room for it.
 */
export const NAVIGATION = {
    borrower: {
        portal: 'Borrower',
        groups: [
            {
                items: [
                    { href: '/borrower', label: 'Overview', icon: 'squares-four' },
                    { href: '/borrower/campaigns', label: 'Financing requests', short: 'Financing', icon: 'bank' },
                    { href: '/borrower/wallet', label: 'Wallet', icon: 'wallet' },
                    // PB-63: money in and out by day.
                    { href: '/borrower/cash-flow', label: 'Cash flow', icon: 'calendar-blank' },
                    { href: '/borrower/onboarding', label: 'Account setup', short: 'Setup', icon: 'user-check' },
                ],
            },
        ],
    },
    investor: {
        portal: 'Investor',
        groups: [
            {
                items: [
                    { href: '/investor', label: 'Overview', icon: 'squares-four' },
                    { href: '/investor/campaigns', label: 'Marketplace', icon: 'storefront' },
                    // PB-37: every campaign the investor has pledged to.
                    { href: '/investor/investments', label: 'Investments', icon: 'list' },
                    { href: '/investor/wallet', label: 'Wallet', icon: 'wallet' },
                    // PB-63. `bar: false`: a sixth item doesn't fit the 390 px bottom bar (measured: "Marketplace"
                    // and "Investments" overflow 57 px slots), so on phones it is in the account menu instead.
                    { href: '/investor/cash-flow', label: 'Cash flow', icon: 'calendar-blank', bar: false },
                    { href: '/investor/onboarding', label: 'Account setup', short: 'Setup', icon: 'user-check' },
                ],
            },
        ],
    },
    admin: {
        portal: 'Admin',
        groups: [
            {
                items: [
                    { href: '/admin', label: 'Overview', icon: 'squares-four' },
                    { href: '/admin/verifications', label: 'Verifications', icon: 'user-list' },
                    // PB-62: verified users' changes to their KYC details.
                    { href: '/admin/kyc-updates', label: 'KYC updates', short: 'KYC', icon: 'user-check' },
                    { href: '/admin/campaigns', label: 'Campaigns', icon: 'briefcase' },
                    { href: '/admin/reports', label: 'Business reports', short: 'Reports', icon: 'scales' },
                    // PB-32. `bar: false`: like the investor's Cash flow, a sixth item doesn't fit
                    // the 390 px bottom bar, so on phones it is in the account menu.
                    { href: '/admin/shariah-rules', label: 'Shariah rules', icon: 'shield-check', bar: false },
                ],
            },
        ],
    },
};

/**
 * DEMO TOOL (PB-34): the admin's "Demo controls" link, added only when the server says the demo
 * tools exist (the `demoTools` prop, true on a developer's machine only).
 */
export const DEMO_CONTROLS = { href: '/admin/demo', label: 'Demo controls', icon: 'clock' };

/**
 * PB-62: once the account is verified, "Account setup" becomes "Update KYC", which shows the
 * verified details and sends changes for review.
 */
export const UPDATE_KYC = { label: 'Update KYC', short: 'KYC', icon: 'identification-card' };

/**
 * The navigation for a role with the current page marked `active`. The longest matching link
 * wins, so /borrower/onboarding/address highlights "Account setup", not "Overview".
 * `verified` swaps "Account setup" for "Update KYC" (PB-62).
 */
export function navigationFor(role, url, { demoTools = false, verified = false } = {}) {
    const base = withKyc(NAVIGATION[role] ?? { portal: '', groups: [] }, role, verified);
    const config = demoTools && role === 'admin' ? { ...base, groups: [...base.groups, { label: 'Demo', items: [DEMO_CONTROLS] }] } : base;
    const path = url.split('?')[0];
    const all = config.groups.flatMap((group) => group.items);
    const current = all
        .filter((item) => path === item.href || path.startsWith(`${item.href}/`))
        .sort((a, b) => b.href.length - a.href.length)[0];

    return {
        portal: config.portal,
        groups: config.groups.map((group) => ({
            ...group,
            items: group.items.map((item) => ({ ...item, active: item === current })),
        })),
    };
}

function withKyc(config, role, verified) {
    if (!verified || (role !== 'borrower' && role !== 'investor')) {
        return config;
    }
    const setup = `/${role}/onboarding`;
    return {
        ...config,
        groups: config.groups.map((group) => ({
            ...group,
            items: group.items.map((item) => (item.href === setup ? { ...item, ...UPDATE_KYC, href: `/${role}/kyc` } : item)),
        })),
    };
}
