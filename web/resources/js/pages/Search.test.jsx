import { renderToStaticMarkup } from 'react-dom/server';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original()),
    usePage: () => ({ url: '/search?q=a', props: {} }),
    router: { visit: () => {}, get: () => {}, on: () => () => {} },
    Link: ({ children, href, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

const { default: Search } = await import('./Search');
const { TooltipProvider } = await import('@radix-ui/react-tooltip');

const PEOPLE = [
    { group: 'records', ref: 'USR-7K2Q9D', type: 'User', title: 'Aishath Nuha', detail: 'nuha@example.mv · SME · Reef Fresh', url: '/admin/users/3', status: 'verified', status_label: null, amount: null },
    { group: 'records', ref: 'USR-3HX8WA', type: 'User', title: 'Ali Hassan', detail: 'ali@example.mv · Individual', url: '/admin/users/4', status: 'pending_verification', status_label: null, amount: null },
];
const answer = (results, { query = 'a', exact = null, label = 'Records', throttled = false } = {}) => ({
    query,
    exact,
    groups: results.length ? [{ key: 'records', label, results }] : [],
    total: results.length,
    throttled,
});
const render = (props) => renderToStaticMarkup(<TooltipProvider>{<Search {...props} />}</TooltipProvider>);

beforeEach(() => {
    vi.stubGlobal('window', {
        location: { pathname: '/search', search: '?q=a' },
        getSelection: () => null,
        addEventListener: () => {},
        removeEventListener: () => {},
        matchMedia: () => ({ matches: false, addEventListener: () => {}, removeEventListener: () => {} }),
    });
});

describe('Search results (PB-68, PB-71)', () => {
    it('TC-68-J37 lists several matches as thin rows: each a pointer row with its name as the one link, then the expand button', () => {
        const html = render(answer(PEOPLE));
        expect(html).toContain('data-expandable-table');
        const rows = html.split('data-row="true"').slice(1);
        expect(rows).toHaveLength(2);
        const first = rows[0].split('data-panel')[0];
        expect(html).toMatch(/<tr class="group cursor-pointer" data-row="true">/);
        expect(first).toContain('href="/admin/users/3"');
        expect(first.indexOf('href="/admin/users/3"')).toBeLessThan(first.indexOf('aria-expanded="false"'));
        expect(first).toContain('USR-7K2Q9D');
        expect(first).toContain('aria-label="Show details for Aishath Nuha"');
    });

    it('TC-68-J38 a match with no page of its own (a transfer) is plain text and not a pointer row', () => {
        const html = render(answer([...PEOPLE, { group: 'records', ref: 'TXN-9QW2RT', type: 'Wallet transaction', title: 'Top-up of MVR 50.00', detail: null, url: null, status: null, status_label: null, amount: '50.00' }]));
        const last = html.split('data-row="true"').at(-1).split('data-panel')[0];
        expect(html.match(/<tr class="group" data-row="true">/g)).toHaveLength(1);
        expect(last).toContain('Top-up of MVR 50.00');
        expect(last).not.toContain('<a ');
    });

    it('TC-68-J39 nothing found is an empty state, not a table', () => {
        expect(render(answer([], { query: 'zzz' }))).toContain('Nothing matches “zzz”');
        expect(render(answer([], { query: 'zzz' }))).not.toContain('data-expandable-table');
    });

    it('TC-71-J01 each group is a card under its own label, with every row’s status and amount', () => {
        const html = render({
            query: 'reef',
            exact: null,
            total: 2,
            throttled: false,
            groups: [
                { key: 'records', label: 'Your records', results: [{ group: 'records', ref: 'PLG-4M8N2P', type: 'Pledge', title: 'Pledge to Reef Fresh', detail: '2026-12-01', url: '/investor/campaigns/4', status: 'held', status_label: null, amount: '1500.00' }] },
                { key: 'marketplace', label: 'Marketplace', results: [{ group: 'marketplace', ref: null, type: 'Campaign', title: 'Reef boat repairs', detail: 'Individual borrower · Murabahah', url: '/investor/campaigns/9', status: 'live', status_label: null, amount: '20000.00' }] },
            ],
        });
        expect(html.indexOf('Your records')).toBeLessThan(html.indexOf('Marketplace'));
        expect(html).toContain('Held in escrow');
        expect(html).toContain('1,500.00');
        expect(html).toContain('20,000.00');
        expect(html).toContain('Individual borrower');
    });

    it('TC-71-J02 an exact reference is shown first, on its own card, and not again in its group', () => {
        const exact = PEOPLE[0];
        const html = render(answer([exact], { query: exact.ref, exact }));
        expect(html).not.toContain('data-expandable-table');
        expect(html).toContain('Aishath Nuha');
        expect(html).toContain('href="/admin/users/3"');
    });

    it('TC-71-J03 past the rate limit the page says “Slow down” quietly, with no results', () => {
        const html = render(answer([], { throttled: true }));
        expect(html).toContain('Slow down');
        expect(html).toContain('role="status"');
        expect(html).not.toContain('Nothing matches');
    });
});
