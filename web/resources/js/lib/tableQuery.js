import { router } from '@inertiajs/react';
import { PAGE_PARAM } from './filters';

/**
 * Sorting and page size for a dense table (PB-68; the server half is App\Support\TableQuery).
 * Both live in the URL next to the filters, and a change is a partial reload of the list's props
 * that starts again at page 1.
 *
 *   sortParams('?search=van&sort=amount&dir=asc', 'amount', { sort: 'amount', dir: 'asc' })
 *     → { search: 'van', sort: 'amount', dir: 'desc' }        (the same column turns the order round)
 *   sortParams('?sort=amount&dir=asc', 'title', ...)  → { sort: 'title', dir: 'asc' }   (a new column starts ascending)
 */
export const PER_PAGE = [25, 50, 100];

export function sortParams(currentQuery, key, current = {}) {
    const params = Object.fromEntries(new URLSearchParams(currentQuery));
    delete params[PAGE_PARAM];
    params.sort = key;
    params.dir = current.sort === key && current.dir === 'asc' ? 'desc' : 'asc';

    return params;
}

export function perPageParams(currentQuery, perPage) {
    const params = Object.fromEntries(new URLSearchParams(currentQuery));
    delete params[PAGE_PARAM];
    params.per_page = String(perPage);

    return params;
}

/** The page's reload for a new sort or page size: only the list's props, keeping scroll and focus. */
export function reloadTable(params, only = []) {
    router.get(window.location.pathname, params, {
        only: [...only, 'filters', 'table'],
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

/**
 * For a page: `sort` and `onSort` to give the Table, `onPerPage` to give Pagination.
 *
 *   const table = tableControls(tableProp, ['campaigns']);
 *   <Table sort={table.sort} onSort={table.onSort} ... />   <Pagination ... onPerPage={table.onPerPage} />
 */
export function tableControls(table, only = []) {
    return {
        sort: table ? { key: table.sort, dir: table.dir } : undefined,
        onSort: (key) => reloadTable(sortParams(window.location.search, key, table ?? {}), only),
        perPage: table?.per_page,
        onPerPage: (perPage) => reloadTable(perPageParams(window.location.search, perPage), only),
    };
}
