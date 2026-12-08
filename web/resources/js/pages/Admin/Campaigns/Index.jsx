import { router, usePage } from '@inertiajs/react';
import Alert from '../../../components/Alert';
import Button from '../../../components/Button';
import Card from '../../../components/Card';
import ContractBadge from '../../../components/ContractBadge';
import CreditReportBadge from '../../../components/CreditReportBadge';
import EmptyState from '../../../components/EmptyState';
import ExpandableTable, { CellNote, CellStack } from '../../../components/ExpandableTable';
import ListFilters from '../../../components/ListFilters';
import Money from '../../../components/Money';
import Pagination from '../../../components/Pagination';
import Reference from '../../../components/Reference';
import RiskGrade from '../../../components/RiskGrade';
import StatusBadge from '../../../components/StatusBadge';
import Tabs from '../../../components/Tabs';
import TruncatedLink from '../../../components/TruncatedLink';
import { filterParams } from '../../../lib/filters';
import { formatDate, formatPercent } from '../../../lib/format';
import { withReturn } from '../../../lib/returnUrl';
import { tableControls } from '../../../lib/tableQuery';

const ONLY = ['campaigns', 'tabs'];

const EMPTY = {
    review: ['No requests are waiting for review', 'Requests appear here as soon as a verified borrower submits them.'],
    live: ['No campaigns are live', 'Approved requests appear here until their funding deadline.'],
    funded: ['No campaigns are waiting to be paid out', 'This is normal: a campaign is paid out to the borrower the moment its funding completes, then moves to Repaying.'],
};

/** PB-40: why the Funded tab is nearly always empty. */
export const FUNDED_NOTE = 'A campaign is paid out the moment its funding completes, then moves to Repaying, so this tab only holds one for that instant.';

/**
 * Campaigns (PB-15; PB-68): one tab per status with its count, each a sortable, paginated list of
 * thin rows (ExpandableTable). A row identifies the campaign (ref, title, borrower, contract,
 * amount, status); its other details open underneath (the chevron), and a click on the row or its title opens the review page. The shared search and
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
        // Phones: the title with its reference under it, then the amount with its status.
        {
            key: 'campaign',
            label: 'Campaign',
            show: 'phone',
            grow: true,
            // PB-69: the reference without its copy button (it is in the details), so the row
            // fits a 390 px phone beside the amount and its status.
            growMin: 'narrow',
            fullText: (row) => row.title,
            sortable: true,
            sortKey: 'title',
            render: (row) => (
                <CellStack secondary={<Reference value={row.ref} size="sm" copy={false} />}>
                    <TruncatedLink href={open(row)}>{row.title}</TruncatedLink>
                </CellStack>
            ),
        },
        { key: 'ref', label: 'Ref', show: 'wide', sortable: true, render: (row) => <Reference value={row.ref} size="sm" /> },
        { key: 'title', label: 'Title', show: 'wide', grow: true,
            fullText: (row) => row.title, sortable: true, render: (row) => <TruncatedLink href={open(row)}>{row.title}</TruncatedLink> },
        // PB-69: each tier holds no more than fits it. From 896 px of list the credit report shows,
        // from 1120 px the borrower, from 1344 px the contract; until then they are in the details.
        { key: 'borrower', label: 'Borrower', show: 'roomy', truncate: true, fullText: (row) => row.borrower_name, sortable: true, render: (row) => <Borrower row={row} /> },
        { key: 'contract', label: 'Contract', show: 'widest', nowrap: true, render: (row) => <Contract row={row} /> },
        { key: 'amount', label: 'Amount', show: 'wide', align: 'right', sortable: true, render: (row) => <Money value={row.amount_requested} /> },
        { key: 'status', label: 'Status', show: 'wide', render: (row) => <StatusBadge status={row.badge_status} size="sm" /> },
        // PB-69: the checks on the credit report the request was submitted with.
        { key: 'credit_report', label: 'Credit report', show: 'wider', nowrap: true, sortable: true, render: (row) => <CreditReportBadge report={row.credit_report} /> },
        {
            key: 'figure',
            label: 'Amount',
            show: 'phone',
            align: 'right',
            sortable: true,
            sortKey: 'amount',
            render: (row) => (
                <CellStack align="right" secondary={<StatusBadge status={row.badge_status} size="sm" />}>
                    <Money value={row.amount_requested} />
                </CellStack>
            ),
        },
    ];

    const details = (row) => ({
        notice: row.compliance_warning && (
            <Alert tone="warning" role="note" title="New pledges are blocked">
                {row.compliance_warning}
            </Alert>
        ),
        items: [
            { label: 'Reference', value: <Reference value={row.ref} size="sm" />, hideFrom: 'wide' },
            { label: 'Borrower', value: <Borrower row={row} />, hideFrom: 'roomy' },
            { label: 'Contract', value: <ContractBadge type={row.contract_type} size="sm" />, hideFrom: 'widest' },
            { label: 'Raised', value: formatPercent(row.raised_percent), mono: true },
            { label: 'Grade', value: row.grade ? <RiskGrade grade={row.grade} size="sm" /> : 'Not scored' },
            { label: 'Credit report', value: <CreditReportBadge report={row.credit_report} />, hideFrom: 'wider' },
            { label: 'Tenure', value: `${row.tenure_months} months`, mono: true },
            { label: 'Submitted', value: row.submitted_at ? formatDate(row.submitted_at) : '—', mono: true },
            { label: 'Funding deadline', value: row.funding_deadline_label ?? '—', mono: true },
            { label: 'Shariah rules', value: rulesLabel(row) },
        ],
        action: (
            <Button href={open(row)} size="sm" variant="secondary" iconRight="arrow-right">
                Open review<span className="sr-only">: {row.title}</span>
            </Button>
        ),
    });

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
                        { name: 'credit_report', label: 'Credit report', allLabel: 'Any credit report', options: filterOptions.credit_report },
                    ]}
                />
            </div>
            <Tabs aria-label="Campaigns by status" defaultValue={tab} onChange={changeTab} tabs={tabs}>
                {() => (
                    <div className="space-y-4">
                        {tab === 'funded' && (
                            <Alert tone="info" role="note">
                                {FUNDED_NOTE}
                            </Alert>
                        )}
                        {campaigns.data.length === 0 ? (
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
                                <ExpandableTable
                                    columns={columns}
                                    rows={campaigns.data}
                                    details={details}
                                    rowHref={open}
                                    caption={`${tabs.find((t) => t.value === tab)?.label ?? ''} campaigns`}
                                    stickyHeader
                                    sort={controls.sort}
                                    onSort={controls.onSort}
                                />
                                <Pagination page={campaigns} only={ONLY} noun={['campaign', 'campaigns']} onPerPage={controls.onPerPage} />
                            </div>
                        )}
                    </div>
                )}
            </Tabs>
        </Card>
    );
}

/** The borrower's name with their account type as a small label. */
function Borrower({ row }) {
    return <CellNote note={row.borrower_account}>{row.borrower_name}</CellNote>;
}

/** The contract's badge, which brings the one Shariah badge for a Murabahah or Mudarabah. */
function Contract({ row }) {
    return <ContractBadge type={row.contract_type} size="sm" compact="auto" />;
}

/** The PB-32 rules version a Shariah request was checked against. */
function rulesLabel(row) {
    if (!row.is_shariah) return 'Not a Shariah contract';
    return row.rules_version ? `Version ${row.rules_version}` : 'Before versioned rules';
}

AdminCampaignsIndex.layout = {
    title: 'Campaigns',
    description: 'Every campaign by status. Approve, reject or suspend them so only suitable ones reach investors.',
};
