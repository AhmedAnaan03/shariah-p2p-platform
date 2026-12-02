import { motion, useMotionValue, useMotionValueEvent, useScroll, useSpring, useTransform } from 'motion/react';
import { useRef, useState } from 'react';
import { spring } from '../../lib/motion';
import useMediaQuery from '../../lib/useMediaQuery';
import { fanPose, openContract } from '../../landing/scroll';
import Button from '../Button';
import Icon from '../Icon';
import FlowDiagram from './FlowDiagram';
import { useLanding } from './LandingContext';
import { SectionHeading } from './Reveal';
import usePinnedSequence from './usePinnedSequence';

export const CONTRACTS = ['conventional', 'murabahah', 'mudarabah'];

/** Scroll per contract while the deck is pinned, as a share of the viewport height. */
export const CONTRACT_VH = 45;

const PHONE = '(max-width: 760px)';

/**
 * The contract deck (PB-64): three text-only cards (title, one line, a short summary; no icons
 * or pills) and, under them, the open contract's detail: the flow diagram, the explanation and
 * the points that matter. One contract is always open, the first by default; there is no Close.
 *
 * On wide screens the deck pins (cards and detail together) and scrolling advances it
 * Conventional → Murabahah → Mudarabah (openContract). Clicking a card hands control to the
 * visitor for the rest of the visit: the auto-cycling stops, the pin is released without the
 * page jumping (usePinnedSequence's hold), and the cards switch the detail from then on. The cards
 * also fan in from behind the middle one as the deck arrives.
 *
 * Reduced motion and phones: no pin, no auto-cycle and no fan, just the cards and the open
 * detail, switched by clicking. In the Shariah view the conventional loan is shown muted, and its
 * detail offers to switch to the Conventional view instead of explaining interest.
 */
export default function ContractDeck({ onModeChange }) {
    const { copy, mode, reduced } = useLanding();
    const contracts = copy.contracts;
    const phone = useMediaQuery(PHONE);
    const [manual, setManual] = useState(false);
    const [chosen, setChosen] = useState(CONTRACTS[0]);
    const [cycled, setCycled] = useState(CONTRACTS[0]);
    const pin = usePinnedSequence({ enabled: !reduced && !phone && !manual, steps: CONTRACTS.length, stepVh: CONTRACT_VH });
    const deck = useRef(null);
    const { scrollYProgress } = useScroll({ target: deck, offset: ['start end', 'start 0.35'] });
    const still = reduced || phone;

    useMotionValueEvent(pin.progress, 'change', (p) => setCycled(openContract({ manual: false, progress: p, contracts: CONTRACTS })));
    const open = manual ? chosen : pin.pinned ? cycled : chosen;

    function choose(contract) {
        if (pin.pinned) pin.hold();
        setManual(true);
        setChosen(contract);
    }

    return (
        <section id="contracts" aria-labelledby="lp-contracts-title" className="lp-section relative">
            <div className="mx-auto w-full max-w-310 px-8 max-md:px-5">
                <SectionHeading id="lp-contracts-title" eyebrow={contracts.eyebrow} title={contracts.title} lead={contracts.lead} />
            </div>

            <div ref={pin.trackRef} style={pin.trackStyle} className="mt-16 max-md:mt-10">
                <div
                    ref={pin.blockRef}
                    style={pin.blockStyle}
                    data-pinned={pin.pinned || undefined}
                    data-cycling={(pin.pinned && !manual) || undefined}
                    className="mx-auto w-full max-w-310 px-8 max-md:px-5"
                >
                    <div ref={deck} className="lp-deck grid grid-cols-3 gap-6 max-md:-mx-5 max-md:gap-4 max-md:px-5 max-md:pt-2 max-md:pb-6">
                        {CONTRACTS.map((contract, index) => (
                            <DeckCard
                                key={contract}
                                index={index}
                                words={contracts[contract]}
                                muted={contract === 'conventional' && mode === 'shariah'}
                                expanded={open === contract}
                                progress={scrollYProgress}
                                still={still}
                                onToggle={() => choose(contract)}
                            />
                        ))}
                    </div>

                    <div id="lp-detail" className="lp-details mt-6 grid">
                        {CONTRACTS.map((contract) => (
                            <div
                                key={contract}
                                className="lp-detail-slot"
                                data-open={open === contract || undefined}
                                inert={open !== contract || undefined}
                                data-contract={contract}
                            >
                                <div
                                    data-flood
                                    className="lp-tile lp-detail grid grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)] items-center gap-10 max-lg:grid-cols-1 max-lg:gap-6"
                                >
                                    <Detail contract={contract} words={contracts[contract]} active={open === contract} onModeChange={onModeChange} />
                                </div>
                            </div>
                        ))}
                    </div>
                </div>
            </div>
        </section>
    );
}

