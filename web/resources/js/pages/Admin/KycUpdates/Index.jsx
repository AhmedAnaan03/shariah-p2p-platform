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
export default function KycUpdatesIndex({ updates, hasAny, filters, filterOptions }) {
    usePoll(30000, { only: ['updates', 'hasAny'] });
    const { url } = usePage();

    const columns = [
        { key: 'name', label: 'Name' },
        { key: 'role', label: 'Role', render: (row) => <RoleBadge role={row.role} size="sm" /> },
        {
            key: 'kind',
            label: 'Type',
            render: (row) => (row.kind === 'confirmation' ? <Badge size="sm">Quarterly confirmation</Badge> : <Badge size="sm" tone="info">Changed details</Badge>),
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
                            { name: 'role', label: 'Role', allLabel: 'All roles', options: filterOptions.role },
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
