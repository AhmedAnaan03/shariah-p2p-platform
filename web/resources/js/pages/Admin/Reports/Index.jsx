import { usePage } from '@inertiajs/react';
import Card from '../../../components/Card';
import EmptyState from '../../../components/EmptyState';
import ListFilters from '../../../components/ListFilters';
import Money from '../../../components/Money';
import Pagination from '../../../components/Pagination';
import Reference from '../../../components/Reference';
import StatusBadge from '../../../components/StatusBadge';
import Table from '../../../components/Table';
import { formatMoney } from '../../../lib/format';
import { withReturn } from '../../../lib/returnUrl';
import { tableControls } from '../../../lib/tableQuery';

const ONLY = ['reports'];

/**
 * Mudarabah business reports (PB-29): waiting ones first, oldest first, then the decided ones.
 * The shared search-and-filter bar (PB-54) searches the campaign and the business, and filters by
 * status; the review page's back link returns here with the same filters. PB-68: a dense,
 * sortable, paginated table; each row opens the report.
 */
export default function AdminReportsIndex({ reports, hasAny, filters, filterOptions, table }) {
    const { url } = usePage();
    const controls = tableControls(table, ONLY);
    const open = (row) => withReturn(row.url, url);

    const columns = [
        { key: 'ref', label: 'Ref', sortable: true, nowrap: true, render: (row) => <Reference value={row.ref} href={open(row)} size="sm" /> },
        { key: 'campaign', label: 'Campaign', sortable: true, render: (row) => row.campaignTitle },
        { key: 'business', label: 'Business' },
        { key: 'period', label: 'Period', sortable: true, render: (row) => row.periodLabel },
        { key: 'submitted', label: 'Submitted', sortable: true, mono: true, render: (row) => row.submittedLabel },
        { key: 'result', label: 'Result', sortable: true, align: 'right', mono: true, render: (row) => `${row.resultLabel}: ${formatMoney(row.result)}` },
        { key: 'capital', label: 'Capital returned', sortable: true, align: 'right', render: (row) => <Money value={row.capitalReturned} /> },
        {
            key: 'status',
            label: 'Status',
            sortable: true,
            render: (row) => (
                <StatusBadge status={row.status} size="sm">
                    {row.statusLabel}
                </StatusBadge>
            ),
        },
    ];

    return (
        <Card>
            {hasAny && (
                <div className="mb-5">
                    <ListFilters
                        filters={filters}
                        only={ONLY}
                        searchLabel="Search business reports"
                        searchPlaceholder="Reference, campaign or business name"
                        fields={[{ name: 'status', label: 'Status', allLabel: 'All statuses', options: filterOptions.status }]}
                        resultCount={reports.total}
                        resultNoun={['report', 'reports']}
                    />
                </div>
            )}
            {!hasAny ? (
                <EmptyState kind="queue" title="No business reports yet">
                    A Mudarabah business reports each period on its planned capital return date. Its reports appear here for review.
                </EmptyState>
            ) : reports.data.length === 0 ? (
                <EmptyState kind="search" title="No reports match these filters">
                    Try other words, or clear the filters.
                </EmptyState>
            ) : (
                <div className="space-y-4">
                    <Table
                        columns={columns}
                        rows={reports.data}
                        caption="Business reports"
                        stack="wide"
                        density="compact"
                        stickyHeader
                        sort={controls.sort}
                        onSort={controls.onSort}
                        rowHref={open}
                    />
                    <Pagination page={reports} only={ONLY} noun={['report', 'reports']} onPerPage={controls.onPerPage} />
                </div>
            )}
        </Card>
    );
}

AdminReportsIndex.layout = {
    title: 'Business reports',
    description: 'Approve or reject each Mudarabah period report, and decide the cause of any loss.',
};
