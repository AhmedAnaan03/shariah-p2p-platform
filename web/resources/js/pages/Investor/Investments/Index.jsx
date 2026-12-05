import { usePage } from '@inertiajs/react';
import Button from '../../../components/Button';
import Card from '../../../components/Card';
import ContractBadge from '../../../components/ContractBadge';
import EmptyState from '../../../components/EmptyState';
import ListFilters from '../../../components/ListFilters';
import Money from '../../../components/Money';
import Reference from '../../../components/Reference';
import RiskGrade from '../../../components/RiskGrade';
import StatusBadge from '../../../components/StatusBadge';
import Table from '../../../components/Table';
import TextLink from '../../../components/TextLink';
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
    const columns = [
        {
            key: 'pledges',
            label: 'Your pledges',
            nowrap: true,
            render: (row) => (
                <span className="flex flex-col items-start">
                    {row.pledgeRefs.map((ref) => (
                        <Reference key={ref} value={ref} size="sm" />
                    ))}
                </span>
            ),
        },
        { key: 'title', label: 'Campaign', render: (row) => <TextLink href={open(row)}>{row.title}</TextLink> },
        { key: 'contract', label: 'Contract', render: (row) => <ContractBadge type={row.contract_type} size="sm" /> },
        { key: 'grade', label: 'Grade', render: (row) => (row.grade ? <RiskGrade grade={row.grade} size="sm" /> : EMPTY) },
        { key: 'status', label: 'Status', render: (row) => <StatusBadge status={row.badge_status} size="sm" /> },
        { key: 'invested', label: 'Invested', align: 'right', render: (row) => <Money value={row.invested} /> },
        { key: 'held', label: 'In escrow', align: 'right', render: (row) => <Money value={row.held} /> },
        { key: 'capitalBack', label: 'Capital back', align: 'right', render: (row) => <Money value={row.capitalBack} /> },
        { key: 'returns', label: 'Returns received', align: 'right', render: (row) => <Money value={row.returns} /> },
        { key: 'losses', label: 'Losses', align: 'right', render: (row) => <Money value={row.losses} /> },
    ];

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
                <Table columns={columns} rows={investments} caption="Your investments" stack="wide" density="compact" stickyHeader rowHref={open} />
            )}
        </Card>
    );
}

InvestmentsIndex.layout = {
    title: 'Investments',
    description: 'Every campaign you have pledged to, and where your money stands.',
};
