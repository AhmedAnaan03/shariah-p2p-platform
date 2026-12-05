import { renderToStaticMarkup } from 'react-dom/server';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const visit = vi.fn();
const get = vi.fn();
vi.mock('@inertiajs/react', async (original) => ({
    ...(await original()),
    router: { visit: (...args) => visit(...args), get: (...args) => get(...args), on: () => () => {} },
    Link: ({ children, href, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

const { default: Table, openRow } = await import('./Table');
const { default: Pagination } = await import('./Pagination');
const { default: Reference } = await import('./Reference');
const { PER_PAGE, perPageParams, sortParams, tableControls } = await import('../lib/tableQuery');

const ROWS = [
    { id: 1, ref: 'CMP-7K2Q9D', title: 'Second delivery van', url: '/admin/campaigns/1' },
    { id: 2, ref: 'CMP-3HX8WA', title: 'Bakery oven', url: '/admin/campaigns/2' },
];
const COLUMNS = [
    { key: 'ref', label: 'Ref', sortable: true, render: (row) => <Reference value={row.ref} href={row.url} size="sm" /> },
    { key: 'title', label: 'Title', sortable: true },
    { key: 'status', label: 'Status' },
];
const dense = (props = {}) =>
    renderToStaticMarkup(<Table columns={COLUMNS} rows={ROWS} caption="Campaigns" stack="wide" density="compact" stickyHeader rowHref={(row) => row.url} {...props} />);

/** A fake click: what it landed on, and the keys held. */
const click = ({ on = null, meta = false } = {}) => ({
    defaultPrevented: false,
    metaKey: meta,
    ctrlKey: false,
    target: { closest: (selector) => (on && selector.includes(on) ? {} : null) },
});

// The tests run in Node: a small window with the URL, window.open and no text selected.
const open = vi.fn();
beforeEach(() => {
    visit.mockClear();
    get.mockClear();
    open.mockClear();
    vi.stubGlobal('window', {
        location: { pathname: '/admin/campaigns', search: '?search=van&page=3' },
        open,
        getSelection: () => null,
        addEventListener: () => {},
        removeEventListener: () => {},
        matchMedia: () => ({ matches: false, addEventListener: () => {}, removeEventListener: () => {} }),
    });
});

describe('Dense tables (PB-68)', () => {
    it('TC-68-J01 marks the sorted column with aria-sort and gives every sortable header a button', () => {
        const html = dense({ sort: { key: 'title', dir: 'asc' }, onSort: () => {} });
        expect(html).toMatch(/<th[^>]*aria-sort="ascending"[^>]*>\s*<button type="button"[^>]*>Title/);
        expect(html.match(/<th[^>]*aria-sort=/g)).toHaveLength(1);
        // Ref and Title are buttons; Status is not sortable, so it stays plain text.
        expect(html.match(/<th[^>]*><button type="button"/g) ?? []).toHaveLength(2);
        expect(html).toMatch(/<th[^>]*>Status<\/th>/);
    });

    it('TC-68-J02 turns descending into aria-sort="descending"; without onSort there are no buttons', () => {
        expect(dense({ sort: { key: 'ref', dir: 'desc' }, onSort: () => {} })).toMatch(/aria-sort="descending"[^>]*><button type="button"[^>]*>Ref/);
        expect(dense()).not.toContain('<button type="button" class="-mx-1');
    });

    it('TC-68-J03 has a sticky header and no scroll wrapper, so the header can stick', () => {
        const html = dense();
        expect(html).toContain('sticky top-0');
        expect(dense({ stickyHeader: false })).toContain('overflow-x-auto');
        expect(html).not.toContain('overflow-x-auto');
    });

    it('TC-68-J04 gives every row a keyboard-reachable link in its first column, and a stacked list for phones', () => {
        const html = dense();
        for (const row of ROWS) {
            // Twice: in the table and in the stacked list.
            expect(html.match(new RegExp(`<a href="${row.url}"`, 'g'))).toHaveLength(2);
        }
        expect(html).toMatch(/<ul aria-label="Campaigns"/);
        expect(html).toContain('<dt class="text-small text-ink-muted">Title</dt>');
    });

    it('TC-68-J05 a click anywhere on a row opens its record', () => {
        openRow(click(), '/admin/campaigns/1');
        expect(visit).toHaveBeenCalledWith('/admin/campaigns/1');
    });

    it('TC-68-J06 a click on the row link, the copy button or a control does not open it twice', () => {
        for (const on of ['a', 'button', 'input']) {
            openRow(click({ on }), '/admin/campaigns/1');
        }
        openRow({ ...click(), defaultPrevented: true }, '/admin/campaigns/1');
        openRow(click(), null);
        // Nor does finishing a text selection (copying a value from the row).
        window.getSelection = () => ({ toString: () => 'Bakery' });
        openRow(click(), '/admin/campaigns/1');
        expect(visit).not.toHaveBeenCalled();
    });

    it('TC-68-J07 Cmd or Ctrl-click opens the record in a new tab', () => {
        openRow(click({ meta: true }), '/admin/campaigns/2');
        expect(open).toHaveBeenCalledWith('/admin/campaigns/2', '_blank', 'noopener');
        expect(visit).not.toHaveBeenCalled();
    });
});

describe('Sort and page-size parameters (PB-68)', () => {
    it('TC-68-J08 a new column sorts ascending, the same column turns round, and the page resets', () => {
        expect(sortParams('?search=van&page=3', 'amount', {})).toEqual({ search: 'van', sort: 'amount', dir: 'asc' });
        expect(sortParams('?sort=amount&dir=asc', 'amount', { sort: 'amount', dir: 'asc' })).toEqual({ sort: 'amount', dir: 'desc' });
        expect(sortParams('?sort=amount&dir=desc', 'amount', { sort: 'amount', dir: 'desc' })).toEqual({ sort: 'amount', dir: 'asc' });
        expect(sortParams('?sort=amount&dir=asc', 'title', { sort: 'amount', dir: 'asc' })).toEqual({ sort: 'title', dir: 'asc' });
    });

    it('TC-68-J09 a page size keeps the filters and starts at page 1', () => {
        expect(PER_PAGE).toEqual([25, 50, 100]);
        expect(perPageParams('?search=van&tab=live&page=4', 50)).toEqual({ search: 'van', tab: 'live', per_page: '50' });
    });

    it('TC-68-J10 the controls reload only the list, its filters and the table state', () => {
        const controls = tableControls({ sort: 'submitted', dir: 'asc', per_page: 25 }, ['campaigns', 'tabs']);
        expect(controls.sort).toEqual({ key: 'submitted', dir: 'asc' });
        controls.onSort('submitted');
        expect(get).toHaveBeenLastCalledWith(
            '/admin/campaigns',
            { search: 'van', sort: 'submitted', dir: 'desc' },
            expect.objectContaining({ only: ['campaigns', 'tabs', 'filters', 'table'], preserveState: true }),
        );
        controls.onPerPage(100);
        expect(get).toHaveBeenLastCalledWith('/admin/campaigns', { search: 'van', per_page: '100' }, expect.anything());
    });
});

describe('Pagination page size (PB-68)', () => {
    const page = (over = {}) => ({ data: [], current_page: 1, last_page: 1, total: 30, from: 1, to: 25, prev_url: null, next_url: null, pages: [], per_page: 25, ...over });

    it('TC-68-J11 offers 25, 50 and 100 rows once there are more than 25', () => {
        const html = renderToStaticMarkup(<Pagination page={page()} onPerPage={() => {}} />);
        expect(html).toContain('Rows per page');
        for (const size of PER_PAGE) {
            expect(html).toContain(`<option value="${size}"`);
        }
    });

    it('TC-68-J12 shows nothing for one short page, and no size choice without onPerPage', () => {
        expect(renderToStaticMarkup(<Pagination page={page({ total: 10, to: 10 })} onPerPage={() => {}} />)).toBe('');
        expect(renderToStaticMarkup(<Pagination page={page()} />)).toBe('');
    });
});

describe('Reference (PB-68)', () => {
    it('TC-68-J13 shows the reference in tabular figures with a named copy button', () => {
        const html = renderToStaticMarkup(<Reference value="PLG-4MZ7QT" />);
        expect(html).toContain('tabular-nums');
        expect(html).toContain('PLG-4MZ7QT');
        expect(html).toContain('aria-label="Copy reference PLG-4MZ7QT"');
    });

    it('TC-68-J14 is a link when given href, and shows nothing for an empty value', () => {
        expect(renderToStaticMarkup(<Reference value="CMP-7K2Q9D" href="/admin/campaigns/1" />)).toMatch(/<a href="\/admin\/campaigns\/1"[^>]*>CMP-7K2Q9D<\/a>/);
        expect(renderToStaticMarkup(<Reference value={null} />)).toBe('');
        expect(renderToStaticMarkup(<Reference value="CMP-7K2Q9D" copy={false} />)).not.toContain('<button');
    });
});
