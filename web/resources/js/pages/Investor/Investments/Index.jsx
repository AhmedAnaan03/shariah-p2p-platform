import { usePage } from '@inertiajs/react';
import Button from '../../../components/Button';
import Card from '../../../components/Card';
import ContractBadge from '../../../components/ContractBadge';
import EmptyState from '../../../components/EmptyState';
import ExpandableTable, { CellNote, CellStack } from '../../../components/ExpandableTable';
import ListFilters from '../../../components/ListFilters';
import Money from '../../../components/Money';
import Reference from '../../../components/Reference';
import RiskGrade from '../../../components/RiskGrade';
import ShariahBadge from '../../../components/ShariahBadge';
import StatusBadge from '../../../components/StatusBadge';
import TruncatedLink from '../../../components/TruncatedLink';
import { EMPTY } from '../../../lib/format';
import { withReturn } from '../../../lib/returnUrl';

/**
 * The investor's own investments (PB-37): one row per campaign they pledged to, newest first,
 * with the shared search-and-filter bar (PB-54). Every figure comes from PortfolioPositions on
 * the server, the same rows the dashboard and Update KYC add up. Each row opens the campaign's
 * page, which comes back here.
 */
export default function InvestmentsIndex({ investments, hasAny, filters, filterOptions }) {
    const { url } = usePage();

    const open = (row) => withReturn(row.url, url);
    const contract = (row) => (
        <span className="flex items-center gap-1.5">
            <ContractBadge type={row.contract_type} size="sm" />
            {row.contract_type !== 'conventional' && <ShariahBadge size="sm" />}
        </span>
    );
    // The row shows the newest pledge's reference; all of them are in the open row.
    const pledge = (row) => <CellNote note={row.pledgeRefs.length > 1 ? `+${row.pledgeRefs.length - 1}` : null}>{<Reference value={row.pledgeRefs[0]} size="sm" />}</CellNote>;
    const columns = [
        {
            key: 'campaign',
            label: 'Campaign',
            show: 'phone',
            grow: true,
            render: (row) => (
                <CellStack secondary={pledge(row)}>
                    <TruncatedLink href={open(row)}>{row.title}</TruncatedLink>
                </CellStack>
            ),
        },
        { key: 'pledge', label: 'Pledge', show: 'wide', render: pledge },
        { key: 'title', label: 'Campaign', show: 'wide', grow: true, render: (row) => <TruncatedLink href={open(row)}>{row.title}</TruncatedLink> },
        { key: 'contract', label: 'Contract', show: 'wider', nowrap: true, render: contract },
        { key: 'invested', label: 'Invested', show: 'wide', align: 'right', render: (row) => <Money value={row.invested} /> },
        { key: 'status', label: 'Status', show: 'wide', nowrap: true, render: (row) => <StatusBadge status={row.badge_status} size="sm" /> },
        {
            key: 'figure',
            label: 'Invested',
            show: 'phone',
            align: 'right',
            render: (row) => (
                <CellStack align="right" secondary={<StatusBadge status={row.badge_status} size="sm" />}>
                    <Money value={row.invested} />
                </CellStack>
            ),
        },
    ];
    const details = (row) => ({
        items: [
            {
                label: row.pledgeRefs.length === 1 ? 'Your pledge' : 'Your pledges',
                value: (
                    <span className="flex flex-col items-start">
                        {row.pledgeRefs.map((ref) => (
                            <Reference key={ref} value={ref} size="sm" />
                        ))}
                    </span>
                ),
            },
            { label: 'Contract', value: contract(row), hideFrom: 'wider' },
            { label: 'Grade', value: row.grade ? <RiskGrade grade={row.grade} size="sm" /> : EMPTY },
            { label: 'In escrow', value: <Money value={row.held} /> },
            { label: 'Capital back', value: <Money value={row.capitalBack} /> },
            { label: 'Returns received', value: <Money value={row.returns} /> },
            { label: 'Losses', value: <Money value={row.losses} /> },
        ],
        action: (
            <Button href={open(row)} size="sm" variant="secondary" iconRight="arrow-right">
                Open campaign<span className="sr-only">: {row.title}</span>
            </Button>
        ),
    });

    return (
        <Card title="Your investments">
            {hasAny && (
                <div className="mb-5">
                    <ListFilters
                        filters={filters}
                        only={['investments']}
                        searchLabel="Search your investments"
                        searchPlaceholder="Campaign title"
                        fields={[
                            { name: 'status', label: 'Status', allLabel: 'All statuses', options: filterOptions.status },
                            { name: 'contract', label: 'Contract', allLabel: 'All contracts', options: filterOptions.contract },
                        ]}
                        resultCount={investments.length}
                        resultNoun={['investment', 'investments']}
                    />
                </div>
            )}
            {!hasAny ? (
                <EmptyState
                    kind="campaigns"
                    title="No investments yet"
                    action={
                        <Button href="/investor/campaigns" iconRight="arrow-right">
                            Browse the marketplace
                        </Button>
                    }
                >
                    Campaigns you pledge to appear here, with what you invested and what has come back.
                </EmptyState>
            ) : investments.length === 0 ? (
                <EmptyState kind="search" title="No investments match these filters">
                    Try other words, or clear the filters to see all your investments.
                </EmptyState>
            ) : (
                <ExpandableTable columns={columns} rows={investments} details={details} caption="Your investments" stickyHeader />
            )}
        </Card>
    );
}

InvestmentsIndex.layout = {
    title: 'Investments',
    description: 'Every campaign you have pledged to, and where your money stands.',
};
