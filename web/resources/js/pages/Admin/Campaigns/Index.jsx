import { router, usePage } from '@inertiajs/react';
import Card from '../../../components/Card';
import ContractBadge from '../../../components/ContractBadge';
import EmptyState from '../../../components/EmptyState';
import ListFilters from '../../../components/ListFilters';
import Money from '../../../components/Money';
import Pagination from '../../../components/Pagination';
import Reference from '../../../components/Reference';
import RiskGrade from '../../../components/RiskGrade';
import StatusBadge from '../../../components/StatusBadge';
import Table from '../../../components/Table';
import Tabs from '../../../components/Tabs';
import { filterParams } from '../../../lib/filters';
import { formatDate, formatPercent } from '../../../lib/format';
import { withReturn } from '../../../lib/returnUrl';
import { tableControls } from '../../../lib/tableQuery';

const ONLY = ['campaigns', 'tabs'];

const EMPTY = {
    review: ['No requests are waiting for review', 'Requests appear here as soon as a verified borrower submits them.'],
    live: ['No campaigns are live', 'Approved requests appear here until their funding deadline.'],
};

/**
 * Campaigns (PB-15; PB-68 dense table): one tab per status with its count, each a compact,
 * sortable, paginated table whose rows open the campaign's review page. The shared search and
 * filters (PB-54) apply to every tab; the tab, sort and page size are kept in the URL too, so the
 * review page's back link returns to exactly this view.
 */
export default function AdminCampaignsIndex({ campaigns, tabs, filters, table, filterOptions }) {
    const { url } = usePage();
    const tab = filters.tab ?? 'review';
    const filtered = Object.keys(filters).some((key) => key !== 'tab');
    const controls = tableControls(table, ONLY);
    const open = (row) => withReturn(row.url, url);

    function changeTab(value) {
        // A new tab starts from its own default order.
        const params = filterParams(window.location.search, { tab: value === 'review' ? '' : value, sort: '', dir: '' });
        router.get(window.location.pathname, params, { only: [...ONLY, 'filters', 'table'], preserveState: true, preserveScroll: true, replace: true });
    }

    const columns = [
        { key: 'ref', label: 'Ref', sortable: true, nowrap: true, render: (row) => <Reference value={row.ref} href={open(row)} size="sm" /> },
        { key: 'title', label: 'Title', sortable: true },
        {
            key: 'borrower',
            label: 'Borrower',
            sortable: true,
            render: (row) => (
                <span>
                    {row.borrower_name}
                    <span className="block text-small text-ink-muted">{row.borrower_account}</span>
                </span>
            ),
        },
        { key: 'contract', label: 'Contract', render: (row) => <ContractBadge type={row.contract_type} size="sm" /> },
        { key: 'amount', label: 'Amount', align: 'right', sortable: true, render: (row) => <Money value={row.amount_requested} /> },
        { key: 'raised', label: 'Raised', align: 'right', sortable: true, mono: true, render: (row) => formatPercent(row.raised_percent) },
        {
            key: 'grade',
            label: 'Grade',
            sortable: true,
            render: (row) => (row.grade ? <RiskGrade grade={row.grade} size="sm" /> : <span className="text-small text-ink-muted">Not scored</span>),
        },
        { key: 'tenure', label: 'Tenure', align: 'right', sortable: true, mono: true, render: (row) => `${row.tenure_months} mo` },
        { key: 'status', label: 'Status', render: (row) => <StatusBadge status={row.badge_status} size="sm" /> },
        tab === 'review'
            ? { key: 'submitted', label: 'Submitted', sortable: true, mono: true, render: (row) => formatDate(row.submitted_at) }
            : { key: 'deadline', label: 'Deadline', sortable: true, mono: true, render: (row) => row.funding_deadline_label ?? '—' },
    ];

    const [emptyTitle, emptyText] = EMPTY[tab] ?? ['No campaigns here', 'Campaigns with this status appear here.'];

    return (
        <Card>
            <div className="mb-5">
                <ListFilters
                    filters={filters}
                    only={ONLY}
                    searchLabel="Search campaigns"
                    searchPlaceholder="Reference, title or borrower name"
                    resultCount={campaigns.total}
                    resultNoun={['campaign', 'campaigns']}
                    fields={[
                        { name: 'contract', label: 'Contract', allLabel: 'All contracts', options: filterOptions.contract },
                        { name: 'purpose', label: 'Purpose', allLabel: 'All purposes', options: filterOptions.purpose },
                    ]}
                />
            </div>
            <Tabs aria-label="Campaigns by status" defaultValue={tab} onChange={changeTab} tabs={tabs}>
                {() =>
                    campaigns.data.length === 0 ? (
                        filtered ? (
                            <EmptyState kind="search" title="No campaigns match these filters">
                                Try other words, or clear the filters.
                            </EmptyState>
                        ) : (
                            <EmptyState kind="campaigns" title={emptyTitle}>
                                {emptyText}
                            </EmptyState>
                        )
                    ) : (
                        <div className="space-y-4">
                            <Table
                                columns={columns}
                                rows={campaigns.data}
                                caption={`${tabs.find((t) => t.value === tab)?.label ?? ''} campaigns`}
                                stack="wide"
                                density="compact"
                                stickyHeader
                                sort={controls.sort}
                                onSort={controls.onSort}
                                rowHref={open}
                            />
                            <Pagination page={campaigns} only={ONLY} noun={['campaign', 'campaigns']} onPerPage={controls.onPerPage} />
                        </div>
                    )
                }
            </Tabs>
        </Card>
    );
}

AdminCampaignsIndex.layout = {
    title: 'Campaigns',
    description: 'Every campaign by status. Approve, reject or suspend them so only suitable ones reach investors.',
};
