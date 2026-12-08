import { renderToStaticMarkup } from 'react-dom/server';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original()),
    usePage: () => ({ url: '/list', props: { auth: { user: { portal: 'borrower' } } } }),
    router: { visit: () => {}, get: () => {}, reload: () => {}, on: () => () => {} },
    Link: ({ children, href, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

const { default: ContractBadge } = await import('./ContractBadge');
const { TooltipProvider } = await import('@radix-ui/react-tooltip');
const { default: AdminCampaigns } = await import('../pages/Admin/Campaigns/Index');
const { default: BorrowerCampaigns } = await import('../pages/Borrower/Campaigns/Index');
const { default: Investments } = await import('../pages/Investor/Investments/Index');

const SHARIAH = /data-shariah-badge/g;
const shariahBadges = (html) => (html.match(SHARIAH) ?? []).length;
/** Each data row's markup, in order. */
const rows = (html) =>
    html
        .split('data-row="true"')
        .slice(1)
        .map((part) => part.split('data-panel="true"')[0]);

const CONTRACTS = ['murabahah', 'mudarabah', 'conventional'];
const campaign = (contract, i) => ({
    id: i + 1,
    ref: `CMP-7K2Q9${i}`,
    title: `${contract} request`,
    url: `/campaigns/${i + 1}`,
    contract_type: contract,
    is_shariah: contract !== 'conventional',
    amount_requested: 50000,
    badge_status: 'funded',
    borrower_name: 'Aishath Nuha',
    borrower_account: 'SME',
    raised_percent: 40,
    grade: 'B',
    tenure_months: 12,
    submitted_at: '2026-11-01T10:00:00Z',
    funding_deadline_label: '1 Jan 2027',
    rules_version: contract === 'conventional' ? null : 1,
    compliance_warning: null,
    purpose_label: 'Equipment',
    pledgeRefs: [`PLG-7K2Q9${i}`],
    invested: 1000,
    held: 0,
    capitalBack: 0,
    returns: 0,
    losses: 0,
});
const LIST = CONTRACTS.map(campaign);
const page = (data) => ({ data, total: data.length, per_page: 25, current_page: 1, last_page: 1, from: 1, to: data.length, links: [] });
const options = { status: [], contract: [], purpose: [], credit_report: [] };
const wrap = (node) => renderToStaticMarkup(<TooltipProvider>{node}</TooltipProvider>);

beforeEach(() => {
    vi.stubGlobal('window', {
        location: { pathname: '/list', search: '' },
        getSelection: () => null,
        addEventListener: () => {},
        removeEventListener: () => {},
        matchMedia: () => ({ matches: false, addEventListener: () => {}, removeEventListener: () => {} }),
    });
});

describe('ContractBadge (PB-68)', () => {
    it('TC-68-J32 brings exactly one Shariah badge for Murabahah and Mudarabah, none for Conventional', () => {
        expect(shariahBadges(renderToStaticMarkup(<ContractBadge type="murabahah" size="sm" />))).toBe(1);
        expect(shariahBadges(renderToStaticMarkup(<ContractBadge type="mudarabah" />))).toBe(1);
        expect(shariahBadges(renderToStaticMarkup(<ContractBadge type="conventional" />))).toBe(0);
    });

    it('TC-68-J33 keeps the contract and Shariah badges on one line', () => {
        const html = renderToStaticMarkup(<ContractBadge type="murabahah" size="sm" />);
        expect(html).toMatch(/^<span class="inline-flex flex-nowrap items-center gap-1.5 whitespace-nowrap" data-contract-badges="true">/);
        expect(html).not.toContain('flex-wrap ');
    });

    it('TC-68-J34 compact shows the icon and a short label, with the full name read out and on hover', () => {
        const html = renderToStaticMarkup(<ContractBadge type="murabahah" size="sm" compact />);
        expect(html).toContain('title="Murabahah"');
        expect(html).toContain('<span class="sr-only">Murabahah</span>');
        expect(html).toContain('<span aria-hidden="true" class="">Murab.</span>');
        expect(html).toContain('<span aria-hidden="true" class="hidden">Murabahah</span>');
        expect(shariahBadges(html)).toBe(1);
    });

    it('TC-68-J35 compact="auto" is compact until its list is 1120 px wide (list-roomy)', () => {
        const html = renderToStaticMarkup(<ContractBadge type="mudarabah" size="sm" compact="auto" />);
        expect(html).toContain('<span aria-hidden="true" class="hidden @list-roomy:inline">Mudarabah</span>');
        expect(html).toContain('<span aria-hidden="true" class="@list-roomy:hidden">Mudar.</span>');
    });

    it.each([
        [
            'admin campaigns',
            () => (
                <AdminCampaigns
                    campaigns={page(LIST)}
                    tabs={[{ value: 'live', label: 'Live', count: 3 }]}
                    filters={{ tab: 'live' }}
                    table={{ sort: 'submitted', dir: 'asc', per_page: 25 }}
                    filterOptions={options}
                />
            ),
        ],
        ['financing requests', () => <BorrowerCampaigns campaigns={LIST} hasAny canCreate filters={{}} filterOptions={options} />],
        ['investments', () => <Investments investments={LIST} hasAny filters={{}} filterOptions={options} />],
    ])('TC-68-J36 the %s list shows one Shariah badge in a Murabahah or Mudarabah row and none in a Conventional row', (_, list) => {
        const html = wrap(list());
        expect(rows(html).map(shariahBadges)).toEqual([1, 1, 0]);
    });
});
