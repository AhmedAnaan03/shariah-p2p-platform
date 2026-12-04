import { motion } from 'motion/react';
import { tileVariants, useReducedMotion } from '../lib/motion';
import { SIMULATED } from '../lib/wallet';
import { formatDate } from '../lib/format';
import Button from './Button';
import Icon from './Icon';
import Money from './Money';

/**
 * The simulated wallet (component-api.d.ts, WalletCard; PB-18): the available balance, the money
 * held in pledges, Top up and Withdraw, and the latest movements. The balance shows its value on
 * first view and rolls to a new one when a top-up or withdrawal lands (spring.number; set at once
 * with reduced motion). It always says the money is simulated (README, "Voice and content").
 *
 *   <WalletCard available={12500} held={5000} transactions={[{ title: 'Top-up', date, amount: 10000 }]}
 *       onTopUp={...} onWithdraw={...} />
 *
 * `amount` in transactions is positive into the wallet and negative out of it. Leave out
 * onTopUp / onWithdraw to hide the buttons (an account that can't move money yet).
 */
export default function WalletCard({ available, held, transactions = [], onTopUp, onWithdraw }) {
    const reduced = useReducedMotion();

    return (
        <motion.section
            variants={tileVariants(reduced)}
            aria-labelledby="wallet-title"
            className="min-w-0 rounded-xl bg-surface p-5 shadow-card @bp-sm/shell:p-7"
        >
            <div className="flex flex-wrap items-start justify-between gap-4">
                <div className="min-w-0">
                    <h2 id="wallet-title" className="text-caption text-ink-muted uppercase">
                        Available balance
                    </h2>
                    <p className="mt-2" aria-live="polite">
                        {/* On a narrow card a long balance puts "MVR" above the figure instead of overflowing. */}
                        <Money value={available} size="figure-xl" className="flex-wrap" roll />
                    </p>
                    {/* ACCOUNTS-1: null for an account that doesn't invest (an SME, or an Individual who only borrows). */}
                    {held !== null && held !== undefined && (
                        <p className="mt-2 text-small text-ink-muted">
                            Held in pledges: <Money value={held} />
                        </p>
                    )}
                </div>
                {(onTopUp || onWithdraw) && (
                    <div className="flex flex-wrap gap-2">
                        {onTopUp && (
                            <Button iconLeft="plus" onClick={onTopUp}>
                                Top up
                            </Button>
                        )}
                        {onWithdraw && (
                            <Button variant="secondary" iconLeft="minus" onClick={onWithdraw}>
                                Withdraw
                            </Button>
                        )}
                    </div>
                )}
            </div>

            <p className="mt-4 flex items-center gap-2 rounded-lg bg-surface-sunken px-3 py-2 text-small text-ink-muted">
                <Icon name="info" size={16} className="text-ink-muted" />
                {SIMULATED}
            </p>

            {transactions.length > 0 && (
                <ul className="mt-5 divide-y divide-line border-t border-line">
                    {transactions.map((entry, index) => (
                        <li key={index} className="flex items-center justify-between gap-3 py-3">
                            <div className="min-w-0">
                                <p className="truncate text-body text-ink">{entry.title}</p>
                                <p className="text-small text-ink-muted">{formatDate(entry.date)}</p>
                            </div>
                            <Money value={entry.amount} sign className={Number(entry.amount) > 0 ? 'text-accent-ink' : 'text-ink'} />
                        </li>
                    ))}
                </ul>
            )}
        </motion.section>
    );
}
