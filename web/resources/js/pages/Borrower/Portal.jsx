import { usePage } from '@inertiajs/react';
import AssessmentSummary from '../../components/AssessmentSummary';
import Badge from '../../components/Badge';
import Button from '../../components/Button';
import Card from '../../components/Card';
import ContractBadge from '../../components/ContractBadge';
import EmptyState from '../../components/EmptyState';
import KycReviewCard from '../../components/KycReviewCard';
import Money from '../../components/Money';
import OnboardingStepper from '../../components/OnboardingStepper';
import ProgressBar from '../../components/ProgressBar';
import StatCard, { StatGrid } from '../../components/StatCard';
import StatusBadge from '../../components/StatusBadge';
import Table from '../../components/Table';
import TextLink from '../../components/TextLink';
import UpcomingCashFlow from '../../components/UpcomingCashFlow';
import { STATES as CASH_FLOW_STATES } from '../../lib/cashFlow';
import { TEXT } from '../../lib/dashboard';
import { formatPercent } from '../../lib/format';
import { setupSteps } from '../../lib/onboarding';
import { withReturn } from '../../lib/returnUrl';
import { SCHEDULE_STATES } from '../../lib/schedule';

/**
 * Borrower portal home: the steps to get verified (PB-09, PB-11; the onboarding wizard's steps
 * since PB-53) and, once verified, the dashboard (PB-38). The dashboard summarises and links:
 * every figure comes from the server (BorrowerDashboard) and each widget opens the request page,
 * the requests list, the wallet or Update KYC for the detail.
 */
export default function BorrowerPortal({ onboarding, dashboard }) {
    const { auth } = usePage().props;

    if (auth.user.status !== 'verified' || !dashboard) {
        return (
            <Card title="Get verified" description="Set up your account, then an administrator verifies it before you can raise financing.">
                <OnboardingStepper steps={setupSteps(onboarding, auth.user.status)} orientation="vertical" />
            </Card>
        );
    }

    if (!dashboard.hasRequests) {
        return (
            <div className="space-y-6">
                <Card>
                    <EmptyState
                        kind="campaigns"
                        title={TEXT.borrower.emptyTitle}
                        action={
                            <Button href="/borrower/campaigns/create" iconLeft="plus">
                                {TEXT.borrower.emptyAction}
                            </Button>
                        }
                    >
                        {TEXT.borrower.emptyBody}
                    </EmptyState>
                </Card>
                <KycReviewCard kyc={auth.user.kyc} />
            </div>
        );
    }

    return <BorrowerDashboard dashboard={dashboard} kyc={auth.user.kyc} />;
}

