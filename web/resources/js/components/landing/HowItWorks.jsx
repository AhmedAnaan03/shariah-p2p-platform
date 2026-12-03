import { AnimatePresence, motion, useMotionValue, useMotionValueEvent, useTransform } from 'motion/react';
import { useEffect, useRef, useState } from 'react';
import { duration, ease, fade, spring } from '../../lib/motion';
import useMediaQuery from '../../lib/useMediaQuery';
import { fitZoom, linkFill, sequenceIndex } from '../../landing/scroll';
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

/** The stack's natural size in px (.lp-how-stage); it is zoomed to fit. */
export const STAGE = { width: 500, height: 640 };

/** Scroll per step, as a share of the viewport height. */
export const STEP_VH = 32;

const PHONE = '(max-width: 760px)';

/** Each tile's resting turn in the stack, so the deck looks hand-placed. */
export const TILT = [-3, 2.5, -2, 3];

/** How far above the stack a tile waits before landing (and goes back to when lifted off). */
export const LIFT = 60;

/**
 * Where step `index`'s tile sits when step `active` is open (PB-64): every step reached so far
 * has landed on the stack, each slightly offset and turned (CSS gives the offset, TILT the turn),
 * the newest on top; a step still to come waits just above, invisible. So moving forward the next
 * tile drops onto the pile, and going back the top one lifts off again.
 */
export function stackPose(index, active) {
    if (index <= active) return { opacity: 1, y: 0, scale: 1, rotate: TILT[index] };
    return { opacity: 0, y: -LIFT, scale: 1.04, rotate: TILT[index] + 4 };
}

/**
 * "How it works" (PB-64): the section pins (its header, the step list and the card together,
 * centred in the space under the floating header) while scrolling advances it through four
 * steps. Each step change is animated with the lib/motion.js springs:
 *
 *  - the card's counter rolls to the next number (the old digit slides up and out, the new one
 *    up and in; spring.snappy);
 *  - a thin line between the step numbers fills as the visitor moves on (scroll-linked);
 *  - the next step's tile lands on top of the card's stack, slightly offset, building a deck
 *    (stackPose; spring.smooth), and settles with a small spring scale (spring.snappy); going
 *    back lifts the top tile off.
 *
 * The card is zoomed so the pinned block fits the viewport (fitZoom), checked at 1440 × 900,
 * 1280 × 720 and 390 px. Only graphics move: every step's text is always available (a complete
 * list for screen readers), and no figure changes.
 *
 * Reduced motion: the final static layout. Nothing is pinned, every step is open, and the card
 * shows the finished stack of all four tiles.
 */
