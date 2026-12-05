import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import ActivityTable from '../../components/ActivityTable';
import Badge from '../../components/Badge';
import Card from '../../components/Card';
import ChartFrame from '../../components/ChartFrame';
import DonutChart from '../../components/DonutChart';
import EmptyState from '../../components/EmptyState';
import HorizontalBarChart from '../../components/HorizontalBarChart';
import KycReviewCard from '../../components/KycReviewCard';
import LegendLinks from '../../components/LegendLinks';
import OnboardingStepper from '../../components/OnboardingStepper';
import SegmentedControl from '../../components/SegmentedControl';
import SideStartCard from '../../components/SideStartCard';
import StatCard from '../../components/StatCard';
import TextLink from '../../components/TextLink';
import UpcomingCashFlow from '../../components/UpcomingCashFlow';
import { STATES } from '../../lib/cashFlow';
import { TEXT, contractChart, gradeChart, paidChart } from '../../lib/dashboard';
import { formatMoney, toNumber } from '../../lib/format';
import { setupSteps } from '../../lib/onboarding';
import { withReturn } from '../../lib/returnUrl';

const WORDS = TEXT.individual;

// Static class names, so Tailwind can find them: the chart row's columns by how many charts.
const CHART_COLUMNS = { 1: '', 2: '@bp-lg/shell:grid-cols-2', 3: '@bp-lg/shell:grid-cols-3' };

/**
 * ACCOUNTS-2: an Individual's home. Until the account is verified, the account setup steps
 * (identity only). Then the dashboard (App\Support\Dashboard\IndividualDashboard), in four rows:
 *
 *   1. key figures in one even row: wallet balance, then capital at work (investing), amount
 *      outstanding and the next payment or capital return (borrowing). A side that is off has
 *      one "Start investing" / "Apply for financing" tile spanning its slots, so the row has no
 *      holes;
 *   2. charts for the sides that are on: the portfolio by contract (a donut) and by grade (bars),
 *      and how much of the financing being paid is paid (a ring with the percentage);
 *   3. the upcoming cash flow as a table (two thirds) and the KYC card (one third);
 *   4. the activity history, filtered All / Investing / Borrowing, with a link to the full page.
 *
 * Every figure comes from the server; this page only lays it out.
 */
export default function IndividualPortal({ onboarding, dashboard }) {
    const { auth } = usePage().props;

    if (auth.user.status !== 'verified' || !dashboard) {
        return (
            <Card title="Get verified" description="Set up your account with your details, address and ID. Once an administrator has verified it, you can start investing, apply for financing, or both.">
                <OnboardingStepper steps={setupSteps(onboarding, auth.user.status)} orientation="vertical" />
            </Card>
        );
    }

    return (
        <div className="space-y-6">
            <KeyFigures dashboard={dashboard} />
            <Charts investing={dashboard.investing} borrowing={dashboard.borrowing} />
            <CashFlowAndKyc cashFlow={dashboard.cashFlow} kyc={auth.user.kyc} />
            <ActivityHistory activity={dashboard.activity} filters={dashboard.filters} />
        </div>
    );
}

/** Row 1. Four slots on a wide screen, two on a tablet, one on a phone; never a hole. */
function KeyFigures({ dashboard }) {
    const { walletBalance, investing, borrowing, start } = dashboard;
    const { url } = usePage();

    return (
        <section aria-label="Key figures" className="@container">
            <div className="grid grid-cols-1 gap-4 @xl:grid-cols-2 @xl:gap-6 @3xl:grid-cols-4">
                <StatCard label="Wallet balance" value={walletBalance} format="money" icon="wallet" action={<TextLink variant="action" href="/individual/wallet">Go to wallet</TextLink>} />

                {investing ? (
                    <StatCard label={WORDS.investedLabel} value={investing.atWork} format="money" icon="hand-coins" action={<TextLink variant="action" href="/investor/investments">Your investments</TextLink>}>
                        {WORDS.investedCaption}
                    </StatCard>
                ) : (
                    <SideStartCard start={start.invest} titleAs="h2" />
                )}

                {borrowing ? (
                    <>
                        <StatCard label={WORDS.outstandingLabel} value={borrowing.hasFunded ? borrowing.outstanding : null} format="money" icon="scales">
                            {borrowing.outstandingNote}
                        </StatCard>
                        <StatCard label={borrowing.next?.cardLabel ?? 'Next payment'} value={borrowing.next?.amount ?? null} format="money" icon="calendar-blank">
                            {borrowing.next ? (
                                <span className="flex flex-col items-start gap-2">
                                    {/* A date that has passed is never shown as still to come: the
                                        cash flow table's pill says what is happening instead. */}
                                    {borrowing.next.pill && <StatePill pill={borrowing.next.pill} />}
                                    <span>
                                        {borrowing.next.dateLabel} · <TextLink href={withReturn(borrowing.next.url, url)}>{borrowing.next.campaign}</TextLink>
                                    </span>
                                </span>
                            ) : (
                                TEXT.borrower.noNext
                            )}
                        </StatCard>
                    </>
                ) : (
                    <SideStartCard start={start.borrow} titleAs="h2" className="@xl:col-span-2" />
                )}
            </div>
        </section>
    );
}

