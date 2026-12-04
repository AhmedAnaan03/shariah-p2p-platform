import { usePage, usePoll } from '@inertiajs/react';
import Badge from '../../../components/Badge';
import Button from '../../../components/Button';
import Card from '../../../components/Card';
import EmptyState from '../../../components/EmptyState';
import ListFilters from '../../../components/ListFilters';
import RoleBadge from '../../../components/RoleBadge';
import Table from '../../../components/Table';
import { formatDate } from '../../../lib/format';
import { withReturn } from '../../../lib/returnUrl';

/**
 * The KYC update queue (PB-62): verified users' changes to their details and documents, and
 * SMEs' quarterly confirmations with new bank statements, oldest first, with the shared
 * search-and-filter bar (PB-54). Refreshes itself every 30 s like the verification queue.
 */
/** A financing application stands out: approving it switches borrowing on (ACCOUNTS-1). */
const KIND_TONES = { update: 'info', confirmation: 'neutral', financing: 'warning' };

export default function KycUpdatesIndex({ updates, hasAny, filters, filterOptions }) {
    usePoll(30000, { only: ['updates', 'hasAny'] });
    const { url } = usePage();

    const columns = [
        { key: 'name', label: 'Name' },
        { key: 'account_type', label: 'Account', render: (row) => <RoleBadge role={row.account_type} size="sm" /> },
        {
            key: 'kind',
            label: 'Type',
            render: (row) => (
                <Badge size="sm" tone={KIND_TONES[row.kind]}>
                    {row.kind_label}
                </Badge>
            ),
        },
        { key: 'summary', label: 'What changed' },
        { key: 'submitted_at', label: 'Sent', mono: true, render: (row) => formatDate(row.submitted_at) },
        {
            key: 'review',
            label: <span className="sr-only">Actions</span>,
            render: (row) => (
                <Button href={withReturn(row.url, url)} size="sm" variant="secondary" iconRight="arrow-right">
                    Review<span className="sr-only"> {row.name}</span>
                </Button>
            ),
        },
    ];

    return (
        <Card title="Waiting for review">
            {hasAny && (
                <div className="mb-5">
                    <ListFilters
                        filters={filters}
                        only={['updates', 'hasAny']}
                        searchLabel="Search by name or email"
                        searchPlaceholder="Aishath or aishath@example.com"
                        fields={[
                            { name: 'type', label: 'Account', allLabel: 'All accounts', options: filterOptions.type },
                            { name: 'kind', label: 'Type', allLabel: 'All types', options: filterOptions.kind },
                        ]}
                        resultCount={updates.length}
                        resultNoun={['update', 'updates']}
                    />
                </div>
            )}
            {!hasAny ? (
                <EmptyState kind="queue" title="No KYC updates are waiting">
                    Verified users’ changes to their details appear here. Until one is approved, their verified details stay in force.
                </EmptyState>
            ) : updates.length === 0 ? (
                <EmptyState kind="search" title="No updates match these filters">
                    Try other words, or clear the filters to see the whole queue.
                </EmptyState>
            ) : (
                <Table columns={columns} rows={updates} caption="KYC updates waiting for review" stack="wide" />
            )}
        </Card>
    );
}

KycUpdatesIndex.layout = {
    title: 'KYC updates',
    description: 'Check each change against its documents, then approve or reject it. Until then the verified details stay in force.',
};
