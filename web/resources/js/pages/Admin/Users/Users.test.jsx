import { renderToStaticMarkup } from 'react-dom/server';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original()),
    usePage: () => ({ url: '/admin/users', props: {} }),
    useForm: (initial) => ({ data: initial, errors: {}, processing: false, setData: () => {}, post: () => {}, reset: () => {} }),
    router: { visit: () => {}, get: () => {}, reload: () => {}, on: () => () => {} },
    Link: ({ children, href, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

const { default: UsersIndex } = await import('./Index');
const { default: UserShow } = await import('./Show');
const { TooltipProvider } = await import('@radix-ui/react-tooltip');

const wrap = (node) => renderToStaticMarkup(<TooltipProvider>{node}</TooltipProvider>);
const page = (data) => ({ data, total: data.length, per_page: 25, current_page: 1, last_page: 1, from: 1, to: data.length, links: [] });
const ROW = {
    id: 7,
    ref: 'USR-7K2Q9D',
    name: 'Aishath Nuha',
    email: 'nuha@example.mv',
    account_type: 'individual',
    status: 'suspended',
    status_label: 'Suspended',
    business_name: null,
    sides: ['Investing'],
    registered_at: '2026-11-01T10:00:00Z',
    kyc_reviewed_at: '2026-11-02T10:00:00Z',
    suspended_at: '2026-12-05T10:00:00Z',
    url: '/admin/users/7',
};
const ACCOUNT = {
    id: 7,
    ref: 'USR-7K2Q9D',
    name: 'Aishath Nuha',
    email: 'nuha@example.mv',
    account_type: 'individual',
    account_label: 'Individual',
    status: 'verified',
    status_label: 'Verified',
    status_reason: null,
    business_name: null,
    sides: ['Investing'],
    registered_at: '2026-11-01T10:00:00Z',
    kyc_reviewed_at: '2026-11-02T10:00:00Z',
    suspended_at: null,
    closed_at: null,
    restores_to: null,
    requests: 0,
    pledges: 2,
    balance: '0.00',
    verification_url: '/admin/verifications/7',
};
const LEGAL = [
    {
        document: 'terms',
        title: 'Terms of Use',
        current: '1.0',
        acceptedCurrent: true,
        acceptances: [{ version: '1.0', accepted_at: '2026-11-01T10:00:00Z', source: 'At registration', ip_address: '10.0.0.5' }],
    },
    { document: 'risk_disclosure', title: 'Risk Disclosure', current: '1.0', acceptedCurrent: false, acceptances: [] },
];
const ACTIVITY = [{ id: 3, ref: 'AUD-3HX8WA', action: 'Wallet topped up', actor: 'Aishath Nuha', at: '2026-12-01T10:00:00Z', url: '/admin/audit-log/3' }];
const ACTIONS = { managed: true, suspend: '/admin/users/7/suspend', reinstate: null, close: '/admin/users/7/close', closureBlockers: [] };
const BACK = { url: '/admin/users', label: 'Back to users', crumb: 'Users', fromLink: false };
const show = (props = {}) =>
    wrap(
        <UserShow
            account={ACCOUNT}
            sessions={{ count: 2, lastActive: '2026-12-05T09:00:00Z' }}
            legal={LEGAL}
            activity={ACTIVITY}
            activityUrl="/admin/audit-log?search=USR-7K2Q9D"
            actions={ACTIONS}
            back={BACK}
            {...props}
        />,
    );

beforeEach(() => {
    vi.stubGlobal('window', {
        location: { pathname: '/admin/users', search: '' },
        getSelection: () => null,
        addEventListener: () => {},
        removeEventListener: () => {},
        matchMedia: () => ({ matches: false, addEventListener: () => {}, removeEventListener: () => {} }),
    });
});

describe('Admin users (PB-43)', () => {
    it('TC-43-J01 lists accounts as thin rows: reference, name as the row link, type and status, opening to the rest', () => {
        const html = wrap(<UsersIndex users={page([ROW])} filters={{}} filterOptions={{ type: [], status: [] }} table={{ sort: 'registered', dir: 'desc', per_page: 25 }} />);
        expect(html).toContain('data-expandable-table');
        expect(html).toMatch(/<tr class="group cursor-pointer" data-row="true">/);
        expect(html).toContain('USR-7K2Q9D');
        expect(html).toContain('href="/admin/users/7?return_to=%2Fadmin%2Fusers"');
        expect(html).toContain('Suspended');
        expect(html).toContain('aria-label="Show details for Aishath Nuha"');
        expect(html).toContain('Search by reference, name, email or business');
    });

    it('TC-43-J02 an active account offers suspension with a reason and closure, not reinstating', () => {
        const html = show();
        expect(html).toContain('Reason for suspending');
        expect(html).toContain('Suspend account');
        expect(html).toContain('How did the user ask to close it?');
        expect(html).not.toContain('Reinstate account');
        expect(html).toContain('On 2 devices');
    });

    it('TC-43-J03 a suspended account shows why and offers reinstating it', () => {
        const html = show({
            account: {
                ...ACCOUNT,
                status: 'suspended',
                status_label: 'Suspended',
                status_reason: 'Documents found to be forged.',
                suspended_at: '2026-12-05T10:00:00Z',
                restores_to: 'Verified',
            },
            actions: { ...ACTIONS, suspend: null, reinstate: '/admin/users/7/reinstate' },
        });
        expect(html).toContain('Reason the user sees when signing in: Documents found to be forged.');
        expect(html).toContain('Reinstating it restores its status: verified.');
        expect(html).toContain('Reinstate account');
        expect(html).not.toContain('Reason for suspending');
    });

    it('TC-43-J04 closure says what blocks it instead of offering the form', () => {
        const html = show({ actions: { ...ACTIONS, closureBlockers: ['Your wallet holds MVR 500.00. Withdraw it first.'] } });
        expect(html).toContain('The account can’t be closed yet');
        expect(html).toContain('Your wallet holds MVR 500.00. Withdraw it first.');
        expect(html).not.toContain('How did the user ask to close it?');
    });

    it('TC-43-J05 an administrator account has no actions', () => {
        const html = show({ actions: { managed: false, suspend: null, reinstate: null, close: null, closureBlockers: [] } });
        expect(html).not.toContain('Account actions');
        expect(html).not.toContain('Suspend account');
    });

    it('TC-43-J06 shows each legal document’s version in force, whether it was accepted, and the recent audit entries', () => {
        const html = show();
        expect(html).toContain('1.0, accepted');
        expect(html).toContain('1.0, not accepted');
        expect(html).toContain('AUD-3HX8WA');
        expect(html).toContain('href="/admin/audit-log/3"');
        expect(html).toContain('See all in the audit log');
    });
});
