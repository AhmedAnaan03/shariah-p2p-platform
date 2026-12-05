import { Deferred } from '@inertiajs/react';
import Alert from '../../components/Alert';
import BulletList from '../../components/BulletList';
import Button from '../../components/Button';
import Card from '../../components/Card';
import ChartFrame from '../../components/ChartFrame';
import DescriptionList from '../../components/DescriptionList';
import DonutChart from '../../components/DonutChart';
import EmptyState from '../../components/EmptyState';
import HorizontalBarChart from '../../components/HorizontalBarChart';
import Money from '../../components/Money';
import SectionHeading from '../../components/SectionHeading';
import Skeleton from '../../components/Skeleton';
import StatCard, { StatGrid } from '../../components/StatCard';
import StatusBadge from '../../components/StatusBadge';
import TextLink from '../../components/TextLink';
import { CONTRACT_COLORS } from '../../lib/dashboard';
import { formatAmount, formatMoney, formatPercent, formatTime, toNumber } from '../../lib/format';

const count = (value) => formatAmount(value, { decimals: 0 });
const plural = (n, one, many) => `${count(n)} ${n === 1 ? one : many}`;

/**
 * PB-40: the administrator's overview (App\Support\Dashboard\AdminDashboard), in four rows:
 *
 *   1. the work waiting, each tile opening its queue;
 *   2. platform totals: accounts, campaigns, amount funded and returned to investors, with a CSV
 *      export of every figure on the page;
 *   3. two charts: campaigns by status (bars, each status linking to its tab) and the amount
 *      funded by contract (a donut);
 *   4. payments needing attention, and the ledger's health (deferred: it reads every entry).
 *
 * Every figure comes from the server; this page only lays it out.
 */
export default function AdminPortal({ overview, ledger, exportUrl }) {
    const { queues, totals } = overview;

    return (
        <div className="space-y-8">
            <section aria-labelledby="queues-heading" className="space-y-4">
                <SectionHeading as="h2" id="queues-heading" title="Waiting for you" />
                <StatGrid>
                    {queues.map((queue) => (
                        <StatCard
                            key={queue.key}
                            label={queue.label}
                            value={queue.count}
                            icon={queue.icon}
                            action={
                                <TextLink href={queue.href} variant="action">
                                    Open<span className="sr-only">: {queue.label}</span>
                                </TextLink>
                            }
                        />
                    ))}
                </StatGrid>
            </section>

            <section aria-labelledby="totals-heading" className="space-y-4">
                <SectionHeading
                    as="h2"
                    id="totals-heading"
                    title="Platform totals"
                    description="Worked out from the records each time the page opens."
                    actions={
                        <Button href={exportUrl} external download variant="secondary" size="sm" iconLeft="download-simple">
                            Export summary (CSV)
                        </Button>
                    }
                />
                <StatGrid>
                    <StatCard label="Customer accounts" value={totals.customers} icon="users">
                        {count(totals.verified)} verified · {totals.byType.map((type) => `${count(type.count)} ${type.label}`).join(', ')}
                    </StatCard>
                    <StatCard label="Campaigns" value={totals.campaigns} icon="briefcase">
                        {count(totals.live)} live now
                    </StatCard>
                    <StatCard label="Amount funded" value={totals.funded} format="money" icon="hand-coins">
                        Paid out to borrowers across {plural(totals.fundedCampaigns, 'campaign', 'campaigns')}. {formatMoney(totals.raising)} held for live campaigns.
                    </StatCard>
                    <StatCard label="Returned to investors" value={totals.returned} format="money" icon="trend-up">
                        Capital and returns, from {plural(totals.paidInstalments, 'paid instalment or period', 'paid instalments and periods')}.
                    </StatCard>
                </StatGrid>
            </section>

            <div className="grid gap-6 @bp-lg/shell:grid-cols-2">
                <StatusChart rows={overview.campaignsByStatus} total={totals.campaigns} />
                <ContractChart rows={overview.fundedByContract} total={totals.funded} />
            </div>

            <div className="grid items-start gap-6 @bp-lg/shell:grid-cols-2">
                <Payments payments={overview.payments} totals={totals} />
                <Deferred data="ledger" fallback={<LedgerLoading />}>
                    <LedgerHealth ledger={ledger} />
                </Deferred>
            </div>
        </div>
    );
}

