import { motion, useMotionValueEvent, useTransform } from 'motion/react';
import { useEffect, useRef, useState } from 'react';
import { fade } from '../../lib/motion';
import useMediaQuery from '../../lib/useMediaQuery';
import { fitZoom, sequenceIndex, stepBuild } from '../../landing/scroll';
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
import usePinnedSequence from './usePinnedSequence';

/** The example figures in the step tiles (PB-64): fixed, the same on every render. */
export const HOW_SAMPLE = {
    factors: [84, 46],
    raised: 52800,
    target: 60000,
    months: ['Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'].map((label) => ({ label, capital: 5200, ret: 1400 })),
};

const STEPS = 4;

/** The tile stack's natural height in px (.lp-how-stage); it is zoomed to fit. */
export const STAGE_HEIGHT = 640;

/** Scroll per step, as a share of the viewport height. */
export const STEP_VH = 32;

const PHONE = '(max-width: 760px)';

/**
 * "How it works" (PB-64): the section pins (its header, the step list and the tile stack
 * together, just under the floating header) while scrolling advances it through four steps.
 * As each step arrives its tile builds into the stack (stepBuild), its dot fills, and the step's
 * text opens in the list. The stack is zoomed so the whole pinned block fits the viewport
 * (fitZoom), checked at 1440 × 900, 1280 × 720 and 390 px. Each step takes STEP_VH of the
 * viewport's height to scroll.
 *
 * Only graphics move with the scroll: every step's text is always in the page (a step that isn't
 * open is visually hidden, not removed), and no figure changes.
 *
 * Reduced motion: the final static layout. Nothing is pinned, all four tiles sit in the stack,
 * every dot is full and every step is open.
 */
export default function HowItWorks() {
    const { copy, reduced } = useLanding();
    const how = copy.how;
    const phone = useMediaQuery(PHONE);
    const pin = usePinnedSequence({ enabled: !reduced, steps: STEPS, stepVh: STEP_VH });
    const [active, setActive] = useState(0);
    const zoom = useStackZoom(pin, phone, reduced);

    useMotionValueEvent(pin.progress, 'change', (p) => setActive(sequenceIndex(p, STEPS)));

    return (
        <section id="how" aria-labelledby="lp-how-title" className="lp-section relative">
            <div ref={pin.trackRef} style={pin.trackStyle}>
                <div ref={pin.blockRef} style={pin.blockStyle} data-pinned={pin.pinned || undefined} className="mx-auto w-full max-w-310 px-8 max-md:px-5">
                    <div className="grid grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)] grid-rows-[auto_1fr] gap-x-14 max-md:grid-cols-1 max-md:grid-rows-none max-md:gap-y-4">
                        <div className="col-start-1 row-start-1 max-md:order-1 max-md:row-auto">
                            <SectionHeading id="lp-how-title" eyebrow={how.eyebrow} title={how.title} />
                        </div>

                        <div className="col-start-1 row-start-2 mt-6 max-md:order-3 max-md:row-auto max-md:mt-0">
                            {reduced ? (
                                <ol role="list" className="grid gap-2">
                                    {how.steps.map((step, index) => (
                                        <Step key={step.title} index={index} step={step} open />
                                    ))}
                                </ol>
                            ) : (
                                <>
                                    {/* The list screen readers get: every step, always, whatever the scroll. */}
                                    <ol className="sr-only">
                                        {how.steps.map((step, index) => (
                                            <li key={step.title}>
                                                {/* Each piece hidden on its own, so none is laid out as a tall 1 px column. */}
                                                <h3 className="sr-only">
                                                    Step {index + 1}: {step.title}
                                                </h3>
                                                <p className="sr-only">{step.body}</p>
                                            </li>
                                        ))}
                                    </ol>
                                    {/* The list on screen, following the scroll. On phones the steps share one
                                        cell (as tall as the longest), so the pinned column never changes height. */}
                                    <ol role="list" aria-hidden="true" className="lp-how-steps grid gap-1.5">
                                        {how.steps.map((step, index) => (
                                            <Step key={step.title} index={index} step={step} open={index === active} />
                                        ))}
                                    </ol>
                                </>
                            )}
                        </div>

                        <div
                            data-flood
                            data-stack
                            className="lp-glass col-start-2 row-span-2 row-start-1 self-start p-6 max-md:order-2 max-md:col-start-1 max-md:row-auto max-md:p-3.5"
                        >
                            <div role="img" aria-label={how.illustrationLabel} className="lp-how-stage" style={{ zoom }}>
                                {[ApplicationTile, GradeTile, EscrowTile, PaymentsTile].map((Tile, index) => (
                                    <StepTile key={index} index={index} progress={pin.progress}>
                                        <Tile />
                                    </StepTile>
                                ))}
                            </div>
                            <div className="lp-how-dots" aria-hidden="true">
                                {how.steps.map((step, index) => (
                                    <StepDot key={step.title} index={index} progress={pin.progress} />
                                ))}
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    );
}

