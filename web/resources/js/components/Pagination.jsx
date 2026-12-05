import { PER_PAGE } from '../lib/tableQuery';
import Button from './Button';

/**
 * Pages of a long list (PB-16): Previous, the page numbers with gaps ("1 2 3 … 9"), Next, and
 * "Showing 10 to 18 of 23". Every link keeps the list's search and filters (the server builds
 * the URLs) and is an Inertia partial reload of only the list props.
 *
 *   <Pagination page={campaigns} only={['campaigns']} noun={['campaign', 'campaigns']} />
 *
 * `page` is { current_page, last_page, total, from, to, prev_url, next_url, pages: [{ label, url, active }] }.
 * Nothing is shown when everything fits on one page.
 *
 * PB-68: with `onPerPage`, a dense table's page-size choice (25, 50 or 100 rows) sits beside the
 * links, and stays while there are more rows than the smallest size, even on one page.
 */
export default function Pagination({ page, only = [], noun = ['result', 'results'], onPerPage }) {
    const sizeChoice = Boolean(onPerPage) && page?.per_page !== undefined && page.total > PER_PAGE[0];
    if (!page || (page.last_page <= 1 && !sizeChoice)) {
        return null;
    }

    const visit = { only: [...only, 'filters'], preserveState: true };

    return (
        <nav aria-label="Pages" className="flex flex-wrap items-center justify-between gap-3">
            <p className="text-small text-ink-muted">
                Showing <span className="tabular-nums">{page.from}</span> to <span className="tabular-nums">{page.to}</span> of <span className="tabular-nums">{page.total}</span>{' '}
                {page.total === 1 ? noun[0] : noun[1]}
            </p>
            {sizeChoice && <PageSize value={page.per_page} onChange={onPerPage} />}
            {page.last_page > 1 && (
                <ul className="flex flex-wrap items-center gap-1">
                    <li>
                        {page.prev_url ? (
                            <Button href={page.prev_url} variant="secondary" size="sm" iconLeft="caret-left" {...visit}>
                                Previous
                            </Button>
                        ) : (
                            <Button variant="secondary" size="sm" iconLeft="caret-left" disabled>
                                Previous
                            </Button>
                        )}
                    </li>
                    {page.pages.map((link, index) =>
                        link.url === null ? (
                            <li key={`gap-${index}`} aria-hidden="true" className="px-1 text-ink-muted">
                                …
                            </li>
                        ) : (
                            <li key={link.label}>
                                <Button
                                    href={link.url}
                                    variant={link.active ? 'primary' : 'ghost'}
                                    size="sm"
                                    aria-current={link.active ? 'page' : undefined}
                                    aria-label={`Page ${link.label}`}
                                    {...visit}
                                >
                                    <span className="tabular-nums">{link.label}</span>
                                </Button>
                            </li>
                        ),
                    )}
                    <li>
                        {page.next_url ? (
                            <Button href={page.next_url} variant="secondary" size="sm" iconRight="caret-right" {...visit}>
                                Next
                            </Button>
                        ) : (
                            <Button variant="secondary" size="sm" iconRight="caret-right" disabled>
                                Next
                            </Button>
                        )}
                    </li>
                </ul>
            )}
        </nav>
    );
}

/** "Rows per page": a native select, so it works the same on every device and screen reader. */
function PageSize({ value, onChange }) {
    return (
        <label className="flex items-center gap-2 text-small text-ink-muted">
            Rows per page
            <select
                value={value}
                onChange={(event) => onChange(Number(event.target.value))}
                className="h-8 rounded-sm border border-control-border bg-surface px-2 tabular-nums text-small text-ink"
            >
                {PER_PAGE.map((size) => (
                    <option key={size} value={size}>
                        {size}
                    </option>
                ))}
            </select>
        </label>
    );
}
