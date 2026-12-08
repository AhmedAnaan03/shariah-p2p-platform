import { renderToStaticMarkup } from 'react-dom/server';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original()),
    usePage: () => ({ url: '/admin/campaigns?tab=funded', props: {} }),
    router: { visit: () => {}, get: () => {}, reload: () => {}, on: () => () => {} },
    Link: ({ children, href, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

const { default: StatCard } = await import('./StatCard');
const { default: HorizontalBarChart } = await import('./HorizontalBarChart');
const { default: ChartFrame } = await import('./ChartFrame');
const { default: CampaignsIndex, FUNDED_NOTE } = await import('../pages/Admin/Campaigns/Index');
const { TooltipProvider } = await import('@radix-ui/react-tooltip');

beforeEach(() => {
    vi.stubGlobal('window', {
        location: { pathname: '/admin/campaigns', search: '?tab=funded' },
        getSelection: () => null,
        addEventListener: () => {},
        removeEventListener: () => {},
        matchMedia: () => ({ matches: false, addEventListener: () => {}, removeEventListener: () => {} }),
    });
});

/** PB-40: the pieces the admin overview is built from. */
describe('Admin overview parts (PB-40)', () => {
    it('TC-40-J15 a StatCard with href is one link around its label, figure and line', () => {
        const html = renderToStaticMarkup(
            <StatCard compact label="Late instalments" value={2} href="/admin/payments?kind=late">
                MVR 7,333.32 due
            </StatCard>,
        );
        expect(html).toMatch(/<a href="\/admin\/payments\?kind=late"[^>]*>.*Late instalments.*2.*MVR 7,333.32 due.*<\/a>/s);
        expect(html).toContain('p-4');
    });

    it('TC-40-J16 a StatCard with emptyLabel and 0 is muted, says so, and is not a link', () => {
        const html = renderToStaticMarkup(<StatCard compact label="Reports to review" value={0} href="/admin/reports" emptyLabel="Nothing waiting" />);
        expect(html).toContain('Nothing waiting');
        expect(html).not.toContain('<a ');
        expect(renderToStaticMarkup(<StatCard compact label="Losses" value="0.00" format="money" href="/x" emptyLabel="None" />)).toContain('None');
    });

    it('TC-40-J17 bar rows with href are links naming their label and value; ChartFrame interactive is not an image', () => {
        const html = renderToStaticMarkup(
            <ChartFrame interactive title="Campaigns by status" takeaway="3 campaigns.">
                <HorizontalBarChart data={[{ label: 'Repaying', value: 2, href: '/admin/campaigns?tab=repaying', srSuffix: 'campaigns' }]} format={String} />
            </ChartFrame>,
        );
        expect(html).not.toContain('role="img"');
        expect(html).toMatch(/<a href="\/admin\/campaigns\?tab=repaying"[^>]*>.*Repaying.*aria-hidden="true".*2<span class="sr-only"> campaigns<\/span>.*<\/a>/s);
    });

    it('TC-40-J18 the Funded tab explains why it is usually empty', () => {
        const html = renderToStaticMarkup(
            <TooltipProvider>
                <CampaignsIndex
                    campaigns={{ data: [], total: 0, per_page: 25, current_page: 1, last_page: 1, from: null, to: null, links: [] }}
                    tabs={[{ value: 'funded', label: 'Funded', count: 0 }]}
                    filters={{ tab: 'funded' }}
                    table={{ sort: 'submitted', dir: 'desc', per_page: 25 }}
                    filterOptions={{ contract: [], purpose: [], credit_report: [] }}
                />
            </TooltipProvider>,
        );
        expect(html).toContain(FUNDED_NOTE);
        expect(html).toContain('No campaigns are waiting to be paid out');
    });
});
