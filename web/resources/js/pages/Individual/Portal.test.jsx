import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it, vi } from 'vitest';

const KYC = { state: 'current', dueDate: '2027-03-01', daysLeft: 87, url: '/individual/kyc' };
vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ url: '/individual', props: { auth: { user: { status: 'verified', kyc: KYC } } } }),
    router: { on: () => () => {}, reload: () => {} },
    Link: ({ children, href, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

const { default: IndividualPortal } = await import('./Portal');

const START = {
    invest: { side: 'invest', title: 'Start investing', description: 'Read the risks and choose how you invest.', actionLabel: 'Start investing', actionUrl: '/individual/start-investing', notice: null },
    borrow: { side: 'borrow', title: 'Apply for financing', description: 'Tell us about your finances.', actionLabel: 'Apply for financing', actionUrl: '/individual/apply-for-financing', notice: null },
};
const INVESTING = {
    hasInvestments: true,
    atWork: '6000.00',
    byContract: [{ key: 'murabahah', label: 'Murabahah', value: '6000.00', percent: 100, url: '/investor/investments?contract=murabahah' }],
    byGrade: [{ grade: 'B', label: 'Grade B', value: '6000.00', percent: 100 }],
};
const BORROWING = {
    hasFunded: true,
    outstanding: '4000.00',
    outstandingNote: 'Includes the agreed markup.',
    next: { date: '2026-12-20', dateLabel: '20 Dec 2026', amount: '1000.00', cardLabel: 'Next payment due', campaign: 'Bakery oven', url: '/borrower/campaigns/3' },
    repaid: '1000.00',
    repaidPercent: 20,
};
const ROW = { id: 'ledger-1', date: '2026-12-01T10:00:00+00:00', dateLabel: '1 Dec 2026', side: 'wallet', activity: 'Top-up', campaign: null, url: null, status: 'Completed', tone: 'success', amount: '500.00' };
const dashboard = (overrides = {}) => ({
    walletBalance: '500.00',
    investing: INVESTING,
    borrowing: BORROWING,
    start: { invest: null, borrow: null },
    cashFlow: [],
    activity: { all: [ROW], invest: [], borrow: [] },
    filters: { all: 'All', invest: 'Investing', borrow: 'Borrowing' },
    ...overrides,
});
const render = (d) => renderToStaticMarkup(<IndividualPortal onboarding={{ steps: [], continueUrl: '/' }} dashboard={d} />);
// The key figures row: from its label to the first thing after it (a chart or the cash flow).
const keyFigures = (html) => {
    const start = html.indexOf('aria-label="Key figures"');
    const ends = ['Portfolio by contract type', 'Financing paid so far', 'Upcoming cash flow'].map((text) => html.indexOf(text, start)).filter((i) => i > 0);
    return html.slice(start, Math.min(...ends));
};

/** ACCOUNTS-2: the Individual dashboard's four rows. */
describe('Individual dashboard', () => {
    it('TC-A2-J01 both sides on: four figures in one row (wallet, invested, outstanding, next payment) and no call-to-action', () => {
        const row = keyFigures(render(dashboard()));
        for (const label of ['Wallet balance', 'Invested', 'Amount outstanding', 'Next payment due']) expect(row).toContain(label);
        expect(row).not.toContain('Start investing');
        expect(row).not.toContain('Apply for financing');
        expect(row).toContain('@3xl:grid-cols-4');
    });

    it('TC-A2-J02 investing off: its one slot is the Start investing tile', () => {
        const row = keyFigures(render(dashboard({ investing: null, start: { invest: START.invest, borrow: null } })));
        expect(row).toContain('Start investing');
        expect(row).not.toContain('>Invested<');
        expect(row).toContain('Amount outstanding');
    });

    it('TC-A2-J03 borrowing off: one Apply for financing tile spans its two slots, so the row has no hole', () => {
        const row = keyFigures(render(dashboard({ borrowing: null, start: { invest: null, borrow: START.borrow } })));
        expect(row).toContain('Apply for financing');
        expect(row).toMatch(/class="[^"]*@xl:col-span-2[^"]*"/);
        expect(row).not.toContain('Amount outstanding');
    });

    it('TC-A2-J04 the charts row: the contract donut and grade bars for investing, the paid ring for borrowing, each with a table view', () => {
        const html = render(dashboard());
        expect(html).toContain('Portfolio by contract type');
        expect(html).toContain('Portfolio by risk grade');
        expect(html).toContain('Financing paid so far');
        expect(html).toContain('20.0% paid: MVR 1,000.00 of MVR 5,000.00');
        expect(html).toContain('@bp-lg/shell:grid-cols-3');
        expect(html.match(/View as table/g)?.length).toBe(3);
    });

    it('TC-A2-J05 neither side on: no charts row, two call-to-action tiles', () => {
        const html = render(dashboard({ investing: null, borrowing: null, start: START }));
        expect(html).not.toContain('Portfolio by contract type');
        expect(html).not.toContain('Financing paid so far');
        expect(keyFigures(html)).toContain('Start investing');
        expect(keyFigures(html)).toContain('Apply for financing');
    });

    it('TC-A2-J06 the cash flow takes two thirds beside the KYC card', () => {
        const html = render(dashboard());
        expect(html).toContain('@bp-lg/shell:col-span-2');
        expect(html).toContain('Upcoming cash flow');
        expect(html).toContain('KYC review');
    });

    it('TC-A2-J07 the activity history: a full-width table, the All / Investing / Borrowing filter and the full history link', () => {
        const html = render(dashboard());
        expect(html).toContain('Activity history');
        expect(html).toContain('aria-label="Show activity for"');
        for (const label of ['All', 'Investing', 'Borrowing']) expect(html).toContain(`>${label}<`);
        expect(html).toMatch(/<a[^>]*href="\/individual\/history"[^>]*>View full history/);
        expect(html).toContain('<caption class="sr-only">Activity history: All</caption>');
        expect(html).toContain('Top-up');
    });

    it('TC-A2-J08 an amount is signed, right-aligned and in tabular figures', () => {
        const html = render(dashboard());
        const table = html.slice(html.indexOf('Activity history: All'));
        expect(table).toContain('justify-end text-right');
        expect(table).toContain('tabular-nums');
        expect(table).toContain('+');
    });

    it('TC-A2-J09 a next row past its date shows the cash flow pill instead of reading as still to come', () => {
        const overdue = { ...BORROWING, next: { ...BORROWING.next, cardLabel: 'Next planned capital return', dateLabel: '14 Nov 2026', pill: { state: 'awaiting', label: 'Planned date passed, awaiting business report' } } };
        const row = keyFigures(render(dashboard({ borrowing: overdue })));
        expect(row).toContain('Planned date passed, awaiting business report');
        expect(row).toContain('14 Nov 2026');

        const late = { ...BORROWING, next: { ...BORROWING.next, pill: { state: 'overdue', label: 'Overdue' } } };
        expect(keyFigures(render(dashboard({ borrowing: late })))).toContain('>Overdue<');
        // Still to come: no pill.
        expect(keyFigures(render(dashboard()))).not.toContain('Overdue');
    });
});
