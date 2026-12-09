import { Deferred } from '@inertiajs/react';
import Button from '../../components/Button';
import Card from '../../components/Card';
import ChartFrame from '../../components/ChartFrame';
import DescriptionList from '../../components/DescriptionList';
import DonutChart from '../../components/DonutChart';
import EmptyState from '../../components/EmptyState';
import HorizontalBarChart from '../../components/HorizontalBarChart';
import LedgerHealthStrip from '../../components/LedgerHealthStrip';
import LegendLinks from '../../components/LegendLinks';
import Money from '../../components/Money';
import SectionHeading from '../../components/SectionHeading';
import StatCard, { StatGrid } from '../../components/StatCard';
import { CONTRACT_COLORS, GRADE_COLORS } from '../../lib/dashboard';
import { formatAmount, formatMoney, formatPercent, toNumber } from '../../lib/format';

const count = (value) => formatAmount(value, { decimals: 0 });
const plural = (n, one, many) => `${count(n)} ${n === 1 ? one : many}`;

/** How the instalments already due were paid, for the repayment ring. Never colour alone: each is named in the legend with its count. */
const PAID_STATES = [
    { key: 'paidOnTime', label: 'Paid on time', color: 'var(--color-success)' },
    { key: 'paidLate', label: 'Paid late', color: 'var(--color-warning)' },
    { key: 'overdue', label: 'Late, not yet paid', color: 'var(--color-danger)' },
];

/**
 * PB-40: the administrator's overview (App\Support\Dashboard\AdminDashboard), in four rows of
 * equal-height cards:
 *
 *   1. the work waiting: compact tiles, each opening its queue; an empty queue is muted;
 *   2. platform totals (accounts, amount funded, outstanding, held in escrow), then a slim
 *      ledger health strip (a deferred prop: it reads every entry) with the summary CSV export;
 *   3. three charts: campaigns by status (each bar opens its tab), amount funded by contract (a
 *      donut with a linked legend) and by risk grade;
 *   4. repayment performance (two thirds) and the payments needing attention (one third).
 *
 * Every figure comes from the server; this page only lays it out.
 */
export default function AdminPortal({ overview, ledger, exportUrl }) {
    const { queues, totals } = overview;
    const exportButton = (
        <Button href={exportUrl} external download variant="secondary" size="sm" iconLeft="download-simple">
            Export summary (CSV)
        </Button>
    );

    return (
        <div className="space-y-8">
            <section aria-labelledby="queues-heading" className="space-y-4">
                <SectionHeading as="h2" id="queues-heading" title="Waiting for you" />
                <StatGrid>
                    {queues.map((queue) => (
                        <StatCard key={queue.key} compact label={queue.label} value={queue.count} icon={queue.icon} href={queue.href} emptyLabel="Nothing waiting" />
                    ))}
                </StatGrid>
            </section>

            <section aria-labelledby="totals-heading" className="space-y-4">
                <SectionHeading as="h2" id="totals-heading" title="Platform totals" description="Worked out from the ledger and the schedules each time the page opens." />
                <StatGrid>
                    <StatCard label="Customer accounts" value={totals.customers} icon="users">
                        {count(totals.verified)} verified · {totals.byType.map((type) => `${count(type.count)} ${type.label}`).join(', ')}
                    </StatCard>
                    <StatCard label="Amount funded" value={totals.funded} format="money" icon="hand-coins">
                        Paid out to borrowers across {plural(totals.fundedCampaigns, 'campaign', 'campaigns')}.
                    </StatCard>
                    <StatCard label="Outstanding" value={totals.outstanding} format="money" icon="calendar-blank">
                        Still to be paid by borrowers on {plural(totals.repaying, 'campaign', 'campaigns')}: capital plus the agreed return.
                    </StatCard>
                    <StatCard label="Held in escrow" value={totals.escrow} format="money" icon="lock">
                        Pledges held for {plural(totals.live, 'live campaign', 'live campaigns')}.
                    </StatCard>
                </StatGrid>
                <Deferred data="ledger" fallback={<LedgerHealthStrip action={exportButton} />}>
                    <LedgerHealthStrip ledger={ledger} action={exportButton} />
                </Deferred>
            </section>

            <div className="grid items-stretch gap-6 @bp-lg/shell:grid-cols-3">
                <StatusChart rows={overview.campaignsByStatus} />
                <ContractChart rows={overview.fundedByContract} total={totals.funded} />
                <GradeChart rows={overview.gradeMix} total={totals.funded} />
            </div>

            <div className="grid items-stretch gap-6 @bp-lg/shell:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <RepaymentPerformance repayment={overview.repayment} />
                <Payments items={overview.payments} />
            </div>
        </div>
    );
}

