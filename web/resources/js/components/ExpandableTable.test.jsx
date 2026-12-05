import { renderToStaticMarkup } from 'react-dom/server';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original()),
    router: { visit: () => {}, get: () => {}, on: () => () => {} },
    Link: ({ children, href, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

const { default: ExpandableTable, CellNote, CellStack, panelTransition, toggled, togglesRow } = await import('./ExpandableTable');
const { default: TruncatedLink } = await import('./TruncatedLink');
const { TooltipProvider } = await import('@radix-ui/react-tooltip');
const { spring } = await import('../lib/motion');

const ROWS = [
    { id: 1, ref: 'CMP-7K2Q9D', title: 'Second delivery van for the bakery', amount: '120000.00', url: '/admin/campaigns/1' },
    { id: 2, ref: 'CMP-3HX8WA', title: 'Bakery oven', amount: '30000.00', url: '/admin/campaigns/2' },
    { id: 3, ref: 'CMP-9QW2RT', title: 'Cold room', amount: '75000.00', url: '/admin/campaigns/3' },
];
const COLUMNS = [
    { key: 'phone', label: 'Campaign', show: 'phone', grow: true, sortable: true, sortKey: 'title', render: (row) => <CellStack secondary={row.ref}>{row.title}</CellStack> },
    { key: 'ref', label: 'Ref', show: 'wide', sortable: true },
    { key: 'title', label: 'Title', show: 'wide', grow: true, render: (row) => <TruncatedLink href={row.url}>{row.title}</TruncatedLink> },
    { key: 'borrower', label: 'Borrower', show: 'wider', render: () => <CellNote note="SME">Aishath Nuha</CellNote> },
    { key: 'amount', label: 'Amount', align: 'right', mono: true },
];
const DETAILS = (row) => ({
    items: [
        { label: 'Borrower', value: 'Aishath Nuha', hideFrom: 'wider' },
        { label: 'Tenure', value: '12 months', mono: true },
    ],
    action: <a href={row.url}>Open review</a>,
});

const render = (props = {}) =>
    renderToStaticMarkup(
        <TooltipProvider>
            <ExpandableTable columns={COLUMNS} rows={ROWS} details={DETAILS} caption="Live campaigns" {...props} />
        </TooltipProvider>,
    );

/** One data row's markup (from its <tr data-row> to the next row). */
const rowOf = (html, n) => html.split('<tr class="group')[n];

beforeEach(() => {
    vi.stubGlobal('window', {
        location: { pathname: '/admin/campaigns', search: '' },
        getSelection: () => null,
        addEventListener: () => {},
        removeEventListener: () => {},
        matchMedia: () => ({ matches: false, addEventListener: () => {}, removeEventListener: () => {} }),
    });
});

describe('ExpandableTable (PB-68)', () => {
    it('TC-68-J15 gives each row a real expand button with aria-expanded and aria-controls naming its hidden panel', () => {
        const html = render();
        const buttons = [...html.matchAll(/<button type="button" aria-expanded="false" aria-controls="([^"]+)" aria-label="Show details for ([^"]+)"/g)];
        expect(buttons).toHaveLength(3);
        expect(buttons[1][2]).toBe('Bakery oven');
        for (const [, id] of buttons) {
            expect(html).toMatch(new RegExp(`<tr id="${id}" hidden=""`));
        }
    });

    it('TC-68-J16 an open row says so, and its panel shows the details grid and the action', () => {
        const html = render({ defaultExpanded: [2] });
        expect(html).toContain('aria-expanded="true"');
        expect(html).toContain('aria-label="Hide details for Bakery oven"');
        const panel = html.match(/<tr id="[^"]+"(?! hidden)[^>]*data-panel="true">(.*?)<\/tr>/s)[1];
        expect(panel).toContain('<dt class="text-small text-ink-muted">Tenure</dt>');
        expect(panel).toContain('tabular-nums');
        expect(panel).toContain('<a href="/admin/campaigns/2">Open review</a>');
        // Only one panel is open; the other two stay hidden.
        expect(html.match(/<tr id="[^"]+" hidden=""/g)).toHaveLength(2);
    });

    it('TC-68-J17 in each row the title link comes before the expand button in keyboard order', () => {
        const row = rowOf(render(), 1);
        expect(row.indexOf('<a href="/admin/campaigns/1"')).toBeGreaterThan(-1);
        expect(row.indexOf('<a href="/admin/campaigns/1"')).toBeLessThan(row.indexOf('aria-expanded'));
    });

    it('TC-68-J18 offers Expand all and Collapse all above the table, disabled when they would do nothing', () => {
        const closed = render();
        expect(closed).toMatch(/<button[^>]*>.*?Expand all/s);
        expect(closed).toMatch(/<button[^>]*disabled=""[^>]*>.*?Collapse all/s);
        const allOpen = render({ defaultExpanded: [1, 2, 3] });
        expect(allOpen).toMatch(/<button[^>]*disabled=""[^>]*>.*?Expand all/s);
        expect(allOpen.indexOf('Expand all')).toBeLessThan(allOpen.indexOf('<table'));
    });

    it('TC-68-J19 keeps the alternating shading per record, so an open panel never shifts it', () => {
        for (const html of [render(), render({ defaultExpanded: [1] })]) {
            expect(rowOf(html, 1)).not.toContain('bg-surface-stripe');
            expect(rowOf(html, 2)).toContain('bg-surface-stripe');
            expect(rowOf(html, 3)).not.toContain('bg-surface-stripe');
        }
    });

    it('TC-68-J20 phone columns go at 640 px of list, wide ones come from 640 and wider ones from 896, never stacked cards', () => {
        const html = render();
        expect(html).toMatch(/<th scope="col" data-show="phone"[^>]*class="[^"]*@list:hidden/);
        expect(html).toMatch(/<th scope="col" data-show="wide"[^>]*class="[^"]*hidden @list:table-cell/);
        expect(html).toMatch(/<th scope="col" data-show="wider"[^>]*class="[^"]*hidden @list-full:table-cell/);
        expect(html).not.toContain('<ul');
        expect(html).not.toContain('<dl class="space-y-2">');
    });

    it('TC-68-J21 a detail that is also a column leaves the panel once that column shows', () => {
        const html = render({ defaultExpanded: [1] });
        expect(html).toMatch(/<div class="min-w-0 @list-full:hidden"><dt[^>]*>Borrower<\/dt>/);
        expect(html).toMatch(/<div class="min-w-0"><dt[^>]*>Tenure<\/dt>/);
    });

    it('TC-68-J22 expandOn="narrow" hides the chevron, its column and the panels at full width', () => {
        const html = render({ expandOn: 'narrow', defaultExpanded: [1] });
        expect(html).toMatch(/<th scope="col" class="[^"]*@list-full:hidden/);
        expect(html).toMatch(/<tr id="[^"]+" class="@list-full:hidden" data-panel="true">/);
        expect(html).toMatch(/<div class="flex flex-wrap justify-end gap-2 @list-full:hidden">/);
    });

    it('TC-68-J23 without details there is no expand column, button or toolbar', () => {
        const html = render({ details: undefined });
        expect(html).not.toContain('aria-expanded');
        expect(html).not.toContain('Expand all');
        expect(html).not.toContain('data-panel');
    });

    it('TC-68-J24 a phone column sorts by its sortKey and carries aria-sort', () => {
        const html = render({ sort: { key: 'title', dir: 'desc' }, onSort: () => {} });
        expect(html).toMatch(/<th scope="col" data-show="phone" aria-sort="descending"[^>]*><button type="button"[^>]*>Campaign/);
        // Title itself is not sortable here, so it has neither.
        expect(html).toMatch(/<th scope="col" data-show="wide" class="[^"]*">Title<\/th>/);
    });

    it('TC-68-J25 the title is one truncating link holding the whole text', () => {
        const html = render();
        expect(html).toMatch(/<a href="\/admin\/campaigns\/1" class="[^"]*block min-w-0 truncate[^"]*"[^>]*>Second delivery van for the bakery<\/a>/);
    });

    it('TC-68-J26 opens on spring.smooth, and instantly with reduced motion', () => {
        expect(panelTransition(false)).toBe(spring.smooth);
        expect(panelTransition(true)).toEqual({ duration: 0 });
    });
});

describe('Expanding rows (PB-68)', () => {
    const click = ({ on = null } = {}) => ({ defaultPrevented: false, target: { closest: (selector) => (on && selector.includes(on) ? {} : null) }, currentTarget: null });

    it('TC-68-J27 more than one row can be open: toggling adds or removes only that row', () => {
        const one = toggled(new Set(), 1);
        const two = toggled(one, 3);
        expect([...two]).toEqual([1, 3]);
        expect([...toggled(two, 1)]).toEqual([3]);
        expect([...one]).toEqual([1]);
    });

    it('TC-68-J28 a click on the row space toggles it; on a link, a button or while selecting text it does not', () => {
        expect(togglesRow(click())).toBe(true);
        for (const on of ['a', 'button', 'input']) {
            expect(togglesRow(click({ on }))).toBe(false);
        }
        window.getSelection = () => ({ toString: () => 'Bakery' });
        expect(togglesRow(click())).toBe(false);
    });
});
