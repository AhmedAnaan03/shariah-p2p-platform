import { renderToStaticMarkup } from 'react-dom/server';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const visit = vi.fn();
vi.mock('@inertiajs/react', async (original) => ({
    ...(await original()),
    router: { visit: (...args) => visit(...args), get: () => {}, on: () => () => {} },
    Link: ({ children, href, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

const { default: ExpandableTable, CellNote, CellStack, chevronClick, panelTransition, roundedEnds, rowClick, toggled } = await import('./ExpandableTable');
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
    visit.mockClear();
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

describe('Expanding rows and opening records (PB-68)', () => {
    // A click whose target is inside `on` ('a', 'button', ...), or on the row's own space.
    const click = ({ on = null, meta = false } = {}) => ({
        defaultPrevented: false,
        metaKey: meta,
        ctrlKey: false,
        stopPropagation: vi.fn(),
        target: { closest: (selector) => (on && selector.split(', ').includes(on) ? {} : null) },
    });

    it('TC-68-J27 more than one row can be open: toggling adds or removes only that row', () => {
        const one = toggled(new Set(), 1);
        const two = toggled(one, 3);
        expect([...two]).toEqual([1, 3]);
        expect([...toggled(two, 1)]).toEqual([3]);
        expect([...one]).toEqual([1]);
    });

    it('TC-68-J28 a click anywhere on the row opens its record; not on a link, a button or while selecting text', () => {
        rowClick('/admin/campaigns/1')(click());
        expect(visit).toHaveBeenCalledWith('/admin/campaigns/1');

        visit.mockClear();
        for (const on of ['a', 'button', 'input']) {
            rowClick('/admin/campaigns/1')(click({ on }));
        }
        window.getSelection = () => ({ toString: () => 'Bakery' });
        rowClick('/admin/campaigns/1')(click());
        expect(visit).not.toHaveBeenCalled();
        expect(rowClick(null)).toBeUndefined();
    });

    it('TC-68-J29 the chevron only opens the row: its click stops before the row, which would open the record', () => {
        const event = click({ on: 'button' });
        const toggle = vi.fn();
        chevronClick(event, toggle);
        expect(toggle).toHaveBeenCalledTimes(1);
        expect(event.stopPropagation).toHaveBeenCalledTimes(1);
        // Even if it reached the row, a click from inside a button never opens the record.
        rowClick('/admin/campaigns/1')(event);
        expect(visit).not.toHaveBeenCalled();
    });

    it('TC-68-J30 a row with a record to open is a pointer row; one without (a wallet top-up) is not', () => {
        const html = render({ rowHref: (row) => (row.id === 2 ? null : row.url) });
        expect(rowOf(html, 1)).toMatch(/^ cursor-pointer" data-row="true"/);
        expect(rowOf(html, 2)).toMatch(/^" data-row="true"/);
    });

    it('TC-68-J31 the title takes the room left with a 10rem minimum (7rem on a phone); other cells fit their content on one line', () => {
        const row = rowOf(render(), 1);
        // PB-69: the minimum is on the cell itself, so the browser can't squeeze it below it.
        expect(row).toMatch(/<td class="[^"]*w-full max-w-0 min-w-28 @list:min-w-40[^"]*"/);
        expect(row).toMatch(/<td class="[^"]*@list:hidden w-full max-w-0 min-w-28 (?!@list:min-w)/);
        const fitted = [...row.matchAll(/<td class="([^"]*)"[^>]*><div class="([^"]*)"/g)].filter(([, td, div]) => td.includes('w-px') && div.includes('@list:px-3')); // data cells, not the chevron's
        expect(fitted.length).toBeGreaterThan(0);
        for (const [, , div] of fitted) expect(div).toContain('whitespace-nowrap');
    });

    it('TC-LF-05 on a phone the cells and the chevron take less side padding, so a 390 px row fits', () => {
        const row = rowOf(render(), 1);
        expect(row).toMatch(/<div class="flex min-h-\(--row-thin\) min-w-0 items-center gap-2 px-2 py-1 text-body text-ink @list:px-3/);
        expect(row).toContain('<div class="flex min-h-(--row-thin) items-center justify-center px-0.5 @list:px-2">');
    });

    it('TC-LF-06 an open row\u2019s details are one field a row until the panel is 28rem wide, then 2, 3 and 4 across', () => {
        const panel = render({ defaultExpanded: [2] }).match(/<tr id="[^"]+"(?! hidden)[^>]*data-panel="true">(.*?)<\/tr>/s)[1];
        expect(panel).toContain('<dl class="grid grid-cols-1 gap-x-6 gap-y-3 @md:grid-cols-2 @list:grid-cols-3 @list-full:grid-cols-4">');
    });
});

describe('Text that may not fit (PB-69)', () => {
    const LONG = { id: 9, ref: 'CMP-KHM3AV', title: 'Laptop and course fees for an accounting diploma', borrower: 'Ahmed Shiyam', amount: '36000.00', url: '/admin/campaigns/9' };
    const columns = [
        { key: 'phone', label: 'Campaign', show: 'phone', grow: true, fullText: (row) => row.title, render: (row) => <CellStack secondary={row.ref}>{row.title}</CellStack> },
        { key: 'title', label: 'Title', show: 'wide', grow: true, fullText: (row) => row.title, render: (row) => <TruncatedLink href={row.url}>{row.title}</TruncatedLink> },
        { key: 'borrower', label: 'Borrower', show: 'roomy', truncate: true, fullText: (row) => row.borrower, render: (row) => <CellNote note="Individual">{row.borrower}</CellNote> },
        { key: 'plain', label: 'Note', show: 'widest', truncate: true },
        { key: 'amount', label: 'Amount', align: 'right', mono: true },
    ];
    const html = (props = {}) =>
        renderToStaticMarkup(
            <TooltipProvider>
                <ExpandableTable columns={columns} rows={[{ ...LONG, plain: 'A note that is far too long for its column' }]} details={() => ({ items: [{ label: 'Tenure', value: '24 months' }] })} {...props} />
            </TooltipProvider>,
        );

    it('TC-69-J20 a cell that may truncate carries its whole text as a title, and says it truncates', () => {
        const row = rowOf(html(), 1);
        expect(row).toContain('title="Laptop and course fees for an accounting diploma" data-cell="truncates"');
        expect(row).toContain('title="Ahmed Shiyam" data-cell="truncates"');
        // The link inside keeps its own title, href and focus styles: it is still the row's link.
        expect(row).toMatch(/<a [^>]*href="\/admin\/campaigns\/9"[^>]*title="Laptop and course fees for an accounting diploma"/);
    });

    it('TC-69-J21 the borrower fits its content between 6rem and 12rem; a phone title goes down to 7rem', () => {
        const row = rowOf(html(), 1);
        expect(row).toMatch(/<td class="[^"]*w-px min-w-24 max-w-48[^"]*" title="Ahmed Shiyam"/);
        expect(row).toMatch(/<td class="[^"]*@list:hidden[^"]*min-w-28[^"]*"/);
    });

    it('TC-69-J22 plain text in a truncating column gets the ellipsis itself', () => {
        expect(rowOf(html(), 1)).toContain('<span class="block min-w-0 truncate">A note that is far too long for its column</span>');
    });

    it('TC-69-J23 the whole title comes first in the details, across the row, once', () => {
        const panel = html({ defaultExpanded: [9] }).split('data-panel')[1];
        const titles = panel.match(/Laptop and course fees for an accounting diploma/g) ?? [];
        expect(titles).toHaveLength(1);
        expect(panel.indexOf('>Title<')).toBeLessThan(panel.indexOf('>Borrower<'));
        expect(panel.indexOf('>Borrower<')).toBeLessThan(panel.indexOf('>Tenure<'));
        expect(panel).toMatch(/<div class="min-w-0 col-span-full">\s*<dt[^>]*>Title<\/dt>/);
    });

    it('TC-69-J24 the roomy and widest columns show from 1120 and 1344 px of list, with rounded ends in every band', () => {
        const markup = html();
        expect(markup).toContain('hidden @list-roomy:table-cell');
        expect(markup).toContain('hidden @list-widest:table-cell');
        const ends = roundedEnds(columns, true);
        expect(ends[0]).toContain('@max-list:rounded-l-lg');
        expect(ends[1]).toContain('@list:@max-list-full:rounded-l-lg');
        expect(ends[1]).toContain('@list-widest:rounded-l-lg');
        // The chevron ends the row in every band.
        expect(ends.at(-1)).toContain('@list-roomy:@max-list-widest:rounded-r-lg');
        expect(ends.at(-1)).toContain('@list-widest:rounded-r-lg');
    });
});
