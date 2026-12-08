import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original()),
    router: { post: vi.fn(), on: () => () => {} },
    usePoll: () => ({ start: vi.fn(), stop: vi.fn() }),
}));
const { default: CreditReportPanel } = await import('./CreditReportPanel');
const { default: DaysPastDueStrip } = await import('./DaysPastDueStrip');

const months = (values) => values.map((value, i) => ({ label: `M${i + 1}`, value }));

const REVIEW = {
    status: 'review',
    label: 'Manual review needed',
    tone: 'warning',
    disclaimer: 'These checks compare the report with the application. They can’t confirm the report was issued by MMA.',
    notChecked: null,
    checks: [
        { key: 'readable', label: 'Readable', passed: true, detail: 'The report was read.' },
        { key: 'date_of_birth', label: 'Date of birth', passed: false, detail: 'Date of birth: application 12-Mar-1990, report 21-Mar-1990' },
    ],
    summary: {
        reportNumber: 'W-0000102321/2026',
        generatedOn: '30-Nov-2026',
        openFacilities: 2,
        totalInstalments: 'MVR 3,000.00',
        months: months([...Array(22).fill('OK'), 45, 75]),
    },
    document: { name: 'SAMPLE-credit-report.pdf', url: '/documents/7' },
    recheckUrl: '/admin/credit-report-checks/3/recheck',
    needsNote: true,
};

/** PB-69: the administrator's Credit report panel. */
describe('CreditReportPanel', () => {
    it('TC-69-J01 shows the status pill, the disclaimer and every check in words', () => {
        const html = renderToStaticMarkup(<CreditReportPanel report={REVIEW} />);

        expect(html).toContain('Manual review needed');
        expect(html).toContain('They can’t confirm the report was issued by MMA.');
        expect(html).toContain('Pass');
        expect(html).toContain('Check');
        expect(html).toContain('Date of birth: application 12-Mar-1990, report 21-Mar-1990');
    });

    it('TC-69-J02 summarises the report and links to the PDF in a new tab and to re-run', () => {
        const html = renderToStaticMarkup(<CreditReportPanel report={REVIEW} />);

        expect(html).toContain('W-0000102321/2026');
        expect(html).toContain('MVR 3,000.00 a month');
        expect(html).toMatch(/href="\/documents\/7"[^>]*target="_blank"/);
        expect(html).toContain('Re-run checks');
    });

    it('TC-69-J03 says it is still reading while checking, and shows nothing without a report', () => {
        const html = renderToStaticMarkup(<CreditReportPanel report={{ ...REVIEW, status: 'checking', label: 'Checking', tone: 'neutral', checks: [], summary: null }} />);

        expect(html).toContain('Checking');
        expect(html).toContain('This panel updates when the checks finish.');
        expect(renderToStaticMarkup(<CreditReportPanel report={null} />)).toBe('');
    });

    it('TC-69-J04 a report attached before automatic checks has no re-run and says so', () => {
        const html = renderToStaticMarkup(
            <CreditReportPanel report={{ ...REVIEW, status: null, label: 'Not checked automatically', tone: 'neutral', checks: [], summary: null, recheckUrl: null, notChecked: 'This report was attached before reports were checked automatically.' }} />,
        );

        expect(html).toContain('Not checked automatically');
        expect(html).not.toContain('Re-run checks');
    });

    it('TC-69-J05 never says interest or guaranteed', () => {
        const html = renderToStaticMarkup(<CreditReportPanel report={REVIEW} />);

        expect(html).not.toMatch(/interest|guarantee/i);
    });
});

describe('DaysPastDueStrip', () => {
    it('TC-69-J06 gives each month in words for screen readers and sums up in a sentence', () => {
        const html = renderToStaticMarkup(<DaysPastDueStrip months={months([...Array(21).fill('OK'), null, 45, 75])} />);

        expect(html).toContain('M23: 45 days past due');
        expect(html).toContain('M22: no data');
        expect(html).toContain('M1: paid on time');
        expect(html).toContain('Late in 2 of 23 months with data, at worst 75 days past due.');
    });

    it('TC-69-J07 a clean history and an empty one', () => {
        expect(renderToStaticMarkup(<DaysPastDueStrip months={months(Array(24).fill('OK'))} />)).toContain('Paid on time in all 24 months with data.');
        expect(renderToStaticMarkup(<DaysPastDueStrip months={months(Array(24).fill(null))} />)).toContain('No payment history on the report.');
    });
});
