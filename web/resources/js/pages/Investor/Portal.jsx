import { usePage } from '@inertiajs/react';
import Badge from '../../components/Badge';
import Button from '../../components/Button';
import Card from '../../components/Card';
import ChartFrame from '../../components/ChartFrame';
import ContractBadge from '../../components/ContractBadge';
import EmptyState from '../../components/EmptyState';
import DonutChart from '../../components/DonutChart';
import HorizontalBarChart from '../../components/HorizontalBarChart';
import KycReviewCard from '../../components/KycReviewCard';
import LegendLinks from '../../components/LegendLinks';
import ModePanel from '../../components/ModePanel';
import Money from '../../components/Money';
import OnboardingStepper from '../../components/OnboardingStepper';
import RiskGrade from '../../components/RiskGrade';
import StatCard, { StatGrid } from '../../components/StatCard';
import StatusBadge from '../../components/StatusBadge';
import Table from '../../components/Table';
import TextLink from '../../components/TextLink';
import { TEXT, contractChart, expectedNote, gradeChart } from '../../lib/dashboard';
import { EMPTY, formatDate, formatMoney, toNumber } from '../../lib/format';
import { setupSteps } from '../../lib/onboarding';
import { withReturn } from '../../lib/returnUrl';
import { SCHEDULE_STATES } from '../../lib/schedule';

/**
 * Investor portal home: the steps to start investing (PB-10, PB-11; the onboarding wizard's
 * steps since PB-53) and, once verified, the portfolio dashboard (PB-37), with the Shariah-only
 * mode panel (PB-51). The dashboard summarises and links: every figure comes from the server
 * (InvestorDashboard, from the ledger and PortfolioPositions) and each widget opens the Wallet,
 * Investments or a campaign for the detail.
 */
export default function InvestorPortal({ onboarding, dashboard }) {
    const { auth } = usePage().props;

    if (auth.user.status !== 'verified' || !dashboard) {
        return (
            <>
                <Card title="Start investing" description="Complete these steps to start investing.">
                    <OnboardingStepper steps={setupSteps(onboarding, auth.user.status)} orientation="vertical" />
                </Card>
                <ModePanel />
            </>
        );
    }

    if (!dashboard.hasInvestments) {
        const unfunded = toNumber(dashboard.stats.walletBalance) === 0;
        return (
            <div className="space-y-6">
                <Card>
                    <EmptyState
                        kind="campaigns"
                        title={TEXT.investor.emptyTitle}
                        action={
                            <div className="flex flex-wrap justify-center gap-3">
                                <Button href="/investor/campaigns" iconRight="arrow-right">
                                    {TEXT.investor.emptyAction}
                                </Button>
                                {unfunded && (
                                    <Button href="/investor/wallet" variant="secondary" iconLeft="wallet">
                                        Top up wallet
                                    </Button>
                                )}
                            </div>
                        }
                    >
                        {TEXT.investor.emptyBody} {unfunded && TEXT.investor.topUpHint}
                    </EmptyState>
                </Card>
                <KycReviewCard kyc={auth.user.kyc} />
                <ModePanel />
            </div>
        );
    }

    return <InvestorDashboard dashboard={dashboard} kyc={auth.user.kyc} />;
}

