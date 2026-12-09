import { motion } from 'motion/react';
import { useEffect, useRef, useState } from 'react';
import { fade } from '../lib/motion';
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

export const STILL_SCORING = 'Still scoring — check back shortly.';

/**
 * What the polite live region says when the score arrives while the page is open.
 */
export function arrivalMessage(risk) {
    if (risk.state === 'ready') return `Risk grade ready: ${risk.grade}`;
    if (risk.state === 'failed') return 'The risk score couldn’t be worked out yet.';

    return '';
}

/**
 * A request's risk, as RiskPresenter shapes it for one audience (PB-26, PB-61): the model's
 * grade with its explanation, and for an SME the business health check, shown as two separate
 * things ("Business risk (model): C" and "Business health (rules): 4 of 6 checks passed"; an SME
 * request still on a LendingClub score from before PB-67 reads "Owner risk (model)"). PB-67:
 * `notices` say why a business risk grade is only indicative (an amount below the training
 * range, a sector not assessed), each as its own "Indicative only" note.
 *
 * The props decide what is shown, not the audience: the server leaves out what a role may not
 * see (an investor gets no probability, no sentences and no values; a borrower gets no
 * direction for housing). Admin-only fields (`probability`, `threshold`, `outOfRange`,
 * `advisory`) only appear when present.
 *
 * `poll` (from useScorePolling) is passed by pages that check back for a pending score: while
 * it is polling, "Scoring…" shows with the loading skeleton; after its timeout, "Still scoring —
 * check back shortly". When the grade arrives it fades in over duration-fast (a fade, so the same
 * with reduced motion)
 * and a polite live region says "Risk grade ready: C".
 *
 *   <RiskAssessment risk={risk} health={health} onRetry={retry} poll={poll} />
 */
export default function RiskAssessment({ risk, health, onRetry, retrying = false, poll }) {
    const ready = risk.state === 'ready';
    const scoring = risk.state === 'pending' && Boolean(poll?.polling);
    const stillScoring = risk.state === 'pending' && Boolean(poll?.timedOut);

    // Only a change seen on this page is announced and faded in, not the state it opened in.
    // The card is keyed by its state, so the new one mounts already knowing it has just arrived.
    const sawPending = useRef(false);
    const arrived = sawPending.current && risk.state !== 'pending';
    if (risk.state === 'pending') sawPending.current = true;

    const [announcement, setAnnouncement] = useState('');
    useEffect(() => {
        if (arrived) setAnnouncement(arrivalMessage(risk));
    }, [arrived, risk.state, risk.grade]);
    useEffect(() => {
        if (stillScoring) setAnnouncement(STILL_SCORING);
    }, [stillScoring]);

    const cardState = ready ? 'ready' : scoring ? 'scoring' : 'pending';
    const heading = ready ? `${risk.label}: ${risk.grade}` : scoring ? `${risk.label}: scoring…` : undefined;
    const sentence = ready ? risk.description : stillScoring ? STILL_SCORING : PENDING[risk.state];

    return (
        <div className="space-y-8">
            <p className="sr-only" role="status" aria-live="polite">
                {announcement}
            </p>
            <motion.div key={cardState} initial={arrived ? { opacity: 0 } : false} animate={{ opacity: 1 }} transition={fade}>
                <RiskGradeCard
                    state={cardState}
                    grade={risk.grade}
                    heading={heading}
                    meaning={risk.meaning}
                    probability={risk.probability}
                    probabilityLabel={risk.probabilityLabel}
                    model={risk.model}
                    title={`${risk.label}: ${risk.state === 'failed' ? 'not scored yet' : 'score pending'}`}
                    sentence={sentence}
                >
                    <div className="space-y-5">
                        {risk.caveat && (
                            <Alert tone="warning" role="note">
                                {risk.caveat}
                            </Alert>
                        )}
                        {/* PB-67: why a business risk grade is only indicative, one notice per reason. */}
                        {(risk.notices ?? []).map((notice) => (
                            <Alert key={notice.code} tone="warning" role="note" title={notice.title}>
                                {notice.text}
                            </Alert>
                        ))}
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
                        {(ready || scoring || risk.state === 'failed') && (
                            <RiskExplanation
                                state={scoring ? 'scoring' : risk.state}
                                factors={risk.factors}
                                considered={risk.considered}
                                shares={risk.shares ?? true}
                                onRetry={onRetry}
                                retrying={retrying}
                            />
                        )}
                        {risk.error && <p className="tabular-nums text-money-sm text-ink-muted">{risk.error}</p>}
                        {ready && risk.outOfRange && risk.outOfRange.length > 0 && (
                            <Alert tone="info" role="note" title="Outside what the model was trained on">
                                <DescriptionList columns={2} items={risk.outOfRange.map((flag) => [`${flag.label}: ${flag.value}`, flag.reason])} />
                            </Alert>
                        )}
                    </div>
                </RiskGradeCard>
            </motion.div>

            {health && <HealthCheckList label={health.label} summary={health.summary} description={health.description} checks={health.checks} />}
        </div>
    );
}
