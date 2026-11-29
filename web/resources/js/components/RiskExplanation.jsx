import { Bar, BarChart, Cell, ReferenceLine, ResponsiveContainer, XAxis, YAxis } from 'recharts';
import { duration, useReducedMotion } from '../lib/motion';
import Button from './Button';
import Icon from './Icon';
import Spinner from './Spinner';
import TextLink from './TextLink';

// README, "Motion": bars grow over duration-slow. Recharts animates one <Bar> as a whole, so
// the 40 ms stagger between rows isn't possible here; with reduced motion there is none at all.
const ROW_HEIGHT = 36;
const TICK = { fill: 'var(--color-chart-axis)', fontSize: 'var(--text-body-sm)' };

const DIRECTION = {
    raises: { icon: 'arrow-up', text: 'raises risk', sign: '+' },
    lowers: { icon: 'arrow-down', text: 'lowers risk', sign: '−' },
};

/**
 * Why a request got its risk grade (docs/design-system/components/RiskExplanation.md; PB-26):
 * a diverging bar chart of the factors that moved the score most, each repeated underneath in
 * words with an arrow and a signed value, so it reads without colour.
 *
 * - `factors`: `{ label, effect, direction, phrase? }`. `effect` is the factor's signed share of
 *   how far this score moved, in percent (positive raises the risk). The design system's
 *   percentage points of probability can't be worked out honestly from SHAP values, which are
 *   in log-odds before calibration (docs/decisions.md, 29 Nov 2026). The first five are shown.
 * - `considered`: `{ label, phrase }` factors listed with their neutral description only, with
 *   no direction (a borrower's housing and repayment burden).
 * - `state`: `ready` | `scoring` | `pending` | `failed`; `onRetry` adds "Try again" to failed.
 *
 *   <RiskExplanation factors={risk.factors} considered={risk.considered} model="1.0.0" />
 */
export default function RiskExplanation({ factors = [], considered = [], summary, model, state = 'ready', onRetry, retrying = false, howHref, scaleLabel = 'Share of this score’s movement' }) {
    const reduced = useReducedMotion();

    if (state === 'scoring' || state === 'pending') {
        return (
            <p className="flex items-center gap-3 text-body text-text-secondary">
                <Spinner size={20} label={state === 'scoring' ? 'Scoring' : undefined} />
                {state === 'scoring' ? 'Scoring…' : 'Score pending, we’ll update this automatically.'}
            </p>
        );
    }

    if (state === 'failed') {
        return (
            <div className="space-y-3">
                <p className="flex items-start gap-3 text-body text-text-secondary">
                    <Icon name="warning-circle" className="mt-0.5 text-danger" />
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

    const shown = factors.slice(0, 5);
    const max = Math.max(1, ...shown.map((f) => Math.abs(f.effect)));

    return (
        <div className="space-y-4">
            {summary && <p className="max-w-prose text-body text-text-secondary">{summary}</p>}

            {shown.length > 0 && (
                <>
                    {/* The words below say everything the bars do, so the chart is hidden from screen readers
                        and keyboard focus: Recharts' own keyboard layer is turned off, as the list is the
                        accessible version (axe: aria-hidden-focus). */}
                    <div aria-hidden="true">
                        <ResponsiveContainer width="100%" height={shown.length * ROW_HEIGHT + 8}>
                            <BarChart layout="vertical" data={shown} margin={{ top: 4, right: 8, bottom: 4, left: 0 }} barCategoryGap={8} accessibilityLayer={false}>
                                <XAxis type="number" domain={[-max, max]} hide />
                                <YAxis type="category" dataKey="label" axisLine={false} tickLine={false} tick={TICK} width={180} />
                                <ReferenceLine x={0} stroke="var(--color-border-strong)" />
                                <Bar
                                    dataKey="effect"
                                    isAnimationActive={!reduced}
                                    animationDuration={duration.slow * 1000}
                                    animationEasing="ease-out"
                                    animationBegin={0}
                                >
                                    {shown.map((factor) => (
                                        <Cell
                                            key={factor.label}
                                            fill={factor.effect >= 0 ? 'var(--color-chart-raise)' : 'var(--color-chart-lower)'}
                                            radius={factor.effect >= 0 ? [0, 4, 4, 0] : [4, 0, 0, 4]}
                                        />
                                    ))}
                                </Bar>
                            </BarChart>
                        </ResponsiveContainer>
                    </div>
                    <p className="text-body-sm text-text-muted">{scaleLabel}</p>

                    <ul className="space-y-3">
                        {shown.map((factor) => {
                            const direction = DIRECTION[factor.direction] ?? DIRECTION.raises;
                            return (
                                <li key={factor.label} className="flex items-start gap-3">
                                    <Icon name={direction.icon} className={factor.direction === 'lowers' ? 'mt-0.5 text-primary' : 'mt-0.5 text-text-secondary'} />
                                    <div className="min-w-0">
                                        <p className="text-body text-text">
                                            <span className="font-medium">{factor.label}</span> {direction.text}{' '}
                                            <span className="font-mono text-text-secondary">
                                                {direction.sign}
                                                {Math.abs(factor.effect).toFixed(1)}%
                                            </span>
                                        </p>
                                        {factor.phrase && <p className="max-w-prose text-body-sm text-text-secondary">{factor.phrase}</p>}
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                </>
            )}

            {considered.length > 0 && (
                <div className="space-y-2">
                    <p className="text-label text-text">Also considered</p>
                    <ul className="space-y-2">
                        {considered.map((factor) => (
                            <li key={factor.label} className="text-body-sm text-text-secondary">
                                <span className="font-medium text-text">{factor.label}:</span> {factor.phrase}
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            {(model || howHref) && (
                <p className="flex flex-wrap items-center gap-x-4 gap-y-1 text-body-sm text-text-muted">
                    {model && <span className="font-mono text-code">Model {model}</span>}
                    {howHref && <TextLink href={howHref}>How is this calculated?</TextLink>}
                </p>
            )}
        </div>
    );
}