/** The cash flow table's pill (Overdue, Planned date passed, awaiting business report). */
function StatePill({ pill }) {
    const state = STATES[pill.state] ?? STATES.marker;
    return (
        <Badge tone={state.tone} icon={state.icon} size="sm">
            {pill.label}
        </Badge>
    );
}

/** Row 2: only the sides that are on; nothing at all when neither is. */
function Charts({ investing, borrowing }) {
    const frames = [];
    if (investing) {
        frames.push(<ContractChart key="contracts" investing={investing} />, <GradeChart key="grades" investing={investing} />);
    }
    if (borrowing) {
        frames.push(<PaidChart key="paid" borrowing={borrowing} />);
    }
    if (frames.length === 0) return null;

    return <div className={`grid gap-6 ${CHART_COLUMNS[frames.length]}`}>{frames}</div>;
}

function ContractChart({ investing }) {
    const contracts = contractChart(investing.byContract, investing.atWork);
    const atWork = toNumber(investing.atWork) > 0;

    return (
        <Card>
            <div className="space-y-5">
                <ChartFrame title={TEXT.investor.contractTitle} takeaway={contracts.takeaway} table={contracts.table}>
                    {atWork ? (
                        <div className="flex justify-center">
                            <DonutChart data={contracts.data} centerLabel={formatMoney(investing.atWork)} centerCaption="at work" />
                        </div>
                    ) : (
                        <EmptyState kind="search" compact title={TEXT.investor.noChart} />
                    )}
                </ChartFrame>
                {atWork && <LegendLinks label="Contract types, each linking to your investments of that type" items={contracts.legendLinks} />}
            </div>
        </Card>
    );
}

function GradeChart({ investing }) {
    const grades = gradeChart(investing.byGrade);
    const atWork = toNumber(investing.atWork) > 0;

    return (
        <Card>
            <ChartFrame title={TEXT.investor.gradeTitle} takeaway={grades.takeaway} table={grades.table}>
                {atWork ? <HorizontalBarChart data={grades.data} /> : <EmptyState kind="search" compact title={TEXT.investor.noChart} />}
            </ChartFrame>
        </Card>
    );
}

function PaidChart({ borrowing }) {
    const paid = paidChart(borrowing);

    return (
        <Card>
            <ChartFrame title={WORDS.paidTitle} takeaway={paid.takeaway} legend={paid.center ? paid.legend : []} table={paid.center ? paid.table : undefined}>
                {paid.center ? (
                    <div className="flex justify-center">
                        <DonutChart data={paid.data} centerLabel={paid.center} centerCaption={WORDS.paidCaption} />
                    </div>
                ) : (
                    <EmptyState kind="search" compact title={WORDS.noPaid} />
                )}
            </ChartFrame>
        </Card>
    );
}

/** Row 3: the cash flow table takes two thirds; both cards stretch to the row's height (PB-65). */
function CashFlowAndKyc({ cashFlow, kyc }) {
    const { url } = usePage();

    return (
        <div className="grid items-stretch gap-6 @bp-lg/shell:grid-cols-3">
            <div className={kyc ? '@bp-lg/shell:col-span-2' : '@bp-lg/shell:col-span-3'}>
                <UpcomingCashFlow items={cashFlow} href="/individual/cash-flow" returnTo={url} fill />
            </div>
            <KycReviewCard kyc={kyc} fill />
        </div>
    );
}

/** Row 4: the last 10 rows for the chosen side; the full page has every row. */
function ActivityHistory({ activity, filters }) {
    const [side, setSide] = useState('all');
    const rows = activity[side] ?? [];

    return (
        <Card
            title={WORDS.historyTitle}
            description={WORDS.historyDescription}
            actions={
                <TextLink variant="action" href="/individual/history">
                    {WORDS.historyLink}
                </TextLink>
            }
        >
            <div className="space-y-5">
                <SegmentedControl aria-label="Show activity for" value={side} onChange={setSide} options={Object.entries(filters).map(([value, label]) => ({ value, label }))} />
                {rows.length === 0 ? <EmptyState kind="documents" compact title={WORDS.noHistory} /> : <ActivityTable rows={rows} caption={`${WORDS.historyTitle}: ${filters[side]}`} />}
            </div>
        </Card>
    );
}

IndividualPortal.layout = { title: 'Overview' };
