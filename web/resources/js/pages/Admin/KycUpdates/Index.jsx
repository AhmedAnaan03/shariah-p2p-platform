import { usePage, usePoll } from '@inertiajs/react';
import Badge from '../../../components/Badge';
import Card from '../../../components/Card';
import EmptyState from '../../../components/EmptyState';
import ListFilters from '../../../components/ListFilters';
import Pagination from '../../../components/Pagination';
import Reference from '../../../components/Reference';
import RoleBadge from '../../../components/RoleBadge';
import Table from '../../../components/Table';
import { formatDate } from '../../../lib/format';
import { withReturn } from '../../../lib/returnUrl';
import { tableControls } from '../../../lib/tableQuery';

const ONLY = ['updates', 'hasAny'];

/**
 * The KYC update queue (PB-62): verified users' changes to their details and documents, and
 * SMEs' quarterly confirmations with new bank statements, oldest first, with the shared
 * search-and-filter bar (PB-54). Refreshes itself every 30 s like the verification queue.
 * PB-68: a dense, sortable, paginated table; each row opens the update's review.
 */
/** A financing application stands out: approving it switches borrowing on (ACCOUNTS-1). */
const KIND_TONES = { update: 'info', confirmation: 'neutral', financing: 'warning' };

export default function KycUpdatesIndex({ updates, hasAny, filters, filterOptions, table }) {
    usePoll(30000, { only: ONLY });
    const { url } = usePage();
    const controls = tableControls(table, ONLY);
    const open = (row) => withReturn(row.url, url);

    const columns = [
        { key: 'ref', label: 'Ref', sortable: true, nowrap: true, render: (row) => <Reference value={row.ref} href={open(row)} size="sm" /> },
        { key: 'name', label: 'Name', sortable: true },
        { key: 'account', label: 'Account', sortable: true, render: (row) => <RoleBadge role={row.account_type} size="sm" /> },
        {
            key: 'kind',
            label: 'Type',
            sortable: true,
            render: (row) => (
                <Badge size="sm" tone={KIND_TONES[row.kind]}>
                    {row.kind_label}
                </Badge>
            ),
        },
        { key: 'summary', label: 'What changed' },
        { key: 'submitted', label: 'Sent', sortable: true, mono: true, render: (row) => formatDate(row.submitted_at) },
    ];

    return (
        <Card title="Waiting for review">
            {hasAny && (
                <div className="mb-5">
                    <ListFilters
                        filters={filters}
                        only={ONLY}
                        searchLabel="Search by reference, name or email"
                        searchPlaceholder="KYC-…, Aishath or aishath@example.com"
                        fields={[
                            { name: 'type', label: 'Account', allLabel: 'All accounts', options: filterOptions.type },
                            { name: 'kind', label: 'Type', allLabel: 'All types', options: filterOptions.kind },
                        ]}
                        resultCount={updates.total}
                        resultNoun={['update', 'updates']}
                    />
                </div>
            )}
            {!hasAny ? (
                <EmptyState kind="queue" title="No KYC updates are waiting">
                    Verified users’ changes to their details appear here. Until one is approved, their verified details stay in force.
                </EmptyState>
            ) : updates.data.length === 0 ? (
                <EmptyState kind="search" title="No updates match these filters">
                    Try other words, or clear the filters to see the whole queue.
                </EmptyState>
            ) : (
                <div className="space-y-4">
                    <Table
                        columns={columns}
                        rows={updates.data}
                        caption="KYC updates waiting for review"
                        stack="wide"
                        density="compact"
                        stickyHeader
                        sort={controls.sort}
                        onSort={controls.onSort}
                        rowHref={open}
                    />
                    <Pagination page={updates} only={ONLY} noun={['update', 'updates']} onPerPage={controls.onPerPage} />
                </div>
            )}
        </Card>
    );
}

KycUpdatesIndex.layout = {
    title: 'KYC updates',
    description: 'Check each change against its documents, then approve or reject it. Until then the verified details stay in force.',
};
