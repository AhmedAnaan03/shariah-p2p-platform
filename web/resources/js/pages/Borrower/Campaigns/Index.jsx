import { usePage } from '@inertiajs/react';
import Alert from '../../../components/Alert';
import Button from '../../../components/Button';
import Card from '../../../components/Card';
import ContractBadge from '../../../components/ContractBadge';
import EmptyState from '../../../components/EmptyState';
import ExpandableTable, { CellStack } from '../../../components/ExpandableTable';
import ListFilters from '../../../components/ListFilters';
import Money from '../../../components/Money';
import Reference from '../../../components/Reference';
import ShariahBadge from '../../../components/ShariahBadge';
import StatusBadge from '../../../components/StatusBadge';
import TruncatedLink from '../../../components/TruncatedLink';
import { formatDate } from '../../../lib/format';
import { withReturn } from '../../../lib/returnUrl';
import { usePortal } from '../../../lib/portal';

/**
 * The borrower's financing requests, newest first (PB-13), with the shared search-and-filter bar
 * (PB-54). Only a verified borrower gets the "New request" button; the create page explains why
 * to anyone else.
 */
export default function CampaignsIndex({ campaigns, hasAny, canCreate, filters, filterOptions }) {
    const { url } = usePage();
    const portal = usePortal();
    const newRequest = (
        <Button href="/borrower/campaigns/create" iconLeft="plus">
            New request
        </Button>
    );

    const open = (row) => withReturn(row.url, url);
    const contract = (row) => (
        <span className="flex items-center gap-1.5">
            <ContractBadge type={row.contract_type} size="sm" />
            {row.is_shariah && <ShariahBadge size="sm" />}
        </span>
    );
    const columns = [
        {
            key: 'request',
            label: 'Request',
            show: 'phone',
            grow: true,
            render: (row) => (
                <CellStack secondary={<Reference value={row.ref} size="sm" />}>
                    <TruncatedLink href={open(row)}>{row.title}</TruncatedLink>
                </CellStack>
            ),
        },
        { key: 'ref', label: 'Ref', show: 'wide', render: (row) => <Reference value={row.ref} size="sm" /> },
        { key: 'title', label: 'Request', show: 'wide', grow: true, render: (row) => <TruncatedLink href={open(row)}>{row.title}</TruncatedLink> },
        { key: 'contract', label: 'Contract', show: 'wider', nowrap: true, render: contract },
        { key: 'amount', label: 'Amount', show: 'wide', align: 'right', render: (row) => <Money value={row.amount_requested} /> },
        { key: 'status', label: 'Status', show: 'wide', nowrap: true, render: (row) => <StatusBadge status={row.badge_status} size="sm" /> },
        {
            key: 'figure',
            label: 'Amount',
            show: 'phone',
            align: 'right',
            render: (row) => (
                <CellStack align="right" secondary={<StatusBadge status={row.badge_status} size="sm" />}>
                    <Money value={row.amount_requested} />
                </CellStack>
            ),
        },
    ];
    const details = (row) => ({
        items: [
            { label: 'Contract', value: contract(row), hideFrom: 'wider' },
            { label: 'Purpose', value: row.purpose_label },
            { label: 'Tenure', value: `${row.tenure_months} months`, mono: true },
            { label: 'Submitted', value: row.submitted_at ? formatDate(row.submitted_at) : '—', mono: true },
            { label: 'Funding deadline', value: row.funding_deadline_label ?? '—', mono: true },
        ],
        action: (
            <Button href={open(row)} size="sm" variant="secondary" iconRight="arrow-right">
                Open request<span className="sr-only">: {row.title}</span>
            </Button>
        ),
    });

    return (
        <>
            {!canCreate && (
                <Alert
                    tone="info"
                    role="note"
                    action={
                        <Button href={`/${portal}`} variant="secondary" size="sm">
                            See your verification steps
                        </Button>
                    }
                >
                    Your account must be verified before you can submit a financing request.
                </Alert>
            )}

            <Card title="Your requests" actions={canCreate && hasAny ? newRequest : null}>
                {hasAny && (
                    <div className="mb-5">
                        <ListFilters
                            filters={filters}
                            only={['campaigns']}
                            searchLabel="Search your requests"
                            searchPlaceholder="Reference or request title"
                            fields={[
                                { name: 'status', label: 'Status', allLabel: 'All statuses', options: filterOptions.status },
                                { name: 'contract', label: 'Contract', allLabel: 'All contracts', options: filterOptions.contract },
                            ]}
                            resultCount={campaigns.length}
                            resultNoun={['request', 'requests']}
                        />
                    </div>
                )}
                {!hasAny ? (
                    <EmptyState kind="campaigns" title="No financing requests yet" action={canCreate ? newRequest : null}>
                        Requests you submit appear here with their review status.
                    </EmptyState>
                ) : campaigns.length === 0 ? (
                    <EmptyState kind="search" title="No requests match these filters">
                        Try other words, or clear the filters to see all your requests.
                    </EmptyState>
                ) : (
                    <ExpandableTable columns={columns} rows={campaigns} details={details} caption="Your financing requests" stickyHeader />
                )}
            </Card>
        </>
    );
}

CampaignsIndex.layout = {
    title: 'Financing requests',
    description: 'Raise financing from investors on the platform.',
};
