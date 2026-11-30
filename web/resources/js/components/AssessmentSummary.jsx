import { TEXT } from '../lib/dashboard';
import RiskGradeCard from './RiskGradeCard';

/**
 * The summary of a request's assessment on the borrower dashboard (PB-38): the model's grade
 * (RiskGradeCard) and, for an SME, the business health result in one line. The request page has
 * the explanation and every check (RiskAssessment, HealthCheckList).
 *
 *   <AssessmentSummary risk={assessment.risk} health={assessment.health} />
 *
 * `risk` and `health` are BorrowerDashboard's trimmed RiskPresenter::forBorrower: state, label,
 * grade and meaning; label, summary, passed and total.
 */
export default function AssessmentSummary({ risk, health }) {
    const ready = risk.state === 'ready' && risk.grade;

    return (
        <div className="space-y-4">
            <RiskGradeCard
                state={ready ? 'ready' : 'pending'}
                grade={risk.grade}
                heading={ready ? `${risk.label}: ${risk.grade}` : undefined}
                meaning={risk.meaning}
                title={TEXT.borrower.notScored}
                sentence={risk.state === 'failed' ? TEXT.borrower.scoreFailed : undefined}
            />
            {health && (
                <p className="text-body text-text-secondary">
                    {health.label}: <span className="font-semibold text-text">{health.summary}</span>
                </p>
            )}
        </div>
    );
}
