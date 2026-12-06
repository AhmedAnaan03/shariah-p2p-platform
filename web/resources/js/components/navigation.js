/**
 * The pages each portal's nav rail (and phone bottom bar) links to. ACCOUNTS-1: the portal is the
 * account type's (`individual`, `borrower` for an SME, `admin`); the server sends it as
 * auth.user.portal. An Individual's rail has everything both sides can do: the investing pages
 * (/investor/...) and the financing pages (/borrower/...) open a short "Start investing" or
 * "Apply for financing" screen while that side is off, so every item always leads somewhere.
 * Account links (change password, sign out) are in the page header's account menu.
 *
 * REDESIGN-1: icons follow design system v2 where it has the same item (Overview, Investments,
 * Financing, Campaigns), mapped onto Phosphor. `short` is the label under the icon in the phone
 * bottom bar where the full one doesn't fit 390 px; it is always a word of the full label, which
 * stays the link's accessible name. `bar: false` keeps an item out of the bottom bar (it goes in the
 * phone account menu instead) where the bar has no room for it.
 *
 * PB-65: `section` is the caption heading an item sits under in the expanded rail ("Investing",
 * "Borrowing", "Account" on the Individual rail; "Review", "Oversight", "Platform" on the admin's).
 * Items in one section are next to each other.
 */
export const NAVIGATION = {
    individual: {
        portal: 'Individual',
        groups: [
            {
                items: [
                    { href: '/individual', label: 'Overview', icon: 'squares-four' },
                    { href: '/investor/campaigns', label: 'Marketplace', icon: 'storefront', section: 'Investing' },
                    // PB-37: every campaign the Individual has pledged to. `bar: false`: seven items
                    // don't fit the 390 px bottom bar, so on phones it is in the account menu.
                    { href: '/investor/investments', label: 'Investments', icon: 'list', bar: false, section: 'Investing' },
                    { href: '/borrower/campaigns', label: 'Financing requests', short: 'Financing', icon: 'bank', section: 'Borrowing' },
                    { href: '/individual/wallet', label: 'Wallet', icon: 'wallet', section: 'Account' },
                    // PB-63: both directions, financing and investments, in one calendar.
                    { href: '/individual/cash-flow', label: 'Cash flow', icon: 'calendar-blank', bar: false, section: 'Account' },
                    { href: '/individual/onboarding', label: 'Account setup', short: 'Setup', icon: 'user-check', section: 'Account' },
                ],
            },
        ],
    },
    borrower: {
        portal: 'SME',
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
    admin: {
        portal: 'Admin',
        groups: [
            {
                // PB-40: in the expanded rail the admin's pages sit under three caption headings;
                // the Overview stays on top, with no heading. The bottom bar takes the first five
                // items without `bar: false`: Overview and the four review queues.
                items: [
                    { href: '/admin', label: 'Overview', icon: 'squares-four' },
                    { href: '/admin/verifications', label: 'Verifications', icon: 'user-list', section: 'Review' },
                    // PB-62: verified users' changes to their KYC details.
                    { href: '/admin/kyc-updates', label: 'KYC updates', short: 'KYC', icon: 'user-check', section: 'Review' },
                    { href: '/admin/campaigns', label: 'Campaigns', icon: 'briefcase', section: 'Review' },
                    { href: '/admin/reports', label: 'Business reports', short: 'Reports', icon: 'scales', section: 'Review' },
                    // PB-40: late instalments and Mudarabah reports waiting or missing. `bar: false`:
                    // a sixth item doesn't fit the 390 px bottom bar, so on phones these are in the
                    // account menu.
                    { href: '/admin/payments', label: 'Payments', icon: 'hand-coins', bar: false, section: 'Oversight' },
                    // PB-43 and PB-41.
                    { href: '/admin/users', label: 'Users', icon: 'users', bar: false, section: 'Oversight' },
                    { href: '/admin/audit-log', label: 'Audit log', icon: 'clock-counter-clockwise', bar: false, section: 'Oversight' },
                    // PB-32.
                    { href: '/admin/shariah-rules', label: 'Shariah rules', icon: 'shield-check', bar: false, section: 'Platform' },
                ],
            },
        ],
    },
};

/**
 * PB-62: once the account is verified, "Account setup" becomes "Update KYC", which shows the
 * verified details and sends changes for review.
 */
export const UPDATE_KYC = { label: 'Update KYC', short: 'KYC', icon: 'identification-card' };

/**
 * The navigation for a portal with the current page marked `active`. The longest matching link
 * wins, so /borrower/onboarding/address highlights "Account setup", not "Overview".
 * `verified` swaps "Account setup" for "Update KYC" (PB-62).
 */
export function navigationFor(portal, url, { verified = false } = {}) {
    const config = withKyc(NAVIGATION[portal] ?? { portal: '', groups: [] }, portal, verified);
    const path = url.split('?')[0];
    const all = config.groups.flatMap((group) => group.items);
    const current = all.filter((item) => path === item.href || path.startsWith(`${item.href}/`)).sort((a, b) => b.href.length - a.href.length)[0];

    return {
        portal: config.portal,
        groups: config.groups.map((group) => ({
            ...group,
            items: group.items.map((item) => ({ ...item, active: item === current })),
        })),
    };
}

function withKyc(config, portal, verified) {
    if (!verified || portal === 'admin') {
        return config;
    }
    const setup = `/${portal}/onboarding`;
    return {
        ...config,
        groups: config.groups.map((group) => ({
            ...group,
            items: group.items.map((item) => (item.href === setup ? { ...item, ...UPDATE_KYC, href: `/${portal}/kyc` } : item)),
        })),
    };
}