/** Campaigns by status, as bars in the campaign list's tab order; the legend links to each tab. */
export function StatusChart({ rows, total }) {
    const busiest = [...rows].sort((a, b) => b.count - a.count)[0];

    return (
        <Card>
            <div className="space-y-5">
                <ChartFrame
                    title="Campaigns by status"
                    takeaway={total > 0 ? `${plural(total, 'campaign', 'campaigns')}, most of them ${busiest.label.toLowerCase()} (${count(busiest.count)}).` : 'No campaigns yet.'}
                    table={{ columns: ['Status', 'Campaigns'], rows: rows.map((row) => [row.label, count(row.count)]) }}
                >
                    {total > 0 ? (
                        <HorizontalBarChart data={rows.map((row) => ({ label: row.label, value: row.count, color: 'var(--color-chart-1)' }))} format={count} />
                    ) : (
                        <EmptyState kind="search" compact title="No campaigns yet" />
                    )}
                </ChartFrame>
                <ul aria-label="Open the campaigns with each status" className="flex flex-wrap gap-x-5 gap-y-2">
                    {rows.map((row) => (
                        <li key={row.status}>
                            <TextLink href={row.href}>
                                {row.label}
                                <span className="sr-only">: {plural(row.count, 'campaign', 'campaigns')}</span>
                            </TextLink>
                        </li>
                    ))}
                </ul>
            </div>
        </Card>
    );
}

/** The amount paid out to borrowers, by contract, as a donut with the total in the centre. */
export function ContractChart({ rows, total }) {
    const amount = toNumber(total);
    const share = (row) => (amount > 0 ? (toNumber(row.amount) / amount) * 100 : 0);
    const top = [...rows].sort((a, b) => toNumber(b.amount) - toNumber(a.amount))[0];

    return (
        <Card>
            <ChartFrame
                title="Amount funded by contract"
                takeaway={amount > 0 ? `${formatMoney(total)} paid out, ${formatPercent(share(top))} of it as ${top.label}.` : 'Nothing has been paid out yet.'}
                legend={amount > 0 ? rows.map((row) => ({ label: `${row.label} ${formatPercent(share(row))}`, color: CONTRACT_COLORS[row.contract] })) : []}
                table={
                    amount > 0 ? { columns: ['Contract', 'Share', 'Funded'], rows: rows.map((row) => [row.label, formatPercent(share(row)), formatMoney(row.amount)]) } : undefined
                }
            >
                {amount > 0 ? (
                    <div className="flex justify-center">
                        <DonutChart
                            data={rows.map((row) => ({ label: row.label, value: toNumber(row.amount), color: CONTRACT_COLORS[row.contract] }))}
                            centerLabel={formatMoney(total)}
                            centerCaption="funded"
                        />
                    </div>
                ) : (
                    <EmptyState kind="search" compact title="Nothing paid out yet" />
                )}
            </ChartFrame>
        </Card>
    );
}

/** Late instalments and Mudarabah reports waiting or missing, each linking to the filtered list. */
export function Payments({ payments, totals }) {
    const waiting = payments.reduce((sum, kind) => sum + kind.count, 0);

    return (
        <Card
            title="Payments needing attention"
            description="Late payments have no fee or extra charge. A Mudarabah’s planned capital return is never late: its business report is waiting or not yet in."
            footer={
                <Button href="/admin/payments" variant="secondary" size="sm" iconRight="arrow-right">
                    Open payments
                </Button>
            }
        >
            <DescriptionList
                items={[
                    ...payments.map((kind) => [
                        <TextLink key={kind.kind} href={kind.href}>
                            {kind.label}
                        </TextLink>,
                        count(kind.count),
                        true,
                    ]),
                    ['Late instalments: amount', <Money key="late" value={totals.lateAmount} />],
                    ['Losses borne by Mudarabah investors', <Money key="loss" value={totals.lossesBorne} />],
                ]}
            />
            {waiting === 0 && <p className="mt-4 text-small text-ink-muted">Every payment is on schedule.</p>}
        </Card>
    );
}

/** PB-18's checks over the whole ledger: it reconciles, or the first problems found. */
export function LedgerHealth({ ledger }) {
    return (
        <Card
            title="Ledger health"
            actions={<StatusBadge status={ledger.ok ? 'verified' : 'failed'}>{ledger.ok ? 'Reconciles' : `${plural(ledger.count, 'problem', 'problems')}`}</StatusBadge>}
        >
            <div className="space-y-4">
                {ledger.ok ? (
                    <p className="text-body text-ink">
                        Every check passes over {plural(ledger.transfers, 'transfer', 'transfers')}: double entry, unbroken balances, no wallet below zero, money conserved, escrow
                        matching held pledges, and every payout matching its repayment or report.
                    </p>
                ) : (
                    <Alert tone="danger" role="alert" title="The ledger doesn’t reconcile">
                        <BulletList items={ledger.problems} />
                        {ledger.count > ledger.problems.length && (
                            <p className="mt-2">And {count(ledger.count - ledger.problems.length)} more. Run php artisan wallet:reconcile for the full list.</p>
                        )}
                    </Alert>
                )}
                <p className="text-small text-ink-muted">Checked at {formatTime(ledger.checkedAt)}, when this page opened. Simulated wallet, no real money.</p>
            </div>
        </Card>
    );
}

function LedgerLoading() {
    return (
        <Card title="Ledger health">
            <div className="space-y-3" aria-busy="true" aria-label="Checking the ledger">
                <Skeleton height={16} />
                <Skeleton height={16} width="80%" />
                <Skeleton height={16} width="60%" />
            </div>
        </Card>
    );
}

AdminPortal.layout = { title: 'Overview' };
