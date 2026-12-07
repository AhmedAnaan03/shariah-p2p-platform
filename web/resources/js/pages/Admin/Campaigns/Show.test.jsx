import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ url: '/admin/campaigns/7', props: {} }),
    useForm: (initial) => ({ data: initial, errors: {}, processing: false, setData: () => {}, post: () => {}, reset: () => {} }),
    router: { on: () => () => {}, post: () => {}, reload: () => {} },
    // PB-69: the Credit report panel polls while its checks run.
    usePoll: () => ({ start: () => {}, stop: () => {} }),
    Link: ({ children, href, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

const { default: AdminCampaignShow, NO_BANK_STATEMENTS } = await import('./Show');

const document = (id, type_label) => ({
    id,
    document_type: 'x',
    type_label,
    original_name: `${id}.pdf`,
    size_bytes: 1000,
    status: 'approved',
    uploaded_at: '2026-12-01T10:00:00Z',
    url: `/documents/${id}`,
});

const PROPS = {
    campaign: {
        id: 7,
        title: 'Second delivery van',
        contract_type: 'murabahah',
        contract_label: 'Murabahah',
        is_shariah: true,
        status: 'submitted',
        badge_status: 'pending',
        status_reason: null,
        purpose_label: 'Growing a business',
        submitted_at: '2026-12-01T10:00:00Z',
        amount_requested: 120000,
        tenure_months: 36,
        funding_deadline_label: null,
        description: 'A refrigerated van.',
        business_background: 'Fish deliveries since 2019.',
        terms: [
            { label: 'Asset being bought', value: 'Refrigerated van', mono: false },
            { label: 'Fixed markup', value: 'MVR 12,000.00', mono: true },
            { label: 'Total sale price', value: 'MVR 132,000.00', mono: true },
        ],
    },
    borrower: {
        name: 'Hassan Ali',
        email: 'hassan@example.mv',
        status: 'verified',
        verified: true,
        account_label: 'SME',
        borrowing_as: 'Business (SME)',
        business_name: 'Reef Fresh',
        sector: { label: 'Alcohol and tobacco', status: 'Prohibited since rules v2', prohibited: true },
        verification_url: '/admin/verifications/3',
    },
    finances: [{ label: 'Monthly income', value: 'MVR 30,000.00', mono: true }],
    creditHistory: [{ label: 'Missed payments in 2 years', value: '0', mono: true }],
    creditReport: document(11, 'MMA credit report'),
    ratios: [{ label: 'Loan to income', value: '0.33 × annual income', mono: true }],
    tenureOutsideTrainingRange: false,
    risk: {
        state: 'ready',
        label: 'Owner risk (model)',
        grade: 'C',
        meaning: 'Moderate risk',
        description: 'The model’s view of the owner.',
        advisory: 'Advisory only.',
        factors: [],
        considered: [],
    },
    health: { label: 'Business health (rules)', summary: '6 of 6 checks passed', checks: [{ key: 'documents', label: 'Documents', result: 'pass', sentence: 'All on file.' }] },
    business: [{ label: 'Monthly profit', value: 'MVR 20,000.00', mono: true }],
    bankStatement: document(12, 'Business bank statements'),
    scored: true,
    rescoreUrl: null,
    decisions: ['approve', 'reject'],
    fundingDays: 30,
    deadlineIfApproved: '2027-01-04',
    decideUrl: '/admin/campaigns/7/decide',
    back: { url: '/admin/campaigns', label: 'Back to campaigns', crumb: 'Campaigns', fromLink: false },
    shariahRuleVersion: 2,
    pledgeBlocked: null,
    riskNotes: [],
    riskNoteUrl: '/admin/campaigns/7/risk-notes',
};

const render = (props = {}) => renderToStaticMarkup(<AdminCampaignShow {...PROPS} {...props} />);

/** Where each marker first appears in the page, to check the reading order. */
const order = (html, markers) => markers.map((marker) => html.indexOf(marker));
const ascending = (positions) => positions.every((position, i) => position >= 0 && (i === 0 || position > positions[i - 1]));

describe('Admin campaign review page: context, evidence, assessment, then decision', () => {
    it('TC-RV-J01 reads context, then evidence, then assessment, then the notes', () => {
        const html = render();
        const markers = [
            '>Second delivery van</h2>',
            '>What the money is for</h2>',
            '>Request</h2>',
            '>Borrower</h2>',
            '>Evidence</h2>',
            '>Finances</h3>',
            '>Business figures</h3>',
            '>Credit history: check the answers against the report</h3>',
            '>Documents on file</h3>',
            '>Assessment</h2>',
            'Business health (rules): 6 of 6 checks passed',
            '>The model’s risk grade</h3>',
            '>What the risk model sees</h4>',
            '>Reviewer notes</h2>',
        ];
        expect(order(html, markers)).toSatisfy(ascending);
    });

    it('TC-RV-J02 keeps the summary and the decision in a side column after the main content', () => {
        const html = render();
        const aside = html.slice(html.indexOf('<aside'));
        expect(html.indexOf('<aside')).toBeGreaterThan(html.indexOf('>Reviewer notes</h2>'));
        expect(aside).toContain('aria-label="Summary and decision"');
        expect(order(aside, ['>Summary</h2>', '>Decision</h2>', 'href="#reviewer-notes"'])).toSatisfy(ascending);
        expect(aside).toContain('@bp-xl/shell:sticky');
        expect(html).toContain('id="reviewer-notes"');
    });

    it('TC-RV-J03 summarises amount, tenure, contract and terms, status, deadline and grade', () => {
        const aside = render().split('<aside')[1];
        for (const text of [
            'Asset cost',
            '120,000.00',
            '36 months',
            'Murabahah',
            'Fixed markup',
            'Total sale price',
            'Status',
            '2027-01-04 if approved now',
            'Risk grade C, moderate risk',
        ]) {
            expect(aside).toContain(text);
        }
    });

    it('TC-RV-J04 puts a PB-30 compliance warning first, above the header', () => {
        const html = render({
            pledgeBlocked: 'Businesses in alcohol and tobacco can no longer raise money.',
            campaign: { ...PROPS.campaign, status: 'live', funding_deadline_label: '2027-01-04' },
        });
        expect(order(html, ['Not taking new pledges', '>Second delivery van</h2>', 'Open to investors until 2027-01-04'])).toSatisfy(ascending);
    });

    it('TC-RV-J05 shows the sector with its Shariah rules status, and "Individual: no sector" for an individual', () => {
        expect(render()).toContain('Prohibited since rules v2');
        const individual = render({ borrower: { ...PROPS.borrower, account_label: 'Individual', sector: { label: 'Individual: no sector', status: null, prohibited: false } } });
        expect(individual).toContain('Individual: no sector');
        expect(individual).not.toContain('Shariah rules</dt>');
    });

    it('TC-RV-J06 lists the bank statements and credit report under documents on file, and says 3 months when statements are missing', () => {
        const html = render();
        const documents = html.slice(html.indexOf('>Documents on file</h3>'), html.indexOf('>Assessment</h2>'));
        expect(documents).toContain('12.pdf');
        expect(documents).toContain('11.pdf');

        const missing = render({ bankStatement: null });
        expect(missing).toContain('No bank statements on file');
        expect(missing).toContain(NO_BANK_STATEMENTS);
        expect(NO_BANK_STATEMENTS).toContain('last 3 months');
        expect(missing).not.toMatch(/last 6 months/);
    });

    it('TC-RV-J07 shows the decision at the end with one option per row in the narrow column', () => {
        const html = render();
        expect(html.lastIndexOf('>Decision</h2>')).toBeGreaterThan(html.indexOf('>Reviewer notes</h2>'));
        const decision = html.slice(html.lastIndexOf('>Decision</h2>'));
        expect(decision).toContain('Record decision');
        expect(decision).not.toContain('@bp-sm:grid-cols-2');
    });

    it('TC-40-J05 once approved, shows the funding ring and every pledge with its reference and investor', () => {
        const html = render({
            campaign: { ...PROPS.campaign, status: 'live', badge_status: 'live', funding_deadline_label: '18 Dec 2026' },
            funding: { raised: '3500.00', target: '10000.00', remaining: '6500.00', investors: 2, refunded: '0.00', deadline: '18 Dec 2026' },
            pledges: [
                {
                    id: 4,
                    ref: 'PLG-4K2Q9D',
                    amount: '2500.00',
                    status: 'held',
                    status_label: 'Held in escrow',
                    created_at: '2026-12-03T10:00:00Z',
                    investor: { name: 'Aishath Nuha', ref: 'USR-7K2Q9D', account_type: 'individual', url: '/admin/users/9' },
                },
            ],
        });
        expect(html).toContain('>Funding<');
        expect(html).toContain('role="progressbar"');
        expect(html).toContain('PLG-4K2Q9D');
        expect(html).toContain('href="/admin/users/9?return_to=%2Fadmin%2Fcampaigns%2F7"');
        expect(html).toContain('Held in escrow');
        expect(html).toContain('6,500.00');
        expect(html.indexOf('>Funding<')).toBeLessThan(html.indexOf('What the money is for'));
    });

    it('TC-40-J06 a request under review has no funding card', () => {
        expect(render()).not.toContain('>Funding<');
    });
});