/** Campaigns by status, as bars in the campaign list's tab order; each bar row opens its tab. */
export function StatusChart({ rows }) {
    const total = rows.reduce((sum, row) => sum + row.count, 0);
    const busiest = [...rows].sort((a, b) => b.count - a.count)[0];

    return (
        <Card fill>
            <ChartFrame
                interactive
                fill
                title="Campaigns by status"
                takeaway={total > 0 ? `${plural(total, 'campaign', 'campaigns')}, most of them ${busiest.label.toLowerCase()} (${count(busiest.count)}).` : 'No campaigns yet.'}
                table={{ columns: ['Status', 'Campaigns'], rows: rows.map((row) => [row.label, count(row.count)]) }}
            >
                <HorizontalBarChart
                    data={rows.map((row) => ({
                        label: row.label,
                        value: row.count,
                        color: 'var(--color-chart-1)',
                        href: row.href,
                        srSuffix: row.count === 1 ? 'campaign' : 'campaigns',
                    }))}
                    format={count}
                    fill
                />
            </ChartFrame>
        </Card>
    );
}

/** The amount paid out to borrowers, by contract: a donut, then a legend linking to each contract's campaigns. */
export function ContractChart({ rows, total }) {
    const funded = toNumber(total) > 0;
    const top = [...rows].sort((a, b) => toNumber(b.amount) - toNumber(a.amount))[0];

    return (
        <Card fill>
            <div className="flex h-full flex-col gap-5">
                <ChartFrame
                    fill
                    title="Amount funded by contract"
                    takeaway={funded ? `${formatMoney(total)} paid out, ${formatPercent(top.percent)} of it as ${top.label}.` : 'Nothing has been paid out yet.'}
                    table={
                        funded ? { columns: ['Contract', 'Share', 'Funded'], rows: rows.map((row) => [row.label, formatPercent(row.percent), formatMoney(row.amount)]) } : undefined
                    }
                >
                    {funded ? (
                        <div className="flex justify-center">
                            <DonutChart
                                data={rows.map((row) => ({ label: row.label, value: toNumber(row.amount), color: CONTRACT_COLORS[row.contract] }))}
                                size={216}
                                thickness={20}
                                centerLabel={formatMoney(total)}
                                centerCaption="funded"
                            />
                        </div>
                    ) : (
                        <EmptyState kind="search" compact title="Nothing paid out yet" />
                    )}
                </ChartFrame>
                {funded && (
                    <LegendLinks
                        label="Contracts, each opening its campaigns"
                        items={rows.map((row) => ({
                            key: row.contract,
                            label: row.label,
                            color: CONTRACT_COLORS[row.contract],
                            percent: row.percent,
                            value: row.amount,
                            href: row.href,
                        }))}
                    />
                )}
            </div>
        </Card>
    );
}

/** The amount paid out by risk grade, A to E: each bar named with its letter and amount. */
export function GradeChart({ rows, total }) {
    const funded = toNumber(total) > 0;
    const top = [...rows].sort((a, b) => toNumber(b.amount) - toNumber(a.amount))[0];
    const share = (row) => (funded ? (toNumber(row.amount) / toNumber(total)) * 100 : 0);

    return (
        <Card fill>
            <ChartFrame
                fill
                title="Grade mix"
                takeaway={
                    funded
                        ? `The largest share, ${formatPercent(share(top))}, went to ${top.grade ? `grade ${top.grade}` : 'campaigns not graded'}.`
                        : 'Nothing has been paid out yet.'
                }
                table={funded ? { columns: ['Grade', 'Share', 'Funded'], rows: rows.map((row) => [row.label, formatPercent(share(row)), formatMoney(row.amount)]) } : undefined}
            >
                {funded ? (
                    <HorizontalBarChart data={rows.map((row) => ({ label: row.label, value: toNumber(row.amount), color: GRADE_COLORS[row.grade ?? 'none'] }))} fill />
                ) : (
                    <EmptyState kind="search" compact title="Nothing paid out yet" />
                )}
            </ChartFrame>
        </Card>
    );
}

