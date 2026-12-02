import { AnimatePresence, motion, useMotionValue, useScroll, useSpring, useTransform } from 'motion/react';
import { useRef, useState } from 'react';
import { fade, spring } from '../../lib/motion';
import useMediaQuery from '../../lib/useMediaQuery';
import { fanPose } from '../../landing/scroll';
import Button from '../Button';
import Icon from '../Icon';
import FlowDiagram from './FlowDiagram';
import { useLanding } from './LandingContext';
import { SectionHeading } from './Reveal';

const CONTRACTS = ['conventional', 'murabahah', 'mudarabah'];

/** Where each card sits across the deck: the detail panel grows from under it. */
const ORIGIN = { conventional: '16%', murabahah: '50%', mudarabah: '84%' };

const PHONE = '(max-width: 760px)';

/**
 * The contract deck (PB-64): three text-only cards (title, one line, a short summary; no icons
 * or pills). On wide screens they fan in from behind the middle card as the deck scrolls into
 * view (useScroll); on phones they sit in a row you swipe. A card is a button with aria-expanded
 * that opens its detail panel below: the flow diagram, the explanation and the points that
 * matter. In the Shariah view the conventional loan is shown muted, and its panel offers to
 * switch to the Conventional view instead of explaining interest.
 *
 * Reduced motion: the cards rest in place (no fan, no pointer tilt) and the panel fades in.
 */
export default function ContractDeck({ onModeChange }) {
    const { copy, mode, reduced } = useLanding();
    const contracts = copy.contracts;
    const [open, setOpen] = useState(mode === 'shariah' ? 'murabahah' : 'conventional');
    const deck = useRef(null);
    const phone = useMediaQuery(PHONE);
    const { scrollYProgress } = useScroll({ target: deck, offset: ['start end', 'start 0.35'] });
    const still = reduced || phone;

    return (
        <section id="contracts" aria-labelledby="lp-contracts-title" className="relative py-38 max-md:py-26">
            <div className="mx-auto w-full max-w-310 px-8 max-md:px-5">
                <SectionHeading id="lp-contracts-title" eyebrow={contracts.eyebrow} title={contracts.title} lead={contracts.lead} />

                <div ref={deck} className="lp-deck mt-20 grid grid-cols-3 gap-7 max-md:-mx-5 max-md:mt-12 max-md:gap-4 max-md:px-5 max-md:pt-2 max-md:pb-6">
                    {CONTRACTS.map((contract, index) => (
                        <DeckCard
                            key={contract}
                            index={index}
                            words={contracts[contract]}
                            muted={contract === 'conventional' && mode === 'shariah'}
                            expanded={open === contract}
                            progress={scrollYProgress}
                            still={still}
                            onToggle={() => setOpen(open === contract ? null : contract)}
                        />
                    ))}
                </div>

                <div id="lp-detail" aria-live="polite">
                    <AnimatePresence mode="wait" initial={false}>
                        {open && (
                            <motion.div
                                key={open}
                                data-flood
                                className="lp-tile lp-detail mt-8 grid gap-10"
                                style={{ transformOrigin: `${ORIGIN[open]} 0` }}
                                initial={reduced ? { opacity: 0 } : { opacity: 0, y: -32, scale: 0.92 }}
                                animate={reduced ? { opacity: 1, transition: fade } : { opacity: 1, y: 0, scale: 1, transition: spring.smooth }}
                                exit={{ opacity: 0, transition: fade }}
                            >
                                <Detail
                                    contract={open}
                                    words={contracts[open]}
                                    close={contracts.close}
                                    onClose={() => setOpen(null)}
                                    onModeChange={onModeChange}
                                />
                            </motion.div>
                        )}
                    </AnimatePresence>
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
                <span className="block text-landing-feature">{words.title}</span>
                <span className="lp-card__line block">{words.line}</span>
                <span className="lp-card__summary block">{words.summary}</span>
            </motion.button>
        </motion.div>
    );
}

function Detail({ contract, words, close, onClose, onModeChange }) {
    const { mode } = useLanding();
    const switchView = contract === 'conventional' ? words.switchView : null;

    return (
        <>
            {words.diagram && <FlowDiagram contract={contract} copy={words.diagram} />}
            <div className="max-w-205">
                <h3 className="text-landing-feature">{words.title}</h3>
                <p className="mt-4 text-landing-lead text-ink-muted">{words.body}</p>
                {words.points && (
                    <ul role="list" className="mt-7 grid gap-3.5">
                        {words.points.map((point) => (
                            <li key={point} className="flex items-start gap-3 text-body-lg">
                                <span className="lp-detail__point-icon mt-1 flex">
                                    <Icon name={contract === 'murabahah' && point.includes('fixed') ? 'lock' : 'check'} size={18} />
                                </span>
                                <span>{point}</span>
                            </li>
                        ))}
                    </ul>
                )}
                <div className={switchView ? 'mt-7 flex flex-wrap gap-3' : 'mt-7 flex justify-end'}>
                    {switchView && mode === 'shariah' && <Button onClick={() => onModeChange?.('conventional', null)}>{switchView}</Button>}
                    <Button variant="ghost" iconLeft="x" onClick={onClose}>
                        {close}
                    </Button>
                </div>
            </div>
        </>
    );
}
