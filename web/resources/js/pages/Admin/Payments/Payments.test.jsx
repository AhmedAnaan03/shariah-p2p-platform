import { renderToStaticMarkup } from 'react-dom/server';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original()),
    usePage: () => ({ url: '/admin/payments', props: {} }),
    router: { visit: () => {}, get: () => {}, reload: () => {}, on: () => () => {} },
    Link: ({ children, href, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

const { default: PaymentsIndex, kindBadge } = await import('./Index');
const { TooltipProvider } = await import('@radix-ui/react-tooltip');

const wrap = (node) => renderToStaticMarkup(<TooltipProvider>{node}</TooltipProvider>);
const page = (data) => ({ data, total: data.length, per_page: 25, current_page: 1, last_page: 1, from: 1, to: data.length, links: [] });
const row = (over = {}) => ({
    id: 3,
    ref: 'INS-3HX8WA',
    kind: 'late',
    kind_label: 'Late instalment',
    number: 1,
    date: '2026-12-26',
    days: 33,
    amount: '3666.66',
    campaign: { ref: 'CMP-9QW2RT', title: 'Cold store for the fish market', contract_type: 'murabahah', contract_label: 'Murabahah', url: '/admin/campaigns/5' },
    borrower: { name: 'Hussain Rasheed', ref: 'USR-2MN4PQ', url: '/admin/users/8' },
    report: null,
    url: '/admin/campaigns/5',
    ...over,
});
const OPTIONS = { kind: [{ value: 'late', label: 'Late instalment' }], contract: [{ value: 'murabahah', label: 'Murabahah' }] };
const render = (rows, extra = {}) =>
    wrap(
        <PaymentsIndex
            payments={page(rows)}
            hasAny
            filters={{}}
            filterOptions={OPTIONS}
            table={{ sort: 'date', dir: 'asc', per_page: 25 }}
            exportUrl="/admin/payments/export"
            {...extra}
        />,
    );

beforeEach(() => {
    vi.stubGlobal('window', {
        location: { pathname: '/admin/payments', search: '' },
        getSelection: () => null,
        addEventListener: () => {},
        removeEventListener: () => {},
        matchMedia: () => ({ matches: false, addEventListener: () => {}, removeEventListener: () => {} }),
    });
});

describe('Payments oversight (PB-40)', () => {
    it('TC-40-J01 lists payments as thin rows with their reference, campaign, what and a CSV export', () => {
        const html = render([row()]);
        expect(html).toContain('data-expandable-table');
        expect(html).toContain('INS-3HX8WA');
        expect(html).toContain('href="/admin/campaigns/5?return_to=%2Fadmin%2Fpayments"');
        expect(html).toContain('33 days late');
        expect(html).toContain('href="/admin/payments/export"');
        expect(html).toContain('Export CSV');
        expect(html).toContain('Search by reference, campaign or borrower');
    });

    it('TC-40-J02 a Mudarabah period is never late: its report is waiting or not submitted', () => {
        const waiting = wrap(kindBadge(row({ kind: 'awaiting_review', campaign: { ...row().campaign, contract_type: 'mudarabah' } })));
        const missing = wrap(kindBadge(row({ kind: 'report_missing', days: 40, campaign: { ...row().campaign, contract_type: 'mudarabah' } })));
        expect(waiting).toContain('Report awaiting review');
        expect(missing).toContain('Report not submitted');
        expect(waiting + missing).not.toMatch(/late|overdue/i);
    });

    it('TC-40-J03 a row with a report waiting opens the report', () => {
        const html = render([row({ kind: 'awaiting_review', report: { ref: 'RPT-6TY7UI', submitted_at: '2026-12-27T04:00:00Z' }, url: '/admin/reports/2' })]);
        expect(html).toContain('href="/admin/reports/2?return_to=%2Fadmin%2Fpayments"');
        expect(html).toContain('Report awaiting review');
    });

    it('TC-40-J04 with nothing to look at, says every payment is on schedule and offers no export', () => {
        const html = render([], { hasAny: false });
        expect(html).toContain('Every payment is on schedule');
        expect(html).not.toContain('Export CSV');
        expect(html).not.toContain('data-expandable-table');
    });
});
