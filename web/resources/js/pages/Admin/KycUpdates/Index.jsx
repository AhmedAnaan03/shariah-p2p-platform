import { usePage, usePoll } from '@inertiajs/react';
import Badge from '../../../components/Badge';
import Button from '../../../components/Button';
import Card from '../../../components/Card';
import CreditReportBadge from '../../../components/CreditReportBadge';
import EmptyState from '../../../components/EmptyState';
import ExpandableTable, { CellStack } from '../../../components/ExpandableTable';
import ListFilters from '../../../components/ListFilters';
import Pagination from '../../../components/Pagination';
import Reference from '../../../components/Reference';
import RoleBadge from '../../../components/RoleBadge';
import TruncatedLink from '../../../components/TruncatedLink';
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
        {
            key: 'update',
            label: 'Update',
            show: 'phone',
            grow: true,
            // PB-69: the reference without its copy button (it is in the details), so the row fits a phone.
            growMin: 'narrow',
            fullText: (row) => row.name,
            sortable: true,
            sortKey: 'name',
            render: (row) => (
                <CellStack secondary={<Reference value={row.ref} size="sm" copy={false} />}>
                    <TruncatedLink href={open(row)}>{row.name}</TruncatedLink>
                </CellStack>
            ),
        },
        { key: 'ref', label: 'Ref', show: 'wide', sortable: true, render: (row) => <Reference value={row.ref} size="sm" /> },
        { key: 'name', label: 'Name', show: 'wide', grow: true,
            fullText: (row) => row.name, sortable: true, render: (row) => <TruncatedLink href={open(row)}>{row.name}</TruncatedLink> },
        {
            key: 'kind',
            label: 'Type',
            sortable: true,
            nowrap: true,
            render: (row) => (
                <Badge size="sm" tone={KIND_TONES[row.kind]}>
                    {row.kind_label}
                </Badge>
            ),
        },
        { key: 'submitted', label: 'Sent', show: 'wider', sortable: true, mono: true, render: (row) => formatDate(row.submitted_at) },
        // PB-69: the checks on a credit report sent with the update; a dash when none was.
        { key: 'credit_report', label: 'Credit report', show: 'wide', sortable: true, render: (row) => (row.credit_report ? <CreditReportBadge report={row.credit_report} /> : '—') },
    ];

    const details = (row) => ({
        items: [
            { label: 'Reference', value: <Reference value={row.ref} size="sm" />, hideFrom: 'wide' },
            { label: 'Account', value: <RoleBadge role={row.account_type} size="sm" /> },
            { label: 'Account reference', value: <Reference value={row.user_ref} size="sm" /> },
            { label: 'Email', value: row.email },
            { label: 'What changed', value: row.summary },
            { label: 'Sent', value: formatDate(row.submitted_at), mono: true, hideFrom: 'wider' },
            { label: 'Credit report', value: row.credit_report ? <CreditReportBadge report={row.credit_report} /> : 'None sent', hideFrom: 'wide' },
        ],
        action: (
            <Button href={open(row)} size="sm" variant="secondary" iconRight="arrow-right">
                Open review<span className="sr-only">: {row.name}</span>
            </Button>
        ),
    });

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
                            { name: 'credit_report', label: 'Credit report', allLabel: 'Any credit report', options: filterOptions.credit_report },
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
                    <ExpandableTable
                        columns={columns}
                        rows={updates.data}
                        details={details}
                        rowHref={open}
                        rowLabel={(row) => `${row.name}, ${row.kind_label}`}
                        caption="KYC updates waiting for review"
                        stickyHeader
                        sort={controls.sort}
                        onSort={controls.onSort}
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