function InvestorDashboard({ dashboard, kyc }) {
    const { url } = usePage();
    const { stats, upcoming, investments, activity } = dashboard;
    const contracts = contractChart(dashboard.byContract, dashboard.atWork);
    const grades = gradeChart(dashboard.byGrade);
    const atWork = toNumber(dashboard.atWork) > 0;

    const upcomingColumns = [
        { key: 'dateLabel', label: 'Date', mono: true },
        {
            key: 'campaign',
            label: 'Campaign',
            render: (row) => <TextLink href={withReturn(row.url, url)}>{row.campaign}</TextLink>,
        },
        { key: 'label', label: 'What' },
        { key: 'share', label: 'Your share', align: 'right', render: (row) => <Money value={row.share} /> },
        {
            key: 'state',
            label: 'State',
            render: (row) => (
                <Badge tone={SCHEDULE_STATES[row.state]?.tone} icon={SCHEDULE_STATES[row.state]?.icon} size="sm">
                    {row.stateLabel}
                </Badge>
            ),
        },
    ];

    const investmentColumns = [
        { key: 'title', label: 'Campaign', render: (row) => <TextLink href={withReturn(row.url, url)}>{row.title}</TextLink> },
        { key: 'contract', label: 'Contract', render: (row) => <ContractBadge type={row.contract_type} size="sm" /> },
        { key: 'grade', label: 'Grade', render: (row) => (row.grade ? <RiskGrade grade={row.grade} size="sm" /> : EMPTY) },
        { key: 'status', label: 'Status', render: (row) => <StatusBadge status={row.badge_status} size="sm" /> },
        { key: 'invested', label: 'Invested', align: 'right', render: (row) => <Money value={row.invested} /> },
    ];

    const activityColumns = [
        { key: 'created_at', label: 'Date', mono: true, render: (row) => formatDate(row.created_at) },
        { key: 'type_label', label: 'Type' },
        { key: 'description', label: 'Details' },
        { key: 'amount', label: 'Amount', align: 'right', render: (row) => <Money value={row.amount} sign /> },
    ];

    return (
        <div className="space-y-6">
            <StatGrid>
                <StatCard label="Wallet balance" value={stats.walletBalance} format="money" icon="wallet" action={<TextLink href="/investor/wallet">Go to wallet</TextLink>} />
                <StatCard label="Invested" value={stats.invested} format="money" icon="hand-coins">
                    <Money value={stats.held} /> {TEXT.investor.heldNote}
                </StatCard>
                <StatCard label="Capital still out" value={stats.capitalOut} format="money" icon="arrows-clockwise" />
                <StatCard label="Returns received" value={stats.returnsReceived} format="money" icon="trend-up">
                    {stats.expectedReturns !== null && <span className="block">{expectedNote(stats.expectedReturns)}</span>}
                    {stats.mudarabahNote && <span className="mt-1 block">{stats.mudarabahNote}</span>}
                </StatCard>
            </StatGrid>

            <div className="grid gap-6 @bp-lg/shell:grid-cols-2">
                <Card>
                    <div className="space-y-5">
                        <ChartFrame title={TEXT.investor.contractTitle} takeaway={contracts.takeaway} table={contracts.table}>
                            {atWork ? (
                                <div className="flex justify-center">
                                    <DonutChart data={contracts.data} centerLabel={formatMoney(dashboard.atWork)} centerCaption="at work" />
                                </div>
                            ) : (
                                <EmptyState kind="search" compact title={TEXT.investor.noChart} />
                            )}
                        </ChartFrame>
                        {atWork && <LegendLinks label="Contract types, each linking to your investments of that type" items={contracts.legendLinks} />}
                    </div>
                </Card>
                <Card>
                    <ChartFrame title={TEXT.investor.gradeTitle} takeaway={grades.takeaway} table={grades.table}>
                        {atWork ? <HorizontalBarChart data={grades.data} /> : <EmptyState kind="search" compact title={TEXT.investor.noChart} />}
                    </ChartFrame>
                </Card>
            </div>

            <Card title="Upcoming distributions" description="Your share of the next scheduled payment on each campaign you funded.">
                {upcoming.length === 0 ? (
                    <EmptyState kind="notifications" compact title={TEXT.investor.noUpcoming} />
                ) : (
                    <Table columns={upcomingColumns} rows={upcoming} caption="Upcoming distributions" stack="wide" />
                )}
            </Card>

            <div className="grid gap-6 @bp-lg/shell:grid-cols-12">
                <Card
                    title="Your investments"
                    className="@bp-lg/shell:col-span-7"
                    actions={
                        <Button href="/investor/investments" variant="secondary" size="sm" iconRight="arrow-right">
                            View all investments
                        </Button>
                    }
                >
                    <Table columns={investmentColumns} rows={investments} caption="Your most recent investments" stack="wide" />
                </Card>

                <div className="space-y-6 @bp-lg/shell:col-span-5">
                    <Card
                        title="Recent activity"
                        actions={
                            <Button href="/investor/wallet" variant="secondary" size="sm" iconRight="arrow-right">
                                View wallet
                            </Button>
                        }
                    >
                        {activity.length === 0 ? (
                            <EmptyState kind="documents" compact title={TEXT.investor.noActivity} />
                        ) : (
                            <Table columns={activityColumns} rows={activity} caption="Your latest wallet activity" stack="wide" />
                        )}
                    </Card>
                    <KycReviewCard kyc={kyc} />
                </div>
            </div>

            <ModePanel />
        </div>
    );
}

InvestorPortal.layout = { title: 'Overview' };
