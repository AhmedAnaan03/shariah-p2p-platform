import { motion } from 'motion/react';
import { Fragment } from 'react';
import cx from '../lib/cx';
import { duration, spring, useReducedMotion } from '../lib/motion';
import Badge from './Badge';
import Button from './Button';
import Icon from './Icon';
import Skeleton from './Skeleton';
import Spinner from './Spinner';
import TextLink from './TextLink';

const DIRECTION = {
    raises: { icon: 'arrow-up', text: 'raises risk', short: 'raises', sign: '+' },
    lowers: { icon: 'arrow-down', text: 'lowers risk', short: 'lowers', sign: '−' },
};

/** PB-67: a factor the model did not assess (a pooled sector): no direction, no share. */
export const NOT_ASSESSED = 'not_assessed';

// 2-Motion.md, "Charts": bars grow from the zero line on spring.fill, duration-stagger (30 ms)
// apart; with reduced motion they are simply there.
const STAGGER = duration.stagger;

/**
 * Why a request got its risk grade (docs/design-system/components/RiskExplanation.md; PB-26):
 * a diverging bar chart of the factors that moved the score most, each repeated underneath in
 * words with an arrow and a signed value, so it reads without colour.
 *
 * - `factors`: `{ label, effect, direction, phrase?, value? }`. `effect` is the factor's signed
 *   share of how far this score moved, in percent (positive raises the risk). The design
 *   system's percentage points of probability can't be worked out honestly from SHAP values,
 *   which are in log-odds before calibration (docs/decisions.md, 29 Nov 2026). The first five
 *   are shown. `value` (admins only) is the applicant's answer, shown under the label.
 * - `shares`: false leaves the percentages out, so a bar is labelled only "raises" or "lowers"
 *   (investors, who see general groups rather than the borrower's details).
 * - `considered`: `{ label, phrase }` factors listed with their neutral description only, with
 *   no direction (a borrower's housing and repayment burden).
 * - `state`: `ready` | `scoring` | `pending` | `failed`; `onRetry` adds "Try again" to failed.
 * - PB-67: a factor whose `direction` is `not_assessed` (a sector the business-loan model had too
 *   few comparable loans for) gets no bar and no share: it is listed after the others with a
 *   neutral icon and a "Not assessed" pill, and its phrase says why.
 *
 *   <RiskExplanation factors={risk.factors} considered={risk.considered} model="1.0.0" />
 */