/**
 * The stack's zoom: with motion, as large as fits the pinned block in the viewport; under reduced
 * motion (nothing pinned) a fixed size. On wide screens only the stack's own card has to fit (it
 * spans both rows); on phones the whole column does.
 */
function useStackZoom(pin, phone, reduced) {
    const [zoom, setZoom] = useState(phone ? 0.56 : 0.75);
    const last = useRef(zoom);

    useEffect(() => {
        if (reduced) {
            setZoom(phone ? 0.56 : 0.75);
            return;
        }
        const block = pin.blockRef.current;
        const card = block?.querySelector('[data-stack]');
        const stage = block?.querySelector('.lp-how-stage');
        if (!block || !card || !stage || !pin.viewportHeight) return;
        const stageHeight = STAGE_HEIGHT * last.current;
        const fixed = (phone ? block.offsetHeight : card.offsetHeight) - stageHeight;
        // Measured against the space under the header, not the sticky offset (which is itself
        // pushed up while the block is too tall), so it settles in one or two passes.
        const next = fitZoom({ viewportHeight: pin.viewportHeight, top: pin.headerTop, fixed, base: STAGE_HEIGHT });
        if (Math.abs(next - last.current) > 0.005) {
            last.current = next;
            setZoom(next);
        }
    });

    return zoom;
}

const TILT = [-3, 2.5, -2, 3];

/** One tile of the stack, built in by the scroll (or simply in place under reduced motion). */
function StepTile({ index, progress, children }) {
    const { reduced } = useLanding();
    const build = useTransform(progress, (p) => stepBuild(p, index, STEPS));
    const y = useTransform(build, (b) => (1 - b) * 80);
    const scale = useTransform(build, (b) => 0.9 + b * 0.1);
    const rotate = useTransform(build, (b) => TILT[index] + (1 - b) * 6);

    return (
        <motion.div className="lp-how-tile" data-flood inert style={reduced ? { rotate: TILT[index] } : { opacity: build, y, scale, rotate }}>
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

/**
 * One step on screen: its number and title, and its text when it is the open step. Under reduced
 * motion every step is open and this is the list screen readers use; with motion the screen list
 * is hidden from them (it follows the scroll) and a complete list is read instead.
 */
function Step({ index, step, open }) {
    const { reduced } = useLanding();
    const Title = reduced ? 'h3' : 'p';

    return (
        <li className="lp-step flex gap-3.5 py-1.5" data-open={open || undefined}>
            <span className="lp-step__number shrink-0 tabular-nums" aria-hidden="true">
                {index + 1}
            </span>
            <div className="min-w-0 pt-1">
                <Title className="lp-step__title text-title">
                    {reduced && <span className="sr-only">Step {index + 1}: </span>}
                    {step.title}
                </Title>
                {/* Always rendered: a closed step's text is hidden on wide screens, and on phones the
                    closed steps are invisible but keep their size, so the shared cell never changes. */}
                <motion.p
                    className={open ? 'mt-1.5 max-w-120 text-body text-ink-muted' : 'mt-1.5 hidden max-w-120 text-body text-ink-muted max-md:block'}
                    initial={false}
                    animate={{ opacity: open ? 1 : 0 }}
                    transition={reduced ? { duration: 0 } : fade}
                >
                    {step.body}
                </motion.p>
            </div>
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