/**
 * What was returned to investors and the completed campaigns, one under the other, beside the instalments
 * already due: paid on time against late (a ring). The share paid on time is the same one-decimal
 * figure in the ring and in the line above it.
 */
export function RepaymentPerformance({ repayment }) {
    const due = repayment.paidOnTime + repayment.paidLate + repayment.overdue;
    const onTime = formatPercent(due > 0 ? (repayment.paidOnTime / due) * 100 : 0);

    return (
        <Card
            fill
            title="Repayment performance"
            description="Conventional and Murabahah instalments already due. A Mudarabah’s capital returns follow its business reports, so they aren’t counted as on time or late."
        >
            <div className="@container">
                <div className="grid items-start gap-6 @xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
                    <DescriptionList
                        columns={1}
                        items={[
                            ['Returned to investors: capital and returns', <Money key="returned" value={repayment.returned} size="fit-xl" />],
                            ['Completed campaigns', count(repayment.completedCampaigns), true],
                        ]}
                    />
                    <ChartFrame
                        title="Instalments already due"
                        takeaway={due > 0 ? `${onTime} on time: ${count(repayment.paidOnTime)} of ${count(due)} instalments.` : 'No instalment has been due yet.'}
                        legend={due > 0 ? PAID_STATES.map((state) => ({ label: `${state.label} ${count(repayment[state.key])}`, color: state.color })) : []}
                        table={due > 0 ? { columns: ['Instalments', 'Count'], rows: PAID_STATES.map((state) => [state.label, count(repayment[state.key])]) } : undefined}
                    >
                        {due > 0 ? (
                            <div className="flex justify-center">
                                <DonutChart
                                    data={PAID_STATES.map((state) => ({ label: state.label, value: repayment[state.key], color: state.color }))}
                                    centerLabel={onTime}
                                    centerCaption="on time"
                                    format={(n) => plural(n, 'instalment', 'instalments')}
                                />
                            </div>
                        ) : (
                            <EmptyState kind="calendar" compact title="No instalments due yet" />
                        )}
                    </ChartFrame>
                </div>
            </div>
        </Card>
    );
}

/** Late instalments, Mudarabah reports waiting or not yet in, and losses borne: compact tiles, each opening its list. */
export function Payments({ items }) {
    const [late, waiting, missing, losses] = items;

    return (
        <Card
            fill
            title="Payments needing attention"
            description="Late payments carry no fee or extra charge. A Mudarabah’s planned capital return is never late: its report is waiting or not yet in."
        >
            {/* The tiles grow to the card's height, so the row has no empty foot beside Repayment performance. */}
            <div className="@container flex flex-1 flex-col">
                <div className="grid flex-1 gap-3 @2xs:grid-cols-2">
                    <StatCard compact nested label={late.label} value={late.count} href={late.href} emptyLabel="None late">
                        {/* In a narrow tile a very large amount puts "MVR" above the figure. */}
                        <Money value={late.amount} className="flex-wrap" /> due
                    </StatCard>
                    <StatCard compact nested label={waiting.label} value={waiting.count} href={waiting.href} emptyLabel="Nothing waiting" />
                    <StatCard compact nested label={missing.label} value={missing.count} href={missing.href} emptyLabel="None missing" />
                    <StatCard compact nested label={losses.label} value={losses.amount} format="money" href={losses.href} emptyLabel="None" />
                </div>
            </div>
        </Card>
    );
}

AdminPortal.layout = { title: 'Overview' };
