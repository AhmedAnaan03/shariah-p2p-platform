import { describe, expect, it } from 'vitest';
import { DEMO_CONTROLS, navigationFor } from './navigation';

const labels = (navigation) => navigation.groups.flatMap((group) => group.items.map((item) => item.label));

/** PB-34: the demo tool's link appears only for an administrator when the server says it exists. */
const hrefs = (navigation) => navigation.groups.flatMap((group) => group.items.map((item) => item.href));

describe('navigationFor', () => {
    it('has no demo link by default, even for an administrator', () => {
        expect(hrefs(navigationFor('admin', '/admin'))).not.toContain(DEMO_CONTROLS.href);
    });

    it('adds Demo controls for an administrator when the demo tools exist', () => {
        const navigation = navigationFor('admin', '/admin/demo', { demoTools: true });
        expect(hrefs(navigation)).toContain('/admin/demo');
        expect(navigation.groups.at(-1).items[0]).toMatchObject({ label: 'Demo controls', active: true });
    });

    it('never adds it for another portal', () => {
        expect(hrefs(navigationFor('individual', '/individual', { demoTools: true }))).not.toContain(DEMO_CONTROLS.href);
        expect(hrefs(navigationFor('borrower', '/borrower', { demoTools: true }))).not.toContain(DEMO_CONTROLS.href);
    });
});

/** PB-62: "Account setup" becomes "Update KYC" once the account is verified. */
describe('navigationFor and Update KYC', () => {
    // ACCOUNTS-1: 'borrower' is the SME portal, 'individual' an Individual's.
    it.each(['borrower', 'individual'])('TC-62-N01 shows Account setup in the %s portal before verification', (portal) => {
        const navigation = navigationFor(portal, `/${portal}`);
        expect(labels(navigation)).toContain('Account setup');
        expect(hrefs(navigation)).toContain(`/${portal}/onboarding`);
        expect(labels(navigation)).not.toContain('Update KYC');
    });

    it.each(['borrower', 'individual'])('TC-62-N02 shows Update KYC in the %s portal once verified, and marks it active on its pages', (portal) => {
        const navigation = navigationFor(portal, `/${portal}/kyc/address`, { verified: true });
        expect(labels(navigation)).not.toContain('Account setup');
        expect(navigation.groups[0].items.find((item) => item.label === 'Update KYC')).toMatchObject({ href: `/${portal}/kyc`, active: true });
    });

    it('TC-32-N01 gives only administrators the Shariah rules page, kept out of the phone bottom bar', () => {
        const item = navigationFor('admin', '/admin/shariah-rules').groups[0].items.find((link) => link.href === '/admin/shariah-rules');
        expect(item).toMatchObject({ label: 'Shariah rules', active: true, bar: false });
        expect(hrefs(navigationFor('borrower', '/borrower'))).not.toContain('/admin/shariah-rules');
        expect(hrefs(navigationFor('individual', '/individual'))).not.toContain('/admin/shariah-rules');
    });

    it('TC-62-N03 gives administrators the KYC updates queue', () => {
        expect(hrefs(navigationFor('admin', '/admin/kyc-updates/3'))).toContain('/admin/kyc-updates');
        expect(navigationFor('admin', '/admin/kyc-updates/3').groups[0].items.find((item) => item.active)).toMatchObject({ label: 'KYC updates' });
    });
});

/** PB-37: the Investments page. */
describe('navigationFor and Investments', () => {
    it('TC-3738-J15 gives Individuals an Investments link, active on the filtered list too', () => {
        const items = navigationFor('individual', '/investor/investments?contract=murabahah').groups.flatMap((group) => group.items);
        expect(items.find((item) => item.href === '/investor/investments')).toMatchObject({ label: 'Investments', active: true });
    });

    it('TC-3738-J16 never gives SMEs or admins the link', () => {
        expect(hrefs(navigationFor('borrower', '/borrower'))).not.toContain('/investor/investments');
        expect(hrefs(navigationFor('admin', '/admin'))).not.toContain('/investor/investments');
    });
});

/** ACCOUNTS-1: one Individual rail with everything both sides can do. */
describe('navigationFor an Individual', () => {
    it('TC-A1-N01 has both sides and the shared pages, whatever is switched on', () => {
        expect(labels(navigationFor('individual', '/individual'))).toEqual([
            'Overview',
            'Marketplace',
            'Investments',
            'Financing requests',
            'Wallet',
            'Cash flow',
            'Account setup',
        ]);
        expect(hrefs(navigationFor('individual', '/individual'))).toEqual([
            '/individual',
            '/investor/campaigns',
            '/investor/investments',
            '/borrower/campaigns',
            '/individual/wallet',
            '/individual/cash-flow',
            '/individual/onboarding',
        ]);
    });

    it.each([
        ['/investor/campaigns/12', 'Marketplace'],
        ['/borrower/campaigns/create', 'Financing requests'],
        ['/individual/wallet', 'Wallet'],
        ['/individual/onboarding/address', 'Account setup'],
        ['/individual', 'Overview'],
    ])('TC-A1-N02 marks the right item active on %s', (url, label) => {
        const active = navigationFor('individual', url).groups[0].items.filter((item) => item.active);
        expect(active.map((item) => item.label)).toEqual([label]);
    });

    it('TC-A1-N03 keeps the SME portal to the borrowing side only', () => {
        const links = hrefs(navigationFor('borrower', '/borrower'));
        expect(links).not.toContain('/investor/campaigns');
        expect(links.every((href) => href.startsWith('/borrower'))).toBe(true);
    });

    it('TC-A1-N04 names the portal for the rail', () => {
        expect(navigationFor('individual', '/individual').portal).toBe('Individual');
        expect(navigationFor('borrower', '/borrower').portal).toBe('SME');
    });
});