function BorrowerDashboard({ dashboard, kyc }) {
    const { url } = usePage();
    const { stats, requests, assessment, cashFlow } = dashboard;
    const next = stats.next;

    const columns = [
        {
            key: 'title',
            label: 'Request',
            render: (row) => (
                <div className="space-y-1">
                    <TextLink href={withReturn(row.url, url)}>{row.title}</TextLink>
                    <div>
                        <ContractBadge type={row.contract_type} size="sm" />
                    </div>
                </div>
            ),
        },
        { key: 'status', label: 'Status', render: (row) => <StatusBadge status={row.badge_status} size="sm" /> },
        { key: 'next', label: 'Next', render: (row) => <RequestNext row={row} /> },
    ];

    return (
        <div className="space-y-6">
            <StatGrid>
                <StatCard
                    label={next?.cardLabel ?? 'Next payment due'}
                    value={next?.amount ?? null}
                    format="money"
                    icon="calendar-blank"
                    action={next && <TextLink variant="action" href={withReturn(next.url, url)}>{next.campaign}</TextLink>}
                >
                    {next ? (
                        <div className="flex flex-wrap items-center gap-2">
                            <span>{next.label}</span>
                            {/* ACCOUNTS-2: past its date, the cash flow table's pill (Overdue, or
                                Planned date passed, awaiting business report). */}
                            {next.pill ? (
                                <Badge tone={CASH_FLOW_STATES[next.pill.state]?.tone} icon={CASH_FLOW_STATES[next.pill.state]?.icon} size="sm">
                                    {next.pill.label}
                                </Badge>
                            ) : (
                                <Badge tone={SCHEDULE_STATES[next.state]?.tone} icon={SCHEDULE_STATES[next.state]?.icon} size="sm">
                                    {next.stateLabel}
                                </Badge>
                            )}
                        </div>
                    ) : (
                        TEXT.borrower.noNext
                    )}
                </StatCard>
                <StatCard label="Amount outstanding" value={stats.hasFunded ? stats.outstanding : null} format="money" icon="scales">
                    {stats.outstandingNote}
                </StatCard>
                {/* "—" until a payment is due: 0 would read as none made on time. */}
                <StatCard label="Payments made on time" value={stats.paymentsDue === 0 ? null : stats.paidOnTime} icon="check-circle">
                    {stats.onTimeNote}
                </StatCard>
                <StatCard label="Wallet balance" value={stats.walletBalance} format="money" icon="wallet" action={<TextLink variant="action" href="/borrower/wallet">Go to wallet</TextLink>} />
            </StatGrid>

            {/* PB-65: the row stretches; the right-hand column's last card (KYC) takes the rest of
                its height, so both sides end level. */}
            <div className="grid items-stretch gap-6 @bp-lg/shell:grid-cols-12">
                <Card
                    title="Requests in progress"
                    fill
                    className="@bp-lg/shell:col-span-7"
                    actions={
                        <TextLink variant="action" href="/borrower/campaigns">
                            View all requests
                        </TextLink>
                    }
                >
                    {requests.length === 0 ? (
                        <EmptyState kind="campaigns" compact title={TEXT.borrower.noActive}>
                            <TextLink variant="action" href="/borrower/campaigns/create">New request</TextLink>
                        </EmptyState>
                    ) : (
                        <Table columns={columns} rows={requests} caption="Requests in progress" stack="wide" />
                    )}
                </Card>

                <div className="flex flex-col gap-6 @bp-lg/shell:col-span-5">
                    <UpcomingCashFlow items={cashFlow} href="/borrower/cash-flow" returnTo={url} />
                    {assessment && (
                        <Card
                            title="Latest request’s assessment"
                            description={assessment.title}
                            actions={
                                <TextLink variant="action" href={withReturn(assessment.url, url)}>
                                    View the full assessment<span className="sr-only"> for {assessment.title}</span>
                                </TextLink>
                            }
                        >
                            <AssessmentSummary risk={assessment.risk} health={assessment.health} />
                        </Card>
                    )}
                    <KycReviewCard kyc={kyc} fill className="flex-1" />
                </div>
            </div>
        </div>
    );
}

/** What happens next on one request: its funding, its next row, and a Mudarabah's next report. */
function RequestNext({ row }) {
    if (row.funding) {
        return (
            <div className="min-w-0 space-y-2">
                <ProgressBar value={Number(row.funding.raised)} max={Number(row.funding.target)} label="Funding raised" />
                <p>
                    <Money value={row.funding.raised} /> of <Money value={row.funding.target} /> ({formatPercent(row.funding.percent)})
                </p>
            </div>
        );
    }
    if (!row.next && !row.report) {
        return null;
    }

    return (
        <div className="space-y-2">
            {row.next && (
                <div className="flex flex-wrap items-center gap-2">
                    <span>
                        {row.next.label}: <Money value={row.next.amount} />
                    </span>
                    <Badge tone={SCHEDULE_STATES[row.next.state]?.tone} icon={SCHEDULE_STATES[row.next.state]?.icon} size="sm">
                        {row.next.stateLabel}
                    </Badge>
                </div>
            )}
            {row.report && (
                <p>
                    {row.report.label}: {row.report.note}
                </p>
            )}
        </div>
    );
}

BorrowerPortal.layout = {
    title: 'Overview',
    description: 'Your financing at a glance.',
};
