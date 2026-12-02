import Icon from '../Icon';
import ProgressBar from '../ProgressBar';
import StatusBadge from '../StatusBadge';
import { useLanding } from './LandingContext';
import Reveal, { SectionHeading } from './Reveal';

/**
 * "Controls you can see" (PB-64): the double-entry ledger, periodic KYC, escrow and human review,
 * each with a small example. Every claim here is how the app works (issue #97): payouts and
 * withdrawals are automatic, so the review tile names only financing requests and Mudarabah
 * period reports.
 */
export default function TrustTiles() {
    const { copy } = useLanding();
    const trust = copy.trust;

    return (
        <section aria-labelledby="lp-trust-title" className="relative py-38 max-md:py-26">
            <div className="mx-auto w-full max-w-310 px-8 max-md:px-5">
                <SectionHeading id="lp-trust-title" eyebrow={trust.eyebrow} title={trust.title} />

                <ul role="list" className="mt-20 grid grid-cols-4 gap-6 max-lg:grid-cols-2 max-md:mt-12 max-md:grid-cols-1">
                    <Tile icon="file-text" words={trust.ledger} order={0}>
                        <dl className="lp-ledger tabular-nums" aria-label={trust.ledger.exampleLabel}>
                            {trust.ledger.rows.map(([account, amount]) => (
                                <div key={account} className="flex justify-between gap-2 py-1">
                                    <dt className="text-ink-muted">{account}</dt>
                                    <dd>{amount}</dd>
                                </div>
                            ))}
                        </dl>
                    </Tile>
                    <Tile icon="identification-card" words={trust.kyc} order={1}>
                        <div className="lp-mini flex flex-wrap items-center gap-2">
                            <StatusBadge status="verified">{trust.kyc.status}</StatusBadge>
                            <span className="text-small text-ink-muted">{trust.kyc.next}</span>
                        </div>
                    </Tile>
                    <Tile icon="lock" words={trust.escrow} order={2}>
                        <div className="lp-mini">
                            <ProgressBar value={72} label={trust.escrow.label} showValue />
                        </div>
                    </Tile>
                    <Tile icon="clipboard-text" words={trust.review} order={3}>
                        <div className="lp-mini flex flex-wrap items-center gap-2">
                            <StatusBadge status="under-review" />
                            <StatusBadge status="approved">{trust.review.approved}</StatusBadge>
                        </div>
                    </Tile>
                </ul>
            </div>
        </section>
    );
}

function Tile({ icon, words, order, children }) {
    return (
        <Reveal as="li" data-flood delay={order * 0.06} className="lp-tile flex min-h-85 flex-col gap-3.5 p-8 max-md:min-h-0">
            <span className="lp-icon-chip" aria-hidden="true">
                <Icon name={icon} size={20} />
            </span>
            <h3 className="text-title">{words.title}</h3>
            <p className="text-body text-ink-muted">{words.body}</p>
            <div className="mt-auto">{children}</div>
        </Reveal>
    );
}
