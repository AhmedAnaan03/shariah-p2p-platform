import { usePage } from '@inertiajs/react';
import Button from '../../../components/Button';
import Card from '../../../components/Card';
import EmptyState from '../../../components/EmptyState';
import ExpandableTable, { CellStack } from '../../../components/ExpandableTable';
import ListFilters from '../../../components/ListFilters';
import Money from '../../../components/Money';
import Pagination from '../../../components/Pagination';
import Reference from '../../../components/Reference';
import StatusBadge from '../../../components/StatusBadge';
import TruncatedLink from '../../../components/TruncatedLink';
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
        {
            key: 'report',
            label: 'Report',
            show: 'phone',
            grow: true,
            // PB-69: the reference without its copy button (it is in the details), so the row fits a phone.
            growMin: 'narrow',
            fullText: (row) => row.campaignTitle,
            sortable: true,
            sortKey: 'campaign',
            render: (row) => (
                <CellStack secondary={<Reference value={row.ref} size="sm" copy={false} />}>
                    <TruncatedLink href={open(row)}>{`${row.campaignTitle}: ${row.periodLabel}`}</TruncatedLink>
                </CellStack>
            ),
        },
        { key: 'ref', label: 'Ref', show: 'wide', sortable: true, render: (row) => <Reference value={row.ref} size="sm" /> },
        { key: 'campaign', label: 'Campaign', show: 'wide', grow: true,
            fullText: (row) => row.campaignTitle, sortable: true, render: (row) => <TruncatedLink href={open(row)}>{row.campaignTitle}</TruncatedLink> },
        { key: 'business', label: 'Business', show: 'wider', truncate: true, fullText: (row) => row.business },
        { key: 'period', label: 'Period', show: 'wide', sortable: true, nowrap: true, render: (row) => row.periodLabel },
        { key: 'submitted', label: 'Submitted', show: 'wider', sortable: true, mono: true, render: (row) => row.submittedLabel },
        { key: 'status', label: 'Status', sortable: true, nowrap: true, render: (row) => <ReportStatus row={row} /> },
    ];

    const details = (row) => ({
        items: [
            { label: 'Reference', value: <Reference value={row.ref} size="sm" />, hideFrom: 'wide' },
            { label: 'Business', value: row.business, hideFrom: 'wider' },
            { label: 'Campaign reference', value: <Reference value={row.campaignRef} size="sm" /> },
            { label: 'Planned date', value: row.plannedDateLabel, mono: true },
            { label: 'Submitted', value: row.submittedLabel, mono: true, hideFrom: 'wider' },
            { label: 'Result', value: `${row.resultLabel}: ${formatMoney(row.result)}`, mono: true },
            { label: 'Capital returned', value: <Money value={row.capitalReturned} /> },
            ...(row.causeLabel ? [{ label: 'Cause of the loss', value: row.causeLabel }] : []),
            ...(row.reviewedLabel ? [{ label: 'Decided', value: row.reviewedLabel, mono: true }] : []),
        ],
        action: (
            <Button href={open(row)} size="sm" variant="secondary" iconRight="arrow-right">
                {row.status === 'submitted' ? 'Open review' : 'Open report'}
                <span className="sr-only">
                    : {row.campaignTitle}, {row.periodLabel}
                </span>
            </Button>
        ),
    });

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
                    <ExpandableTable
                        columns={columns}
                        rows={reports.data}
                        details={details}
                        rowHref={open}
                        rowLabel={(row) => `${row.campaignTitle}, ${row.periodLabel}`}
                        caption="Business reports"
                        stickyHeader
                        sort={controls.sort}
                        onSort={controls.onSort}
                    />
                    <Pagination page={reports} only={ONLY} noun={['report', 'reports']} onPerPage={controls.onPerPage} />
                </div>
            )}
        </Card>
    );
}

function ReportStatus({ row }) {
    return (
        <StatusBadge status={row.status} size="sm">
            {row.statusLabel}
        </StatusBadge>
    );
}

AdminReportsIndex.layout = {
    title: 'Business reports',
    description: 'Approve or reject each Mudarabah period report, and decide the cause of any loss.',
};
