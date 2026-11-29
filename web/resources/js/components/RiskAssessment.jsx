import Alert from './Alert';
import Badge from './Badge';
import DescriptionList from './DescriptionList';
import HealthCheckList from './HealthCheckList';
import RiskExplanation from './RiskExplanation';
import RiskGradeCard from './RiskGradeCard';

const PENDING = {
    pending: 'The risk service is scoring this request. The grade appears here automatically.',
    failed: 'The risk service couldn’t score this request yet.',
};

/**
 * A request's risk, as RiskPresenter shapes it for one audience (PB-26, PB-61): the model's
 * grade with its explanation, and for an SME the business health check, shown as two separate
 * things ("Owner risk (model): C" and "Business health (rules): 4 of 6 checks passed").
 *
 * The props decide what is shown, not the audience: the server leaves out what a role may not
 * see (an investor gets no probability, no sentences and no values; a borrower gets no
 * direction for housing). Admin-only fields (`probability`, `threshold`, `outOfRange`,
 * `advisory`) only appear when present.
 *
 *   <RiskAssessment risk={risk} health={health} onRetry={retry} />
 */
export default function RiskAssessment({ risk, health, onRetry, retrying = false }) {
    const ready = risk.state === 'ready';

    return (
        <div className="space-y-8">
            <RiskGradeCard
                state={ready ? 'ready' : 'pending'}
                grade={risk.grade}
                heading={ready ? `${risk.label}: ${risk.grade}` : undefined}
                meaning={risk.meaning}
                probability={risk.probability}
                probabilityLabel={risk.probabilityLabel}
                model={risk.model}
                title={`${risk.label}: ${risk.state === 'failed' ? 'not scored yet' : 'score pending'}`}
                sentence={ready ? risk.description : PENDING[risk.state]}
            >
                <div className="space-y-5">
                    {risk.caveat && (
                        <Alert tone="warning" role="note">
                            {risk.caveat}
                        </Alert>
                    )}
                    {risk.advisory && (
                        <Alert tone="info" role="note" title="The grade is advisory">
                            {risk.advisory}
                        </Alert>
                    )}
                    {ready && risk.threshold && (
                        <Badge tone={risk.flagged ? 'warning' : 'neutral'} icon={risk.flagged ? 'magnifying-glass' : 'check'}>
                            {risk.threshold}
                        </Badge>
                    )}
                    {(ready || risk.state === 'failed') && (
                        <RiskExplanation
                            state={risk.state}
                            factors={risk.factors}
                            considered={risk.considered}
                            onRetry={onRetry}
                            retrying={retrying}
                        />
                    )}
                    {risk.error && <p className="font-mono text-code text-text-muted">{risk.error}</p>}
                    {ready && risk.outOfRange && risk.outOfRange.length > 0 && (
                        <Alert tone="info" role="note" title="Outside what the model was trained on">
                            <DescriptionList columns={1} items={risk.outOfRange.map((flag) => [`${flag.label}: ${flag.value}`, flag.reason])} />
                        </Alert>
                    )}
                </div>
            </RiskGradeCard>

            {health && <HealthCheckList label={health.label} summary={health.summary} description={health.description} checks={health.checks} />}
        </div>
    );
}
