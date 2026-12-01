import { formatPercent } from '../lib/format';
import Icon from './Icon';
import RiskGrade, { GRADE_MEANINGS } from './RiskGrade';
import Skeleton from './Skeleton';

/**
 * A campaign's AI-assisted risk grade (component-api.d.ts, RiskGradeCard): the 64 px grade
 * chip, what it means, the estimated chance of missed repayments and the model version.
 *
 * - `ready` (with `grade`): the grade.
 * - `scoring`: "Scoring…" (or `heading`) with the loading skeleton in place of the grade chip.
 * - `pending` (the default without a grade): the space is kept and labelled, with `sentence`
 *   saying why there is no grade yet. PB-17 reserves it; PB-25 and PB-26 fill it.
 *
 * `children` go under it: the explanation (RiskExplanation, PB-26) or its placeholder.
 *
 * PB-26: `heading` replaces "Grade B: Low risk" (e.g. "Owner risk (model): B"), with `meaning`
 * then shown under it ("Low owner risk" for a Mudarabah); `probabilityLabel` replaces
 * "Estimated chance of missed repayments" where a request has no repayments to miss.
 */
export default function RiskGradeCard({ grade, probability, sentence, model, state, title = 'Not yet scored', heading, meaning, probabilityLabel = 'Estimated chance of missed repayments', children }) {
    const shown = state ?? (grade ? 'ready' : 'pending');

    return (
        <div className="space-y-5">
            <div className="flex items-center gap-4">
                {shown === 'ready' && <RiskGrade grade={grade} size="lg" />}
                {shown === 'scoring' && (
                    <span className="shrink-0">
                        <Skeleton height={44} width={44} radius="sm" delay={0} />
                    </span>
                )}
                {shown === 'pending' && (
                    <span aria-hidden="true" className="inline-grid size-11 shrink-0 place-items-center rounded-sm border border-dashed border-control-border bg-surface-sunken text-ink-muted">
                        <Icon name="hourglass" size={24} />
                    </span>
                )}
                <div className="min-w-0">
                    <p className="text-heading text-ink">
                        {shown === 'ready' ? (heading ?? `Grade ${grade}: ${meaning ?? GRADE_MEANINGS[grade]}`) : shown === 'scoring' ? (heading ?? 'Scoring…') : title}
                    </p>
                    {shown === 'ready' && heading && <p className="mt-1 text-body text-ink-muted">{meaning ?? GRADE_MEANINGS[grade]}</p>}
                    {shown === 'ready' && probability !== undefined && probability !== null && (
                        <p className="mt-1 text-body text-ink-muted">
                            {probabilityLabel}: <span className="tabular-nums">{formatPercent(probability)}</span>
                        </p>
                    )}
                    {sentence && <p className="mt-1 max-w-prose text-body text-ink-muted">{sentence}</p>}
                    {shown === 'ready' && model && <p className="mt-1 tabular-nums text-small text-ink-muted">Model {model}</p>}
                </div>
            </div>
            {children}
        </div>
    );
}
