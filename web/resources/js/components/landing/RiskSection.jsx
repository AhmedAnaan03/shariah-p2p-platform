import { motion } from 'motion/react';
import { spring } from '../../lib/motion';
import Icon from '../Icon';
import RiskExplanation from '../RiskExplanation';
import { useLanding } from './LandingContext';
import Reveal, { SectionHeading } from './Reveal';

/** "8.7%": a default rate as the meter labels it. */
export const formatRate = (rate) => `${Number(rate).toFixed(1)}%`;

/**
 * Each grade's bar as a share of the tallest (PB-64): proportional to the measured holdout
 * default rate, so E (the highest rate) is full height. Returns [] without data.
 */
export function meterBars(gradeBands) {
    const grades = gradeBands?.grades ?? [];
    const top = Math.max(0, ...grades.map((band) => band.rate));
    return top > 0 ? grades.map((band) => ({ ...band, height: (band.rate / top) * 100 })) : [];
}

/**
 * The sample's factors as RiskExplanation takes them (PB-64): the model's real features with
 * their real wording (risk-service/ml/phrases.py), two lowering the risk and two raising it.
 * A bar's length is the feature's measured share of the model's importance (shap-global.csv);
 * no percentage is shown, since this is a sample application.
 */
export function sampleFactors(factors, weights) {
    return factors.map((factor) => {
        const size = weights?.[factor.feature] ?? 0.1;
        return { label: factor.label, phrase: factor.phrase, direction: factor.direction, effect: factor.direction === 'lowers' ? -size : size };
    });
}

/**
 * "Transparent risk" (PB-64): a sample campaign graded C, the default rate the model's grades
 * measured on historical test data (LendingClub holdout, PB-22, read from the committed report),
 * why the sample got its grade, and the promise that grades describe risk but never outcomes.
 * The bars grow once when they come into view (spring.fill); under reduced motion they are drawn
 * at full height straight away. Every rate is printed in full from the first render.
 */
export default function RiskSection() {
    const { copy, reduced, gradeBands, factorWeights } = useLanding();
    const risk = copy.risk;
    const bars = meterBars(gradeBands);
    const rates = bars.map((bar) => `${bar.grade} ${formatRate(bar.rate)}`).join(', ');

    return (
        <section id="risk" aria-labelledby="lp-risk-title" className="lp-section relative">
            <div className="mx-auto w-full max-w-310 px-8 max-md:px-5">
                <SectionHeading id="lp-risk-title" eyebrow={risk.eyebrow} title={risk.title} lead={risk.lead} />

                <div className="mt-16 grid grid-cols-2 items-stretch gap-8 max-md:mt-10 max-md:grid-cols-1">
                    <Reveal data-flood className="lp-tile flex flex-col p-12 max-md:p-7">
                        <p className="text-body-lg text-ink-muted">{risk.sample}</p>
                        <p className="mt-1 mb-10 text-title-lg">{risk.sampleGrade}</p>
                        {bars.length > 0 && (
                            <figure className="mt-auto">
                                <div role="img" aria-label={risk.meterLabel.replace('{rates}', rates)} className="lp-meter__bars" data-meter>
                                    {bars.map((bar, i) => (
                                        <div
                                            key={bar.grade}
                                            className="lp-meter__bar"
                                            data-on={bar.grade === 'C' || undefined}
                                            style={{
                                                '--grade': `var(--risk-${bar.grade.toLowerCase()})`,
                                                '--grade-soft': `var(--risk-${bar.grade.toLowerCase()}-soft)`,
                                            }}
                                        >
                                            <div className="lp-meter__track">
                                                <div className="lp-meter__inner">
                                                    <motion.div
                                                        className="lp-meter__fill"
                                                        style={{ height: `${bar.height}%` }}
                                                        initial={reduced ? false : { scaleY: 0.04 }}
                                                        whileInView={{ scaleY: 1 }}
                                                        viewport={{ once: true, amount: 0.5 }}
                                                        transition={{ ...spring.fill, delay: i * 0.07 }}
                                                    />
                                                    <span className="lp-meter__rate tabular-nums" style={{ bottom: `calc(${bar.height}% + 6px)` }}>
                                                        {formatRate(bar.rate)}
                                                    </span>
                                                </div>
                                            </div>
                                            <span className="lp-meter__letter">{bar.grade}</span>
                                        </div>
                                    ))}
                                </div>
                                <figcaption className="lp-caption mt-5">
                                    {risk.meterCaption.replace('{loans}', gradeBands.loans.toLocaleString('en-US'))}
                                </figcaption>
                            </figure>
                        )}
                    </Reveal>

                    <Reveal data-flood delay={0.06} className="lp-tile p-10 max-md:p-7">
                        <h3 className="mb-6 text-title-lg">{risk.explainTitle}</h3>
                        <RiskExplanation factors={sampleFactors(risk.factors, factorWeights)} shares={false} />
                    </Reveal>
                </div>

                <Reveal data-flood className="lp-tile mt-8 flex items-center gap-5 px-10 py-8 text-title max-md:p-6">
                    <span className="flex shrink-0 text-accent-strong" aria-hidden="true">
                        <Icon name="info" size={28} />
                    </span>
                    <p>{risk.promise}</p>
                </Reveal>
            </div>
        </section>
    );
}
