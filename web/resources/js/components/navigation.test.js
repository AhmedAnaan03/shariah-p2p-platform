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

    it('never adds it for another role', () => {
        expect(hrefs(navigationFor('investor', '/investor', { demoTools: true }))).not.toContain(DEMO_CONTROLS.href);
        expect(hrefs(navigationFor('borrower', '/borrower', { demoTools: true }))).not.toContain(DEMO_CONTROLS.href);
    });
});

/** PB-62: "Account setup" becomes "Update KYC" once the account is verified. */
describe('navigationFor and Update KYC', () => {
    it.each(['borrower', 'investor'])('TC-62-N01 shows Account setup to a %s who is not verified yet', (role) => {
        const navigation = navigationFor(role, `/${role}`);
        expect(labels(navigation)).toContain('Account setup');
        expect(hrefs(navigation)).toContain(`/${role}/onboarding`);
        expect(labels(navigation)).not.toContain('Update KYC');
    });

    it.each(['borrower', 'investor'])('TC-62-N02 shows Update KYC to a verified %s, and marks it active on its pages', (role) => {
        const navigation = navigationFor(role, `/${role}/kyc/address`, { verified: true });
        expect(labels(navigation)).not.toContain('Account setup');
        expect(navigation.groups[0].items.find((item) => item.label === 'Update KYC')).toMatchObject({ href: `/${role}/kyc`, active: true });
    });

    it('TC-62-N03 gives administrators the KYC updates queue', () => {
        expect(hrefs(navigationFor('admin', '/admin/kyc-updates/3'))).toContain('/admin/kyc-updates');
        expect(navigationFor('admin', '/admin/kyc-updates/3').groups[0].items.find((item) => item.active)).toMatchObject({ label: 'KYC updates' });
    });
});
