import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it, vi } from 'vitest';
import { ToastProvider } from '../../components/Toast';

// The page's Inertia hooks, replaced so it renders to a string.
vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ url: '/individual/apply-for-financing', props: {} }),
    useForm: (initial) => ({ data: initial, errors: {}, processing: false, setData: () => {}, clearErrors: () => {}, post: () => {}, transform: () => {} }),
    router: { on: () => () => {} },
    Link: ({ children, href, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

const { default: ApplyForFinancing } = await import('./ApplyForFinancing');

const html = renderToStaticMarkup(
    <ToastProvider>
        <ApplyForFinancing
            finances={{ monthly_income: null, monthly_debt_repayments: null, employment_years: '', housing: '', open_credit_lines: '', late_payments_2y: '', public_records: '' }}
            salarySlip={{ label: 'Salary slip', description: 'Your salary slips for the last 3 months.' }}
            creditReport={{ label: 'MMA credit report', description: 'Generated in the last 30 days.' }}
            housing={[{ value: 'rent', label: 'Rent' }]}
            employmentYears={[{ value: '1', label: '1 year' }]}
            investorDisclosure={{ title: 'What investors see', body: ['Never these answers.'] }}
            submitUrl="/individual/apply-for-financing"
            maxBytes={5242880}
            tooLargeMessage="Files must be 5 MB or smaller."
        />
    </ToastProvider>,
);

describe('Apply for financing: the layout (PB-69)', () => {
    it('TC-69-J67 the source order is the order on screen: finances, credit history, salary slip, credit report, button', () => {
        const order = ['>Your finances<', '>Your credit history<', 'id="salary_slip"', 'id="credit_report"', 'Send my application'].map((text) => html.indexOf(text));
        expect(order).not.toContain(-1);
        expect(order).toEqual([...order].sort((a, b) => a - b));
        // Nothing reorders it visually or in the Tab order.
        expect(html).not.toMatch(/\border-(first|last|\d)|tabindex="[1-9]/);
    });

    it('TC-69-J68 the credit history wording doesn’t depend on where the upload is', () => {
        expect(html).toContain('Your answers are checked against your MMA credit report.');
        expect(html).not.toMatch(/\b(below|above)\b/);
    });
});
