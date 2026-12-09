import { formatAmount, formatTime } from '../lib/format';
import Skeleton from './Skeleton';
import StatusBadge from './StatusBadge';

const count = (n) => formatAmount(n, { decimals: 0 });

/**
 * PB-40: the ledger's health in one slim strip under the admin overview's totals: a pill
 * ("Reconciles", or how many problems), one line saying what was checked or the first problem,
 * the time it was checked, and an action at the end (the summary export).
 *
 *   <LedgerHealthStrip ledger={{ ok: true, count: 0, problems: [], transfers: 765, checkedAt: '…' }} action={<Button …/>} />
 *   <LedgerHealthStrip action={…} />    while the check is still running (a deferred prop)
 *
 * `ledger` is App\Support\Dashboard\AdminDashboard::ledger(): PB-18's checks over every entry.
 */
export default function LedgerHealthStrip({ ledger, action }) {
    const loading = !ledger;
    const more = ledger && ledger.count > 1 ? ` And ${count(ledger.count - 1)} more: run php artisan wallet:reconcile for the full list.` : '';

    return (
        <section aria-label="Ledger health" aria-busy={loading || undefined} className="@container rounded-xl bg-surface px-5 py-3 shadow-card">
            <div className="flex flex-wrap items-center gap-x-4 gap-y-2 @2xl:flex-nowrap">
                <span className="text-small-strong whitespace-nowrap text-ink">Ledger health</span>
                {loading ? (
                    <span className="flex min-w-0 flex-1 items-center gap-3" aria-label="Checking the ledger">
                        <Skeleton width={96} height={24} radius="pill" />
                        <Skeleton height={14} />
                    </span>
                ) : (
                    <>
                        <StatusBadge status={ledger.ok ? 'verified' : 'failed'} size="sm">
                            {ledger.ok ? 'Reconciles' : `${count(ledger.count)} ${ledger.count === 1 ? 'problem' : 'problems'}`}
                        </StatusBadge>
                        {/* Until the strip is one line, the sentence has a line of its own: sharing one,
                            it would be squeezed to whatever the pill and the button leave. */}
                        <p className="min-w-0 basis-full text-small text-ink-muted @2xl:flex-1 @2xl:truncate" role={ledger.ok ? undefined : 'alert'}>
                            {ledger.ok ? `Double entry, balances, escrow and every payout check out over ${count(ledger.transfers)} transfers.` : `${ledger.problems[0]}${more}`}
                        </p>
                        <span className="text-small whitespace-nowrap tabular-nums text-ink-muted">Checked {formatTime(ledger.checkedAt)}</span>
                    </>
                )}
                {action && <span className="shrink-0 @2xl:ml-auto">{action}</span>}
            </div>
        </section>
    );
}
