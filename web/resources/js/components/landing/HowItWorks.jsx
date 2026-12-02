import { motion, useScroll, useTransform } from 'motion/react';
import { useRef } from 'react';
import cx from '../../lib/cx';
import { stepBuild, stepInFocus } from '../../landing/scroll';
import Card from '../Card';
import FundingRing from '../FundingRing';
import Input from '../Input';
import ProgressBar from '../ProgressBar';
import RepaymentScheduleChart from '../RepaymentScheduleChart';
import RiskGrade from '../RiskGrade';
import Select from '../Select';
import StatusBadge from '../StatusBadge';
import { useLanding } from './LandingContext';
import { SectionHeading } from './Reveal';

/** The sample figures in the step tiles (PB-64): fixed, and captioned as an illustration. */
export const HOW_SAMPLE = {
    factors: [84, 46],
    raised: 52800,
    target: 60000,
    months: ['Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'].map((label) => ({ label, capital: 5200, ret: 1400 })),
};

const STEPS = 4;

/**
 * "How it works" (PB-64): four steps scroll past a pinned stack of product tiles. One useScroll
 * follows the step list (0 when it reaches the middle of the screen, 1 when it leaves it); as
 * each step arrives its tile builds into the stack (stepBuild), its progress dot fills, and its
 * title turns from ink-muted to ink (stepInFocus). Only graphics move: the step text is always
 * there in full, at a contrast that passes, whatever the scroll position.
 *
 * Reduced motion: the final static layout. Nothing is pinned, all four tiles sit in the stack,
 * every dot is full and every title is ink.
 */
export default function HowItWorks() {
    const { copy, reduced } = useLanding();
    const how = copy.how;
    const list = useRef(null);
    const { scrollYProgress } = useScroll({ target: list, offset: ['start center', 'end center'] });

    return (
        <section id="how" aria-labelledby="lp-how-title" className="relative py-38 max-md:py-26">
            <div className="mx-auto w-full max-w-310 px-8 max-md:px-5">
                <SectionHeading id="lp-how-title" eyebrow={how.eyebrow} title={how.title} />

                <div className="mt-20 grid grid-cols-[minmax(0,1.05fr)_minmax(0,1fr)] gap-16 max-md:mt-12 max-md:grid-cols-1 max-md:gap-0">
                    <div
                        data-flood
                        data-pinned={reduced ? undefined : true}
                        className={cx('lp-glass self-start p-8 max-md:z-2 max-md:p-3.5', !reduced && 'sticky top-28 max-md:top-18')}
                    >
                        <div role="img" aria-label={how.illustrationLabel} className="lp-how-stage">
                            {[ApplicationTile, GradeTile, EscrowTile, PaymentsTile].map((Tile, index) => (
                                <StepTile key={index} index={index} progress={scrollYProgress}>
                                    <Tile />
                                </StepTile>
                            ))}
                        </div>
                        <div className="lp-how-dots" aria-hidden="true">
                            {how.steps.map((step, index) => (
                                <StepDot key={step.title} index={index} progress={scrollYProgress} />
                            ))}
                        </div>
                    </div>

                    <ol ref={list} className="grid" role="list">
                        {how.steps.map((step, index) => (
                            <Step key={step.title} index={index} step={step} progress={scrollYProgress} />
                        ))}
                    </ol>
                </div>
            </div>
        </section>
    );
}

const TILT = [-3, 2.5, -2, 3];

/** One tile of the stack, built in by the scroll (or simply in place under reduced motion). */
function StepTile({ index, progress, children }) {
    const { reduced } = useLanding();
    const build = useTransform(progress, (p) => stepBuild(p, index, STEPS));
    const opacity = build;
    const y = useTransform(build, (b) => (1 - b) * 80);
    const scale = useTransform(build, (b) => 0.9 + b * 0.1);
    const rotate = useTransform(build, (b) => TILT[index] + (1 - b) * 6);

    return (
        <motion.div className="lp-how-tile" data-flood inert style={reduced ? { rotate: TILT[index] } : { opacity, y, scale, rotate }}>
            {children}
        </motion.div>
    );
}

function StepDot({ index, progress }) {
    const { reduced } = useLanding();
    const scaleX = useTransform(progress, (p) => stepBuild(p, index, STEPS));
    return (
        <span className="lp-how-dot">
            <motion.span style={{ scaleX: reduced ? 1 : scaleX }} />
        </span>
    );
}

function Step({ index, step, progress }) {
    const { reduced } = useLanding();
    const color = useTransform(progress, (p) => (stepInFocus(p, index, STEPS) ? 'var(--ink)' : 'var(--ink-muted)'));

    return (
        <li className="lp-step flex flex-col justify-center py-12">
            <span className="lp-step__number mb-6 tabular-nums" aria-hidden="true">
                {index + 1}
            </span>
            <motion.h3 className="lp-step__title text-landing-feature" style={reduced ? undefined : { color }}>
                <span className="sr-only">Step {index + 1}: </span>
                {step.title}
            </motion.h3>
            <p className="mt-4 max-w-120 text-body-lg text-ink-muted">{step.body}</p>
        </li>
    );
}

function ApplicationTile() {
    const { copy } = useLanding();
    const tile = copy.how.tiles.application;
    const options = tile.financingOptions.map((label) => ({ value: label, label }));

    return (
        <Card title={tile.title} titleAs="p" description={tile.subtitle}>
            <div className="grid gap-3.5">
                <Input id="lp-sample-business" label={tile.businessLabel} defaultValue={tile.business} readOnly />
                <Select id="lp-sample-financing" label={tile.financingLabel} options={options} value={options[0].value} />
                <StatusBadge status="submitted">{tile.status}</StatusBadge>
            </div>
        </Card>
    );
}

function GradeTile() {
    const { copy } = useLanding();
    const tile = copy.how.tiles.grade;

    return (
        <Card title={tile.title} titleAs="p" description={tile.subtitle}>
            <div className="grid gap-4">
                <RiskGrade grade="B" />
                {tile.factors.map((factor, i) => (
                    <div key={factor.label} className="grid gap-1">
                        <p className="flex justify-between text-small text-ink">
                            <span>{factor.label}</span>
                            <span className="text-ink-muted">{factor.valueLabel}</span>
                        </p>
                        <ProgressBar value={HOW_SAMPLE.factors[i]} label={factor.label} tone={i === 0 ? 'success' : 'warning'} />
                    </div>
                ))}
                <StatusBadge status="under-review">{tile.status}</StatusBadge>
            </div>
        </Card>
    );
}

function EscrowTile() {
    const { copy } = useLanding();
    const tile = copy.how.tiles.escrow;

    return (
        <Card title={tile.title} titleAs="p" description={tile.subtitle}>
            <FundingRing value={HOW_SAMPLE.raised} max={HOW_SAMPLE.target} size={132} stroke={12} />
        </Card>
    );
}

function PaymentsTile() {
    const { copy } = useLanding();
    const tile = copy.how.tiles.payments;
    const chart = copy.hero.tiles.chart;

    return (
        <Card title={tile.title} titleAs="p" description={tile.subtitle}>
            <RepaymentScheduleChart data={HOW_SAMPLE.months} height={140} capitalLabel={chart.capitalLabel} returnLabel={chart.returnLabel} />
            <div className="mt-3 flex gap-2">
                <StatusBadge status="paid">{tile.paid}</StatusBadge>
                <StatusBadge status="repaying">{tile.current}</StatusBadge>
            </div>
        </Card>
    );
}
