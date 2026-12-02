import { motion } from 'motion/react';
import { spring } from '../../lib/motion';
import Icon from '../Icon';
import RiskExplanation from '../RiskExplanation';
import { useLanding } from './LandingContext';
import Reveal, { SectionHeading } from './Reveal';

/** The sample meter (PB-64): how tall each grade's bar is drawn. An illustration, not data. */
export const METER = [
    { grade: 'A', height: 30 },
    { grade: 'B', height: 46 },
    { grade: 'C', height: 62 },
    { grade: 'D', height: 80 },
    { grade: 'E', height: 96 },
];

/** The sample's factors as RiskExplanation takes them: a direction and a relative size, no shares. */
const EFFECTS = [-32, -22, 28, 18];

/**
 * "Transparent risk" (PB-64): a sample campaign's grade on an A–E meter, why it got that grade
 * (the app's own RiskExplanation, without percentages, since this is a sample), and the promise
 * that grades describe risk but never outcomes. The meter's bars grow once when they come into
 * view (spring.fill); under reduced motion they are drawn at full height straight away.
 */
export default function RiskSection() {
    const { copy, reduced } = useLanding();
    const risk = copy.risk;
    const factors = risk.factors.map((factor, i) => ({ ...factor, effect: EFFECTS[i] }));

    return (
        <section id="risk" aria-labelledby="lp-risk-title" className="relative py-38 max-md:py-26">
            <div className="mx-auto w-full max-w-310 px-8 max-md:px-5">
                <SectionHeading id="lp-risk-title" eyebrow={risk.eyebrow} title={risk.title} lead={risk.lead} />

                <div className="mt-20 grid grid-cols-2 items-stretch gap-8 max-md:mt-12 max-md:grid-cols-1">
                    <Reveal data-flood className="lp-tile flex flex-col p-12 max-md:p-7">
                        <p className="text-body-lg text-ink-muted">{risk.sample}</p>
                        <p className="mt-1 mb-10 text-title-lg">{risk.sampleGrade}</p>
                        <div role="img" aria-label={risk.meterLabel} className="lp-meter__bars mt-auto">
                            {METER.map((bar, i) => (
                                <div
                                    key={bar.grade}
                                    className="lp-meter__bar"
                                    data-on={bar.grade === 'C' || undefined}
                                    style={{
                                        '--grade': `var(--risk-${bar.grade.toLowerCase()})`,
                                        '--grade-soft': `var(--risk-${bar.grade.toLowerCase()}-soft)`,
                                    }}
                                >
                                    {bar.grade === 'C' && <span className="lp-meter__tag">{risk.thisCampaign}</span>}
                                    <motion.div
                                        className="lp-meter__fill"
                                        style={{ height: `${bar.height}%` }}
                                        initial={reduced ? false : { scaleY: 0.04 }}
                                        whileInView={{ scaleY: 1 }}
                                        viewport={{ once: true, amount: 0.5 }}
                                        transition={{ ...spring.fill, delay: i * 0.07 }}
                                    />
                                    <span className="lp-meter__letter">{bar.grade}</span>
                                </div>
                            ))}
                        </div>
                        <p className="mt-5 flex justify-between text-small text-ink-muted" aria-hidden="true">
                            <span>{risk.lower}</span>
                            <span>{risk.higher}</span>
                        </p>
                    </Reveal>

                    <Reveal data-flood delay={0.06} className="lp-tile p-10 max-md:p-7">
                        <h3 className="mb-6 text-title-lg">{risk.explainTitle}</h3>
                        <RiskExplanation factors={factors} summary={risk.summary} shares={false} />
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
