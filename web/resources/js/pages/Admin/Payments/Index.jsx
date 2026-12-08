import { usePage } from '@inertiajs/react';
import Button from '../../../components/Button';
import Card from '../../../components/Card';
import ContractBadge from '../../../components/ContractBadge';
import EmptyState from '../../../components/EmptyState';
import ExpandableTable, { CellStack } from '../../../components/ExpandableTable';
import ListFilters from '../../../components/ListFilters';
import Money from '../../../components/Money';
import Pagination from '../../../components/Pagination';
import Reference from '../../../components/Reference';
import StatusBadge from '../../../components/StatusBadge';
import TextLink from '../../../components/TextLink';
import TruncatedLink from '../../../components/TruncatedLink';
import { formatDate } from '../../../lib/format';
import { withReturn } from '../../../lib/returnUrl';
import { tableControls } from '../../../lib/tableQuery';

const ONLY = ['payments'];

/**
 * What a row's badge says. A conventional or Murabahah instalment past its date is late (no fee is
 * added); a Mudarabah period is never late, only its report waiting or not yet submitted.
 */
export function kindBadge(row) {
    if (row.kind === 'late') {
        return (
            <StatusBadge status="late" size="sm">
                {row.days === 1 ? '1 day late' : `${row.days} days late`}
            </StatusBadge>
        );
    }

    return row.kind === 'awaiting_review' ? (
        <StatusBadge status="submitted" size="sm">
            Report awaiting review
        </StatusBadge>
    ) : (
        <StatusBadge status="due" size="sm">
            Report not submitted
        </StatusBadge>
    );
}

const isMudarabah = (row) => row.campaign.contract_type === 'mudarabah';

/**
 * PB-40: payments oversight (App\Support\PaymentsOversight). Each row is one instalment or
 * Mudarabah period needing attention, in thin rows (PB-68) with its reference, the shared
 * search-and-filter bar (PB-54) and a CSV export of what the filters show. A row opens the
 * campaign, or the report waiting for review.
 */
export default function PaymentsIndex({ payments, filters, filterOptions, table, hasAny, exportUrl }) {
    const { url } = usePage();
    const controls = tableControls(table, ONLY);
    const open = (row) => withReturn(row.url, url);

    const columns = [
        {
            key: 'payment',
            label: 'Payment',
            show: 'phone',
            grow: true,
            // PB-69: the reference without its copy button (it is in the details), so the row fits a phone.
            growMin: 'narrow',
            fullText: (row) => row.campaign.title,
            render: (row) => (
                <CellStack secondary={<Reference value={row.ref} size="sm" copy={false} />}>
                    <TruncatedLink href={open(row)}>{row.campaign.title}</TruncatedLink>
                </CellStack>
            ),
        },
        { key: 'ref', label: 'Ref', show: 'wide', sortable: true, render: (row) => <Reference value={row.ref} size="sm" /> },
        { key: 'campaign', label: 'Campaign', show: 'wide', grow: true,
            fullText: (row) => row.campaign.title, sortable: true, render: (row) => <TruncatedLink href={open(row)}>{row.campaign.title}</TruncatedLink> },
        { key: 'kind', label: 'What', show: 'wide', render: kindBadge },
        { key: 'date', label: 'Date', show: 'wide', sortable: true, mono: true, render: (row) => formatDate(row.date) },
        { key: 'amount', label: 'Amount', show: 'wider', sortable: true, align: 'right', render: (row) => <Money value={row.amount} /> },
    ];

    const details = (row) => ({
        items: [
            { label: 'Reference', value: <Reference value={row.ref} size="sm" />, hideFrom: 'wide' },
            { label: 'What', value: kindBadge(row), hideFrom: 'wide' },
            { label: 'Campaign', value: <Reference value={row.campaign.ref} href={withReturn(row.campaign.url, url)} size="sm" /> },
            { label: 'Contract', value: <ContractBadge type={row.campaign.contract_type} size="sm" /> },
            {
                label: 'Borrower',
                value: (
                    <>
                        <TextLink href={withReturn(row.borrower.url, url)}>{row.borrower.name}</TextLink> <Reference value={row.borrower.ref} size="sm" />
                    </>
                ),
            },
            { label: isMudarabah(row) ? 'Period' : 'Instalment', value: row.number, mono: true },
            { label: isMudarabah(row) ? 'Planned date' : 'Due on', value: formatDate(row.date), mono: true, hideFrom: 'wide' },
            { label: isMudarabah(row) ? 'Planned capital return' : 'Amount due', value: <Money value={row.amount} />, hideFrom: 'wider' },
            ...(row.report ? [{ label: 'Report', value: <Reference value={row.report.ref} size="sm" /> }] : []),
            ...(row.report ? [{ label: 'Submitted', value: formatDate(row.report.submitted_at), mono: true }] : []),
        ],
        action: (
            <Button href={open(row)} size="sm" variant="secondary" iconRight="arrow-right">
                {row.report ? 'Review the report' : 'Open the campaign'}
                <span className="sr-only">: {row.campaign.title}</span>
            </Button>
        ),
    });

    return (
        <Card
            title="Payments needing attention"
            description="Late payments have no fee or extra charge. A Mudarabah’s planned capital return is never late: its report is waiting for review or not yet submitted."
            actions={
                hasAny && (
                    <Button href={exportUrl} external download variant="secondary" size="sm" iconLeft="download-simple">
                        Export CSV
                    </Button>
                )
            }
        >
            {!hasAny ? (
                <EmptyState kind="calendar" title="Every payment is on schedule">
                    Late instalments and Mudarabah reports waiting or not yet submitted appear here.
                </EmptyState>
            ) : (
                <>
                    <div className="mb-5">
                        <ListFilters
                            filters={filters}
                            only={ONLY}
                            searchLabel="Search by reference, campaign or borrower"
                            searchPlaceholder="INS-…, CMP-… or a borrower’s name"
                            fields={[
                                { name: 'kind', label: 'What', allLabel: 'Everything', options: filterOptions.kind },
                                { name: 'contract', label: 'Contract', allLabel: 'All contracts', options: filterOptions.contract },
                            ]}
                            resultCount={payments.total}
                            resultNoun={['payment', 'payments']}
                        />
                    </div>
                    {payments.data.length === 0 ? (
                        <EmptyState kind="search" title="No payments match these filters">
                            Try other words, or clear the filters to see everything needing attention.
                        </EmptyState>
                    ) : (
                        <div className="space-y-4">
                            <ExpandableTable
                                columns={columns}
                                rows={payments.data}
                                details={details}
                                rowHref={open}
                                rowLabel={(row) => `${row.ref}, ${row.campaign.title}`}
                                caption="Payments needing attention"
                                stickyHeader
                                sort={controls.sort}
                                onSort={controls.onSort}
                            />
                            <Pagination page={payments} only={ONLY} noun={['payment', 'payments']} onPerPage={controls.onPerPage} />
                        </div>
                    )}
                </>
            )}
        </Card>
    );
}

PaymentsIndex.layout = {
    title: 'Payments',
    description: 'Late instalments, and Mudarabah reports waiting for review or not yet submitted. Open one to see the campaign or review the report.',
};