function DeckCard({ index, words, muted, expanded, progress, still, onToggle }) {
    const fan = useTransform(progress, (p) => fanPose(p, index));
    const x = useTransform(fan, (pose) => pose.x);
    const y = useTransform(fan, (pose) => pose.y);
    const rotate = useTransform(fan, (pose) => pose.rotate);

    // A light tilt toward the mouse pointer (never touch), springing back when it leaves.
    const tiltX = useMotionValue(0);
    const tiltY = useMotionValue(0);
    const rotateX = useSpring(tiltX, spring.smooth);
    const rotateY = useSpring(tiltY, spring.smooth);

    function tilt(event) {
        if (still || event.pointerType !== 'mouse') return;
        const box = event.currentTarget.getBoundingClientRect();
        tiltY.set(((event.clientX - box.left) / box.width - 0.5) * 10);
        tiltX.set(-((event.clientY - box.top) / box.height - 0.5) * 8);
    }

    function untilt() {
        tiltX.set(0);
        tiltY.set(0);
    }

    return (
        <motion.div className="flex" style={still ? undefined : { x, y, rotate, zIndex: index === 1 ? 3 : 2 - (index === 2 ? 1 : 0) }}>
            <motion.button
                type="button"
                className="lp-card"
                data-flood
                data-off={muted || undefined}
                aria-expanded={expanded}
                aria-controls="lp-detail"
                onClick={onToggle}
                onPointerMove={tilt}
                onPointerLeave={untilt}
                style={still ? undefined : { rotateX, rotateY, transformPerspective: 900 }}
                whileHover={still ? undefined : { y: -2 }}
                transition={spring.smooth}
            >
                <span className="block text-title-lg">{words.title}</span>
                <span className="lp-card__line block">{words.line}</span>
                <span className="lp-card__summary block">{words.summary}</span>
            </motion.button>
        </motion.div>
    );
}

function Detail({ contract, words, active, onModeChange }) {
    const { mode } = useLanding();
    const switchView = contract === 'conventional' && mode === 'shariah' ? words.switchView : null;

    return (
        <>
            {words.diagram && <FlowDiagram contract={contract} copy={words.diagram} active={active} />}
            <div className={words.diagram ? undefined : 'col-span-full max-w-205'}>
                <h3 className="text-title">{words.title}</h3>
                <p className="mt-3 text-body text-ink-muted">{words.body}</p>
                {words.points && (
                    <ul role="list" className="mt-5 grid gap-2.5">
                        {words.points.map((point) => (
                            <li key={point} className="flex items-start gap-3 text-body">
                                <span className="lp-detail__point-icon mt-0.5 flex">
                                    <Icon name={contract === 'murabahah' && point.includes('fixed') ? 'lock' : 'check'} size={18} />
                                </span>
                                <span>{point}</span>
                            </li>
                        ))}
                    </ul>
                )}
                {switchView && (
                    <div className="mt-6">
                        <Button onClick={() => onModeChange?.('conventional', null)}>{switchView}</Button>
                    </div>
                )}
            </div>
        </>
    );
}
