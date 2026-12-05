import { renderToStaticMarkup } from 'react-dom/server';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original()),
    usePage: () => ({ url: '/admin/search?q=a', props: {} }),
    router: { visit: () => {}, get: () => {}, on: () => () => {} },
    Link: ({ children, href, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

const { default: AdminSearch } = await import('./Search');
const { TooltipProvider } = await import('@radix-ui/react-tooltip');

const PEOPLE = [
    { ref: 'USR-7K2Q9D', type: 'User', title: 'Aishath Nuha', detail: 'nuha@example.mv · SME · Reef Fresh', url: '/admin/verifications/3' },
    { ref: 'USR-3HX8WA', type: 'User', title: 'Ali Hassan', detail: 'ali@example.mv · Individual', url: '/admin/verifications/4' },
];
const render = (results, query = 'a') => renderToStaticMarkup(<TooltipProvider>{<AdminSearch query={query} results={results} />}</TooltipProvider>);

beforeEach(() => {
    vi.stubGlobal('window', {
        location: { pathname: '/admin/search', search: '?q=a' },
        getSelection: () => null,
        addEventListener: () => {},
        removeEventListener: () => {},
        matchMedia: () => ({ matches: false, addEventListener: () => {}, removeEventListener: () => {} }),
    });
});

describe('Admin search results (PB-68)', () => {
    it('TC-68-J37 lists several matches as thin rows: each a pointer row with its name as the one link, then the expand button', () => {
        const html = render(PEOPLE);
        expect(html).toContain('data-expandable-table');
        const rows = html.split('data-row="true"').slice(1);
        expect(rows).toHaveLength(2);
        const first = rows[0].split('data-panel')[0];
        expect(html).toMatch(/<tr class="group cursor-pointer" data-row="true">/);
        expect(first).toContain('href="/admin/verifications/3"');
        expect(first.indexOf('href="/admin/verifications/3"')).toBeLessThan(first.indexOf('aria-expanded="false"'));
        expect(first).toContain('USR-7K2Q9D');
        expect(first).toContain('aria-label="Show details for Aishath Nuha"');
    });

    it('TC-68-J38 a match with no page of its own (an audit entry) is plain text and not a pointer row', () => {
        const html = render([...PEOPLE, { ref: 'AUD-9QW2RT', type: 'Audit entry', title: 'campaign.approved', detail: 'Admin · 2026-12-01', url: null }]);
        const last = html.split('data-row="true"').at(-1).split('data-panel')[0];
        expect(html.match(/<tr class="group" data-row="true">/g)).toHaveLength(1);
        expect(last).toContain('campaign.approved');
        expect(last).not.toContain('<a ');
    });

    it('TC-68-J39 one match is a single card, and none an empty state, not a table', () => {
        expect(render([PEOPLE[0]])).not.toContain('data-expandable-table');
        expect(render([], 'zzz')).toContain('Nothing matches “zzz”');
    });
});
