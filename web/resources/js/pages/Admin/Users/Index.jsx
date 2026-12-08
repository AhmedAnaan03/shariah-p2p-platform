import { usePage } from '@inertiajs/react';
import Badge from '../../../components/Badge';
import Button from '../../../components/Button';
import Card from '../../../components/Card';
import EmptyState from '../../../components/EmptyState';
import ExpandableTable, { CellStack } from '../../../components/ExpandableTable';
import ListFilters from '../../../components/ListFilters';
import Pagination from '../../../components/Pagination';
import Reference from '../../../components/Reference';
import RoleBadge from '../../../components/RoleBadge';
import StatusBadge from '../../../components/StatusBadge';
import TruncatedLink from '../../../components/TruncatedLink';
import { formatDate } from '../../../lib/format';
import { withReturn } from '../../../lib/returnUrl';
import { tableControls } from '../../../lib/tableQuery';

const ONLY = ['users'];

/**
 * PB-43: every account, newest first, in thin rows (PB-68) with the shared search-and-filter bar
 * (PB-54). A row identifies the account (reference, name, account type, status, registered); the
 * chevron opens its email, business, sides and review dates; a click on the row opens the account.
 */
export default function UsersIndex({ users, filters, filterOptions, table }) {
    const { url } = usePage();
    const controls = tableControls(table, ONLY);
    const open = (row) => withReturn(row.url, url);
    // PB-69: an account restricted because its date of birth is under 18 is flagged in the row.
    const status = (row) => (
        <span className="inline-flex flex-wrap items-center gap-1.5">
            <StatusBadge status={row.status} size="sm">
                {row.status_label}
            </StatusBadge>
            {row.age_restricted_at && (
                <Badge tone="danger" size="sm">
                    Under 18
                </Badge>
            )}
        </span>
    );

    const columns = [
        {
            key: 'account',
            label: 'Account',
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
        { key: 'account_type', label: 'Type', show: 'wide', sortable: true, sortKey: 'account', render: (row) => <RoleBadge role={row.account_type} size="sm" /> },
        { key: 'status', label: 'Status', show: 'wide', sortable: true, render: status },
        { key: 'registered', label: 'Registered', show: 'wider', sortable: true, mono: true, render: (row) => formatDate(row.registered_at) },
    ];

    const details = (row) => ({
        items: [
            { label: 'Reference', value: <Reference value={row.ref} size="sm" />, hideFrom: 'wide' },
            { label: 'Email', value: row.email },
            { label: 'Type', value: <RoleBadge role={row.account_type} size="sm" />, hideFrom: 'wide' },
            { label: 'Status', value: status(row), hideFrom: 'wide' },
            { label: 'Business', value: row.business_name ?? '—' },
            { label: 'Switched on', value: row.sides.length ? row.sides.join(' and ') : 'Neither yet' },
            { label: 'Registered', value: formatDate(row.registered_at), mono: true, hideFrom: 'wider' },
            { label: 'KYC last reviewed', value: row.kyc_reviewed_at ? formatDate(row.kyc_reviewed_at) : '—', mono: true },
            ...(row.suspended_at ? [{ label: 'Suspended on', value: formatDate(row.suspended_at), mono: true }] : []),
            ...(row.age_restricted_at ? [{ label: 'Restricted: under 18', value: formatDate(row.age_restricted_at), mono: true }] : []),
        ],
        action: (
            <Button href={open(row)} size="sm" variant="secondary" iconRight="arrow-right">
                Open account<span className="sr-only">: {row.name}</span>
            </Button>
        ),
    });

    return (
        <Card title="Accounts">
            <div className="mb-5">
                <ListFilters
                    filters={filters}
                    only={ONLY}
                    searchLabel="Search by reference, name, email or business"
                    searchPlaceholder="USR-…, Aishath or aishath@example.com"
                    fields={[
                        { name: 'type', label: 'Type', allLabel: 'All types', options: filterOptions.type },
                        { name: 'status', label: 'Status', allLabel: 'All statuses', options: filterOptions.status },
                    ]}
                    resultCount={users.total}
                    resultNoun={['account', 'accounts']}
                />
            </div>
            {users.data.length === 0 ? (
                <EmptyState kind="search" title="No accounts match these filters">
                    Try other words, or clear the filters to see every account.
                </EmptyState>
            ) : (
                <div className="space-y-4">
                    <ExpandableTable
                        columns={columns}
                        rows={users.data}
                        details={details}
                        rowHref={open}
                        rowLabel={(row) => row.name}
                        caption="Accounts"
                        stickyHeader
                        sort={controls.sort}
                        onSort={controls.onSort}
                    />
                    <Pagination page={users} only={ONLY} noun={['account', 'accounts']} onPerPage={controls.onPerPage} />
                </div>
            )}
        </Card>
    );
}

UsersIndex.layout = {
    title: 'Users',
    description: 'Every account on the platform. Open one to see its details and legal acceptances, or to suspend, reinstate or close it.',
};
