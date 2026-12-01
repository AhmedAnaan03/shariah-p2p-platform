import { Link } from '@inertiajs/react';
import { motion } from 'motion/react';
import { fundingPercent, investorsText, rateLabel } from '../lib/campaigns';
import cx from '../lib/cx';
import { daysLeftText, formatAmount } from '../lib/format';
import { liftProps, tileVariants, useReducedMotion } from '../lib/motion';
import Badge from './Badge';
import ContractBadge from './ContractBadge';
import ProgressBar from './ProgressBar';
import RiskGrade from './RiskGrade';
import Skeleton from './Skeleton';
import StatusBadge from './StatusBadge';

const MotionLink = motion.create(Link);

/**
 * A campaign in the marketplace grid (docs/design-system/components/CampaignCard.md): its
 * contract and risk grade, the title, business and purpose, the terms, and funding progress.
 * The whole card links to the campaign page.
 *
 *   <CampaignCard name="Dive compressor" business="Reef Dive Supplies" sector="Tourism and hospitality"
 *       purpose="Growth" contract="murabahah" amount={95000} raised={0} tenure={48} rate="7.5%" rateUnit="in total"
 *       investors={0} daysLeft={5} href="/investor/campaigns/12" />
 *
 * - Follows the platform mode like everything else; a Murabahah or Mudarabah always carries the
 *   ShariahBadge with its contract badge, so it is recognisable on a conventional page too.
 * - The label above `rate` follows the contract: Interest / Markup / Profit share, and
 *   `rateUnit` ("a year", "in total") sits under it, so a markup is never read as a yearly rate.
 * - Terms are three aligned columns of label, figure and unit; figures never wrap.
 * - No `grade` yet: "Not yet scored" (until PB-25).
 * - A tile of the page entry. A link card lifts 2 px on hover and presses to 0.99 on spring.smooth,
 *   and its shadow deepens to shadow-card-hover (2-Motion.md, pattern 3). Reduced motion: no lift,
 *   the shadow still deepens.
 * - `state="loading"`: a skeleton of the same size.
 */
export default function CampaignCard({ name, business, sector, purpose, contract, grade, amount, raised = 0, tenure, rate, rateUnit, investors = 0, daysLeft, status, href, state }) {
    const frame = 'flex h-full flex-col gap-4 rounded-xl bg-surface p-5 shadow-card @bp-sm/shell:p-7';
    const reduced = useReducedMotion();
    const tile = tileVariants(reduced);

    if (state === 'loading') {
        return (
            <div className={frame} aria-hidden="true">
                <Skeleton width="40%" height={20} />
                <Skeleton width="80%" height={24} />
                <Skeleton width="60%" />
                <Skeleton height={48} radius="md" />
                <Skeleton height={8} />
            </div>
        );
    }

    const percent = fundingPercent(raised, amount);
    const content = (
        <>
            <div className="flex flex-wrap items-start justify-between gap-2">
                <ContractBadge type={contract} size="sm" />
                {grade ? (
                    <RiskGrade grade={grade} size="sm" />
                ) : (
                    <Badge tone="neutral" icon="hourglass" size="sm">
                        Not yet scored
                    </Badge>
                )}
            </div>

            <div className="min-w-0">
                <h3 className="text-title text-ink">{name}</h3>
                <p className="mt-1 text-small text-ink-muted">{[business, sector, purpose].filter(Boolean).join(' · ')}</p>
            </div>

            {/* Three columns on a subgrid with three shared rows: the labels, the figures and the
                units. Every figure stays on one line and every unit sits under its figure, so the
                columns line up on any card width and nothing breaks mid-value. */}
            <dl className="grid grid-cols-3 gap-x-3 border-y border-line py-3">
                <TermColumn label="Target" unit="MVR">
                    {formatAmount(amount, { decimals: 0 })}
                </TermColumn>
                <TermColumn label={rateLabel(contract)} unit={rateUnit}>
                    {rate}
                </TermColumn>
                <TermColumn label="Tenure" unit={tenure === 1 ? 'month' : 'months'}>
                    {tenure}
                </TermColumn>
            </dl>

            <div className="mt-auto space-y-2">
                <ProgressBar value={percent} max={100} label={`${name}: ${percent}% funded`} size="sm" />
                <div className="flex flex-wrap items-center justify-between gap-2 text-small text-ink-muted">
                    <span>
                        <span className="tabular-nums text-ink-muted">{percent}%</span> funded · {investorsText(investors)}
                    </span>
                    {status && status !== 'live' ? (
                        <StatusBadge status={status} size="sm" />
                    ) : (
                        <Badge tone="info" icon="clock" size="sm">
                            {daysLeftText(daysLeft)}
                        </Badge>
                    )}
                </div>
            </div>
        </>
    );

    if (!href) {
        return (
            <motion.article variants={tile} className={frame}>
                {content}
            </motion.article>
        );
    }

    return (
        <MotionLink
            href={href}
            variants={tile}
            {...liftProps(reduced)}
            className={cx(frame, 'transition-shadow duration-(--duration-fast) ease-out hover:shadow-card-hover')}
        >
            {content}
        </MotionLink>
    );
}

/**
 * One column of the terms block: label, figure, unit, each on its own row of the dl's subgrid.
 * The figure never wraps; a long label or unit wraps by word within its row, and the rows grow
 * together across the three columns.
 */
function TermColumn({ label, unit, children }) {
    return (
        <div className="row-span-3 grid min-w-0 grid-rows-subgrid gap-y-0.5">
            <dt className="text-small text-ink-muted">{label}</dt>
            <dd className="tabular-nums text-money whitespace-nowrap text-ink">{children}</dd>
            {unit ? <dd className="text-small text-ink-muted">{unit}</dd> : <dd aria-hidden="true" />}
        </div>
    );
}
