import { usePage, usePoll } from '@inertiajs/react';
import Alert from '../../../components/Alert';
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

const ONLY = ['applicants', 'incompleteCount'];

/**
 * The verification queue (PB-11): pending borrowers and investors who have finished and
 * submitted account setup (PB-53), oldest first, with the shared search-and-filter bar (PB-54).
 *
 * PB-68: a dense, sortable, paginated table; each row opens the account's review.
 *
 * PB-69: a Credit report column (the automatic checks' status), sortable and filterable.
 *
 * The list refreshes itself every 30 s (a partial reload of just these props), so when another
 * administrator decides an account, its row leaves the queue with the 200 ms collapse (PB-51)
 * instead of staying until the page is reloaded.
 */
export default function VerificationsIndex({ applicants, incompleteCount, filters, filterOptions, table }) {
    // The poll reloads the current URL, so it keeps the filters in it.
    usePoll(30000, { only: ONLY });
    const { url } = usePage();
    const filtered = Object.keys(filters).length > 0;
    const controls = tableControls(table, ONLY);
    const open = (row) => withReturn(row.url, url);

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
        { key: 'type', label: 'Type', sortable: true, sortKey: 'account', render: (row) => <RoleBadge role={row.account_type} size="sm" /> },
        { key: 'registered', label: 'Registered', show: 'wider', sortable: true, mono: true, render: (row) => formatDate(row.registered_at) },
        { key: 'documents', label: 'Documents to review', show: 'wider', sortable: true, align: 'right', mono: true, render: (row) => row.documents_count },
        // PB-69: sorted ascending, reports needing manual review come first.
        { key: 'credit_report', label: 'Credit report', show: 'wide', sortable: true, render: (row) => <CreditReportBadge report={row.credit_report} /> },
    ];

    const details = (row) => ({
        items: [
            { label: 'Reference', value: <Reference value={row.ref} size="sm" />, hideFrom: 'wide' },
            { label: 'Email', value: row.email },
            { label: 'Business', value: row.business_name ?? 'Individual: no business' },
            { label: 'Registered', value: formatDate(row.registered_at), mono: true, hideFrom: 'wider' },
            { label: 'Submitted for review', value: row.submitted_at ? formatDate(row.submitted_at) : '—', mono: true },
            { label: 'Documents to review', value: row.documents_count, mono: true, hideFrom: 'wider' },
            { label: 'Credit report', value: <CreditReportBadge report={row.credit_report} />, hideFrom: 'wide' },
        ],
        action: (
            <Button href={open(row)} size="sm" variant="secondary" iconRight="arrow-right">
                Open review<span className="sr-only">: {row.name}</span>
            </Button>
        ),
    });

    return (
        <>
            <Card title="Waiting for verification">
                <div className="mb-5">
                    <ListFilters
                        filters={filters}
                        only={ONLY}
                        searchLabel="Search by reference, name or email"
                        searchPlaceholder="USR-…, Aishath or aishath@example.com"
                        fields={[
                            { name: 'type', label: 'Account', allLabel: 'All accounts', options: filterOptions.type },
                            { name: 'credit_report', label: 'Credit report', allLabel: 'Any credit report', options: filterOptions.credit_report },
                        ]}
                        resultCount={applicants.total}
                        resultNoun={['account', 'accounts']}
                    />
                </div>
                {applicants.data.length === 0 && filtered ? (
                    <EmptyState kind="search" title="No waiting accounts match these filters">
                        Try other words, or clear the filters to see the whole queue.
                    </EmptyState>
                ) : applicants.data.length === 0 ? (
                    <EmptyState kind="queue" title="No accounts are waiting for verification">
                        Accounts appear here once they have finished account setup and submitted it.
                    </EmptyState>
                ) : (
                    <div className="space-y-4">
                        <ExpandableTable
                            columns={columns}
                            rows={applicants.data}
                            details={details}
                            rowHref={open}
                            rowLabel={(row) => row.name}
                            caption="Accounts waiting for verification"
                            stickyHeader
                            sort={controls.sort}
                            onSort={controls.onSort}
                        />
                        <Pagination page={applicants} only={ONLY} noun={['account', 'accounts']} onPerPage={controls.onPerPage} />
                    </div>
                )}
            </Card>

            {incompleteCount > 0 && (
                <Alert tone="info" role="note">
                    {incompleteCount === 1 ? '1 more account is' : `${incompleteCount} more accounts are`} still completing account setup. They will appear here once they have
                    finished and submitted it.
                </Alert>
            )}
        </>
    );
}

VerificationsIndex.layout = {
    title: 'Verification queue',
    description: "Check each account's profile against its documents, then approve or reject it.",
};