export default function RiskExplanation({ factors = [], considered = [], summary, model, state = 'ready', shares = true, onRetry, retrying = false, howHref, scaleLabel = 'Share of this score’s movement' }) {
    if (state === 'scoring') {
        return <ScoringRows />;
    }

    if (state === 'pending') {
        return (
            <p className="flex items-center gap-3 text-body text-ink-muted">
                <Spinner size={20} />
                Score pending, we’ll update this automatically.
            </p>
        );
    }

    if (state === 'failed') {
        return (
            <div className="space-y-3">
                <p className="flex items-start gap-3 text-body text-ink-muted">
                    <Icon name="warning-circle" className="mt-0.5 text-danger-ink" />
                    The risk service couldn’t score this request after several tries. Nothing about the request is lost.
                </p>
                {onRetry && (
                    <Button variant="secondary" size="sm" iconLeft="arrows-clockwise" onClick={onRetry} loading={retrying}>
                        Try again
                    </Button>
                )}
            </div>
        );
    }

    const assessed = factors.filter((factor) => factor.direction !== NOT_ASSESSED);
    const notAssessed = factors.filter((factor) => factor.direction === NOT_ASSESSED);
    const shown = assessed.slice(0, 5);

    return (
        <div className="space-y-4">
            {summary && <p className="max-w-prose text-body text-ink-muted">{summary}</p>}

            {shown.length > 0 && (
                <>
                    <FactorChart factors={shown} shares={shares} />
                    {shares && <p className="text-small text-ink-muted">{scaleLabel}</p>}

                    {/* v2 RiskExplanation factors: striped rows (ACCOUNTS-2), each with its direction in a
                        32 px round icon (lowers risk: success; raises: warning) and in words. */}
                    <ul>
                        {shown.map((factor) => {
                            const direction = DIRECTION[factor.direction] ?? DIRECTION.raises;
                            return (
                                <li key={factor.label} className="list-row flex items-start gap-3 py-3">
                                    <span
                                        aria-hidden="true"
                                        className={cx(
                                            'grid size-8 shrink-0 place-items-center rounded-full',
                                            factor.direction === 'lowers' ? 'bg-success-soft text-success-ink' : 'bg-warning-soft text-warning-ink',
                                        )}
                                    >
                                        <Icon name={direction.icon} size={18} />
                                    </span>
                                    <div className="min-w-0 pt-1">
                                        <p className="text-body text-ink">
                                            <span className="font-medium">{factor.label}</span> {direction.text}
                                            {shares && (
                                                <>
                                                    {' '}
                                                    <span className="tabular-nums text-ink-muted">
                                                        {direction.sign}
                                                        {Math.abs(factor.effect).toFixed(1)}%
                                                    </span>
                                                </>
                                            )}
                                        </p>
                                        {factor.value && <p className="text-small text-ink-muted">Answer: <span className="tabular-nums">{factor.value}</span></p>}
                                        {factor.phrase && <p className="max-w-prose text-small text-ink-muted">{factor.phrase}</p>}
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                </>
            )}

            {notAssessed.length > 0 && (
                <ul>
                    {notAssessed.map((factor) => (
                        <li key={factor.label} className="list-row flex items-start gap-3 py-3">
                            <span aria-hidden="true" className="grid size-8 shrink-0 place-items-center rounded-full bg-neutral-soft text-neutral-ink">
                                <Icon name="minus" size={18} />
                            </span>
                            <div className="min-w-0 space-y-1 pt-1">
                                <p className="flex flex-wrap items-center gap-2 text-body text-ink">
                                    <span className="font-medium">{factor.label}</span>
                                    <Badge tone="neutral" size="sm">
                                        Not assessed
                                    </Badge>
                                </p>
                                {factor.value && <p className="text-small text-ink-muted">Answer: {factor.value}</p>}
                                {factor.phrase && <p className="max-w-prose text-small text-ink-muted">{factor.phrase}</p>}
                            </div>
                        </li>
                    ))}
                </ul>
            )}

            {considered.length > 0 && (
                <div className="space-y-2">
                    <p className="text-small-strong text-ink">Also considered</p>
                    <ul className="space-y-2">
                        {considered.map((factor) => (
                            <li key={factor.label} className="text-small text-ink-muted">
                                <span className="font-medium text-ink">{factor.label}:</span> {factor.phrase}
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            {(model || howHref) && (
                <p className="flex flex-wrap items-center gap-x-4 gap-y-1 text-small text-ink-muted">
                    {model && <span className="tabular-nums">Model {model}</span>}
                    {howHref && <TextLink variant="action" href={howHref}>How is this calculated?</TextLink>}
                </p>
            )}
        </div>
    );
}

/**
 * The diverging bars. Each row is a label next to its own track, so a long label wraps and
 * makes its row taller instead of running into the bar. The label column is as wide as the
 * longest label (up to 40% of the chart) and sits right against the plot. Below 28rem of chart
 * width the label goes above its bar instead.
 *
 * The axis is symmetric (-max..max around a centred zero line), so a bar to the left and one
 * to the right can be compared by length. Every bar ends in a short label ("raises · 34%"), so
 * the chart doesn't depend on colour. The words below repeat all of it, so the chart is hidden
 * from screen readers.
 */
function FactorChart({ factors, shares }) {
    const reduced = useReducedMotion();
    const max = Math.max(...factors.map((f) => Math.abs(f.effect))) || 1;

    return (
        <div aria-hidden="true" className="@container max-w-2xl">
            <div className="grid grid-cols-1 gap-y-3 @md:grid-cols-[fit-content(40%)_minmax(0,1fr)] @md:gap-x-3 @md:gap-y-0">
                {factors.map((factor, index) => (
                    <Fragment key={factor.label}>
                        <div className="space-y-1 @md:contents">
                            <div className="min-w-0 text-small text-ink @md:self-center @md:py-1.5 @md:text-end">
                                <p>{factor.label}</p>
                                {factor.value && <p className="tabular-nums text-small text-ink-muted">{factor.value}</p>}
                            </div>
                            <FactorBar effect={factor.effect} max={max} caption={caption(factor, shares)} wide={shares} reduced={reduced} delay={index * STAGGER} />
                        </div>
                    </Fragment>
                ))}
            </div>
        </div>
    );
}

/**
 * "raises · 34%", or only "raises" without shares. A share under half a percent reads "<1%".
 */
export function caption(factor, shares = true) {
    const word = (DIRECTION[direction(factor)] ?? DIRECTION.raises).short;
    if (!shares) {
        return word;
    }
    const size = Math.abs(factor.effect);

    return `${word} · ${size < 0.5 ? '<1' : Math.round(size)}%`;
}

function direction(factor) {
    return factor.direction ?? (factor.effect < 0 ? 'lowers' : 'raises');
}

/**
 * One bar: its own shape rather than a shared radius, because only the outer end is rounded and
 * which end that is depends on the sign. A bar to the right (raises) is rounded on the right, a
 * bar to the left (lowers) on the left; the end on the zero line stays square.
 *
 * Each half keeps room at its outer edge for the caption (`wide` for "raises · 34%", narrower
 * for "raises" alone), and the bar's length is a share of the rest, so every bar uses the same
 * scale and the caption never leaves the chart.
 */
export function FactorBar({ effect, max, caption: text, wide = true, reduced = false, delay = 0 }) {
    const raises = effect >= 0;
    const width = `${Math.min(1, Math.abs(effect) / max) * 100}%`;
    const bar = (
        <motion.span
            className={cx('block h-5 shrink-0', raises ? 'rounded-e-sm bg-chart-2' : 'rounded-s-sm bg-chart-1')}
            data-shape={raises ? 'rounded-end' : 'rounded-start'}
            initial={reduced ? false : { width: 0 }}
            animate={{ width }}
            style={reduced ? { width } : undefined}
            transition={{ ...spring.fill, delay }}
        />
    );
    const label = <span className="shrink-0 whitespace-nowrap text-small tabular-nums text-ink-muted">{text}</span>;

    return (
        <div className="relative grid min-h-9 grid-cols-2">
            <span className="absolute inset-y-0 left-1/2 w-px -translate-x-1/2 bg-control-border" />
            <div className={cx('flex items-center justify-end gap-1.5', wide ? 'ps-22' : 'ps-14')}>
                {!raises && (
                    <>
                        {label}
                        {bar}
                    </>
                )}
            </div>
            <div className={cx('flex items-center gap-1.5', wide ? 'pe-22' : 'pe-14')}>
                {raises && (
                    <>
                        {bar}
                        {label}
                    </>
                )}
            </div>
        </div>
    );
}

/**
 * While the score is being worked out: the design system's skeleton in the chart's shape. The
 * region says it is busy; the skeleton itself is hidden from screen readers.
 */
function ScoringRows() {
    return (
        <div aria-busy="true" className="max-w-2xl space-y-3">
            <p className="text-body text-ink-muted">Scoring…</p>
            {['60%', '45%', '30%'].map((width) => (
                <div key={width} className="grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)] items-center gap-3">
                    <Skeleton height={14} />
                    <Skeleton width={width} height={20} />
                </div>
            ))}
        </div>
    );
}
