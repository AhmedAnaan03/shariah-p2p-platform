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

const { default: AdminPortal } = await import('./Portal');
const { default: LedgerHealthStrip } = await import('../../components/LedgerHealthStrip');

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
        outstanding: '27333.34',
        repaying: 2,
        escrow: '1500.00',
    },
    campaignsByStatus: [
        { status: 'submitted', label: 'To review', count: 1, href: '/admin/campaigns?tab=review' },
        { status: 'repaying', label: 'Repaying', count: 2, href: '/admin/campaigns?tab=repaying' },
    ],
    fundedByContract: [
        { contract: 'conventional', label: 'Conventional', amount: '0.00', percent: 0, href: '/admin/campaigns?tab=repaying&contract=conventional' },
        { contract: 'murabahah', label: 'Murabahah', amount: '10000.00', percent: 33.3, href: '/admin/campaigns?tab=repaying&contract=murabahah' },
        { contract: 'mudarabah', label: 'Mudarabah', amount: '20000.00', percent: 66.7, href: '/admin/campaigns?tab=repaying&contract=mudarabah' },
    ],
    gradeMix: [
        { grade: 'A', label: 'Grade A', amount: '0.00' },
        { grade: 'B', label: 'Grade B', amount: '20000.00' },
        { grade: 'C', label: 'Grade C', amount: '10000.00' },
        { grade: 'D', label: 'Grade D', amount: '0.00' },
        { grade: 'E', label: 'Grade E', amount: '0.00' },
    ],
    repayment: { paidOnTime: 3, paidLate: 1, overdue: 1, completedCampaigns: 1, returned: '3666.66' },
    payments: [
        { key: 'late', label: 'Late instalments', count: 1, amount: '3666.66', href: '/admin/payments?kind=late' },
        { key: 'awaiting_review', label: 'Reports waiting for review', count: 0, amount: null, href: '/admin/payments?kind=awaiting_review' },
        { key: 'report_missing', label: 'Reports not yet submitted', count: 1, amount: null, href: '/admin/payments?kind=report_missing' },
        { key: 'losses', label: 'Losses borne by Mudarabah investors', count: null, amount: '0.00', href: '/admin/reports?status=approved' },
    ],
};
const OK = { ok: true, count: 0, problems: [], transfers: 42, checkedAt: '2027-01-05T04:00:00Z' };
const render = (ledger, overview = OVERVIEW) => renderToStaticMarkup(<AdminPortal overview={overview} ledger={ledger} exportUrl="/admin/overview/export" />);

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
    it('TC-40-J07 waiting tiles open their queue; an empty one is muted, says "Nothing waiting" and is not a link', () => {
        const html = render(undefined);
        expect(html).toContain('href="/admin/verifications"');
        expect(html).toContain('href="/admin/reports?status=submitted"');
        expect(html).not.toContain('href="/admin/kyc-updates"');
        expect(html).toContain('Nothing waiting');
    });

    it('TC-40-J08 platform totals: accounts, amount funded, outstanding and held in escrow', () => {
        const html = render(undefined);
        for (const label of ['Customer accounts', 'Amount funded', 'Outstanding', 'Held in escrow']) {
            expect(html).toContain(`>${label}<`);
        }
        expect(html).toContain('9 verified · 8 Individual, 4 SME');
        expect(html).toContain('Paid out to borrowers across 2 campaigns.');
        expect(html).toContain('Still to be paid by borrowers on 2 campaigns: capital plus the agreed return.');
        expect(html).toContain('Pledges held for 1 live campaign.');
    });

    it('TC-40-J09 the ledger strip waits for its check, then reconciles, with the CSV export on the same strip', () => {
        const loading = render(undefined);
        expect(loading).toContain('Checking the ledger');
        expect(loading).toContain('href="/admin/overview/export"');
        globalThis.__ledgerLoaded = true;
        const html = render(OK);
        expect(html).toContain('Reconciles');
        expect(html).toContain('over 42 transfers');
        expect(html).not.toContain('>Ledger health</h2>'); // no separate card any more
        expect(html.match(/Export summary \(CSV\)/g)).toHaveLength(1);
    });

    it('TC-40-J10 each status bar is a link to its tab, with no separate link row', () => {
        const html = render(undefined);
        expect(html.match(/href="\/admin\/campaigns\?tab=repaying"/g)).toHaveLength(1);
        expect(html).toMatch(/<a [^>]*href="\/admin\/campaigns\?tab=repaying"[^>]*>.*Repaying.*2.*campaigns<\/span><\/span><\/a>/s);
        expect(html).not.toContain('Open the campaigns with each status');
    });

    it('TC-40-J11 the contract donut has a legend linking to each contract, and the grade mix names each grade and amount', () => {
        const html = render(undefined);
        expect(html).toContain('MVR 30,000.00 paid out, 66.7% of it as Mudarabah.');
        expect(html).toContain('href="/admin/campaigns?tab=repaying&amp;contract=mudarabah"');
        expect(html).toContain('Grade mix');
        expect(html).toContain('The largest share, 66.7%, went to grade B.');
        for (const grade of ['A', 'B', 'C', 'D', 'E']) {
            expect(html).toContain(`Grade ${grade}`);
        }
    });

    it('TC-40-J12 repayment performance: returned to investors, then completed campaigns, stacked; on time against late beside them', () => {
        const html = render(undefined);
        const list = html.match(/<dl class="([^"]*)">((?:(?!<\/dl>).)*Returned to investors.*?)<\/dl>/s);
        expect(list[1].split(' ')).toContain('grid-cols-1');
        expect(list[1]).not.toContain('grid-cols-2');
        expect(list[2].match(/<dt[^>]*>([^<]*)/g).map((dt) => dt.replace(/<[^>]*>/, ''))).toEqual(['Returned to investors: capital and returns', 'Completed campaigns']);
        expect(list[2]).toContain('text-figure-fit-xl');
        expect(html).not.toContain('Instalments paid on time');
        expect(html).toContain('Paid late 1');
        expect(html).toContain('Late, not yet paid 1');
    });

    it('TC-40-J19 the share paid on time is the same one-decimal figure in the ring and the line above it', () => {
        const html = render(undefined, { ...OVERVIEW, repayment: { ...OVERVIEW.repayment, paidOnTime: 135, paidLate: 9, overdue: 3 } });
        expect(html).toContain('91.8% on time: 135 of 147 instalments.');
        expect(html).toMatch(/>91\.8%<\/span><span[^>]*>on time</);
        expect(html).not.toContain('92%');
    });

    it('TC-40-J20 nothing due yet: no share, no table, and no divide by zero', () => {
        const html = render(undefined, { ...OVERVIEW, repayment: { ...OVERVIEW.repayment, paidOnTime: 0, paidLate: 0, overdue: 0 } });
        expect(html).toContain('No instalment has been due yet.');
        expect(html).not.toContain('NaN');
        expect(html).not.toContain('>on time<');
    });

    it('TC-40-J13 payments needing attention: four tiles, each opening its list, and the no-fee note', () => {
        const html = render(undefined);
        expect(html).toContain('href="/admin/payments?kind=late"');
        expect(html).toContain('href="/admin/payments?kind=report_missing"');
        expect(html).not.toContain('href="/admin/payments?kind=awaiting_review"'); // 0: muted, not a link
        expect(html).toContain('Late payments carry no fee or extra charge.');
        expect(html).toContain('A Mudarabah’s planned capital return is never late');
        expect(html).toContain('Losses borne by Mudarabah investors');
    });

    it('TC-40-J14 a broken ledger shows the problem count and the first problem in the strip', () => {
        const broken = renderToStaticMarkup(
            <LedgerHealthStrip ledger={{ ...OK, ok: false, count: 7, problems: ['Entry 3: balance_after 1.00 but the entries add up to 0.00.'] }} />,
        );
        expect(broken).toContain('7 problems');
        expect(broken).toContain('Entry 3: balance_after 1.00');
        expect(broken).toContain('And 6 more');
        expect(broken).toContain('role="alert"');
    });
});