export default function HowItWorks() {
    const { copy, reduced } = useLanding();
    const how = copy.how;
    const phone = useMediaQuery(PHONE);
    const pin = usePinnedSequence({ enabled: !reduced, steps: STEPS, stepVh: STEP_VH, centred: true });
    const [active, setActive] = useState(0);
    const zoom = useStageZoom(pin, phone, reduced);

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
                                <ol role="list" className="lp-how-steps grid gap-1.5" data-static>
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
                                            <Step key={step.title} index={index} step={step} open={index === active} progress={pin.progress} />
                                        ))}
                                    </ol>
                                </>
                            )}
                        </div>

                        <div
                            data-flood
                            data-stack
                            className="lp-glass col-start-2 row-span-2 row-start-1 self-center p-6 max-md:order-2 max-md:col-start-1 max-md:row-auto max-md:p-3.5"
                        >
                            {!reduced && <Counter active={active} words={how.counter} />}
                            <div role="img" aria-label={how.illustrationLabel} className="lp-how-stage" style={{ zoom }}>
                                {[ApplicationTile, GradeTile, EscrowTile, PaymentsTile].map((Tile, index) => (
                                    <StepTile key={index} index={index} active={active}>
                                        <Tile />
                                    </StepTile>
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
 * The stage's zoom: with motion, as large as fits the pinned block in the viewport (with room
 * above and below, since it is centred); under reduced motion a fixed size for the four tiles.
 * On wide screens only the card has to fit (it spans both rows); on phones the whole column.
 */
function useStageZoom(pin, phone, reduced) {
    const fixedZoom = phone ? 0.56 : 0.75;
    const [zoom, setZoom] = useState(1);
    const last = useRef(zoom);

    useEffect(() => {
        if (reduced) return;
        const block = pin.blockRef.current;
        const card = block?.querySelector('[data-stack]');
        const stage = block?.querySelector('.lp-how-stage');
        if (!block || !card || !stage || !pin.viewportHeight) return;
        const stageHeight = STAGE.height * last.current;
        const fixed = (phone ? block.offsetHeight : card.offsetHeight) - stageHeight;
        // Measured against the space under the header (the sticky offset itself moves while the
        // block is too tall), with room above and below, so it settles in one or two passes. The
        // deck must also fit the card's width.
        const style = getComputedStyle(card);
        const width = card.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
        const next = Math.min(
            fitZoom({ viewportHeight: pin.viewportHeight, top: pin.headerTop, fixed, base: STAGE.height, margin: 48, max: 1 }),
            width / STAGE.width,
        );
        if (Math.abs(next - last.current) > 0.005) {
            last.current = next;
            setZoom(next);
        }
    });

    return reduced ? fixedZoom : zoom;
}

/** "Step 2 of 4", the number rolling to the next value (old up and out, new up and in). */
function Counter({ active, words }) {
    const [before, after] = words.split('{n}');

    return (
        <p className="lp-how-counter mb-3 text-small-strong text-ink-muted tabular-nums" aria-hidden="true">
            {before}
            <span className="lp-how-counter__digit">
                <AnimatePresence initial={false} mode="popLayout">
                    <motion.span
                        key={active}
                        className="inline-block"
                        initial={{ y: '100%', opacity: 0 }}
                        animate={{ y: 0, opacity: 1 }}
                        exit={{ y: '-100%', opacity: 0, transition: { duration: duration.fast, ease: ease.in } }}
                        transition={spring.snappy}
                    >
                        {active + 1}
                    </motion.span>
                </AnimatePresence>
            </span>
            {after.replace('{total}', String(STEPS))}
        </p>
    );
}

/**
 * One step's tile in the card's stack (stackPose): landed when its step has been reached, waiting
 * above otherwise. Under reduced motion every tile is simply in place, the finished deck.
 */
function StepTile({ index, active, children }) {
    const { reduced } = useLanding();
    const landed = reduced || index <= active;

    return (
        <motion.div
            className="lp-how-tile"
            data-landed={landed || undefined}
            inert
            initial={false}
            animate={reduced ? stackPose(index, index) : stackPose(index, active)}
            transition={reduced ? { duration: 0 } : { opacity: fade, y: spring.smooth, rotate: spring.smooth, scale: spring.snappy }}
        >
            {children}
        </motion.div>
    );
}

/**
 * One step on screen: its number and title, and its text when it is the open step, with the line
 * to the next step filling as the visitor moves on. Under reduced motion every step is open, the
 * lines are full, and this is the list screen readers use; with motion the screen list is hidden
 * from them (it follows the scroll) and a complete list is read instead.
 */
function Step({ index, step, open, progress }) {
    const { reduced } = useLanding();
    const Title = reduced ? 'h3' : 'p';
    const last = index === STEPS - 1;

    return (
        <li className="lp-step relative flex gap-3.5 py-1.5" data-open={open || undefined}>
            {!last && <Link index={index} progress={progress} />}
            <span className="lp-step__number relative shrink-0 tabular-nums" aria-hidden="true">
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
                    className={
                        open
                            ? 'lp-step__body mt-1.5 max-w-120 text-body text-ink-muted'
                            : 'lp-step__body mt-1.5 hidden max-w-120 text-body text-ink-muted max-md:block'
                    }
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

/** The thin line from one step's number to the next, filling with the scroll (full when static). */
function Link({ index, progress }) {
    const { reduced } = useLanding();
    const still = useMotionValue(1);
    const fill = useTransform(progress ?? still, (p) => (progress ? linkFill(p, index, STEPS) : 1));

    return (
        <span className="lp-step__link" aria-hidden="true">
            <motion.span style={{ scaleY: reduced || !progress ? 1 : fill }} />
        </span>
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
