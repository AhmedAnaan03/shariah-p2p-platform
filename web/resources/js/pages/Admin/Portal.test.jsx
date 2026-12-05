import { renderToStaticMarkup } from 'react-dom/server';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original()),
    usePage: () => ({ url: '/admin', props: {} }),
    router: { visit: () => {}, get: () => {}, reload: () => {}, on: () => () => {} },
    Deferred: ({ children, fallback }) => (globalThis.__ledgerLoaded ? children : fallback),
    Link: ({ children, href, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

const { default: AdminPortal, LedgerHealth } = await import('./Portal');

const OVERVIEW = {
    queues: [
        { key: 'verifications', label: 'Ready for verification', count: 2, href: '/admin/verifications', icon: 'user-list' },
        { key: 'campaigns', label: 'Requests to review', count: 1, href: '/admin/campaigns', icon: 'clipboard-text' },
        { key: 'kyc', label: 'KYC updates to review', count: 0, href: '/admin/kyc-updates', icon: 'identification-card' },
        { key: 'reports', label: 'Reports to review', count: 1, href: '/admin/reports?status=submitted', icon: 'file-text' },
    ],
    totals: {
        customers: 12,
        verified: 9,
        byType: [
            { label: 'Individual', count: 8 },
            { label: 'SME', count: 4 },
        ],
        campaigns: 6,
        live: 1,
        funded: '30000.00',
        fundedCampaigns: 2,
        raising: '1500.00',
        returned: '3666.66',
        lateCount: 1,
        lateAmount: '3666.66',
        lossesBorne: '0.00',
        paidInstalments: 1,
    },
    campaignsByStatus: [
        { status: 'submitted', label: 'To review', count: 1, href: '/admin/campaigns?tab=review' },
        { status: 'repaying', label: 'Repaying', count: 2, href: '/admin/campaigns?tab=repaying' },
    ],
    fundedByContract: [
        { contract: 'conventional', label: 'Conventional', amount: '0.00' },
        { contract: 'murabahah', label: 'Murabahah', amount: '10000.00' },
        { contract: 'mudarabah', label: 'Mudarabah', amount: '20000.00' },
    ],
    payments: [
        { kind: 'late', label: 'Late instalment', count: 1, href: '/admin/payments?kind=late' },
        { kind: 'awaiting_review', label: 'Report waiting for review', count: 0, href: '/admin/payments?kind=awaiting_review' },
        { kind: 'report_missing', label: 'Report not yet submitted', count: 1, href: '/admin/payments?kind=report_missing' },
    ],
};
const OK = { ok: true, count: 0, problems: [], transfers: 42, checkedAt: '2027-01-05T04:00:00Z' };
const render = (ledger) => renderToStaticMarkup(<AdminPortal overview={OVERVIEW} ledger={ledger} exportUrl="/admin/overview/export" />);

beforeEach(() => {
    globalThis.__ledgerLoaded = false;
    vi.stubGlobal('window', {
        location: { pathname: '/admin', search: '' },
        addEventListener: () => {},
        removeEventListener: () => {},
        matchMedia: () => ({ matches: false, addEventListener: () => {}, removeEventListener: () => {} }),
    });
});

describe('Admin overview (PB-40)', () => {
    it('TC-40-J07 shows the work waiting, the platform totals and a CSV export', () => {
        const html = render(undefined);
        for (const label of [
            'Ready for verification',
            'Requests to review',
            'KYC updates to review',
            'Reports to review',
            'Customer accounts',
            'Amount funded',
            'Returned to investors',
        ]) {
            expect(html).toContain(label);
        }
        expect(html).toContain('href="/admin/overview/export"');
        expect(html).toContain('Export summary (CSV)');
        expect(html).toContain('9 verified · 8 Individual, 4 SME');
    });

    it('TC-40-J08 the two charts have a title, a takeaway and links to each status', () => {
        const html = render(undefined);
        expect(html).toContain('Campaigns by status');
        expect(html).toContain('6 campaigns, most of them repaying (2).');
        expect(html).toContain('href="/admin/campaigns?tab=repaying"');
        expect(html).toContain('Amount funded by contract');
        expect(html).toContain('MVR 30,000.00 paid out, 66.7% of it as Mudarabah.');
    });

    it('TC-40-J09 payments needing attention link to the filtered list, and never call a Mudarabah late', () => {
        const html = render(undefined);
        expect(html).toContain('href="/admin/payments?kind=late"');
        expect(html).toContain('href="/admin/payments?kind=report_missing"');
        expect(html).toContain('A Mudarabah’s planned capital return is never late');
    });

    it('TC-40-J10 the ledger card waits for its deferred check, then says it reconciles or lists the problems', () => {
        expect(render(undefined)).toContain('Checking the ledger');
        globalThis.__ledgerLoaded = true;
        expect(render(OK)).toContain('Every check passes over 42 transfers');

        const broken = renderToStaticMarkup(<LedgerHealth ledger={{ ...OK, ok: false, count: 7, problems: ['Entry 3: balance_after 1.00 but the entries add up to 0.00.'] }} />);
        expect(broken).toContain('7 problems');
        expect(broken).toContain('Entry 3: balance_after 1.00');
        expect(broken).toContain('And 6 more.');
    });
});
