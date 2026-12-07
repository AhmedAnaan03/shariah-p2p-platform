import { AnimatePresence, motion } from 'motion/react';
import { useRef } from 'react';
import { duration, ease, spring } from '../../lib/motion';
import { useDocumentTheme } from '../../lib/theme';
import Badge from '../Badge';
import ContractBadge from '../ContractBadge';
import Icon from '../Icon';
import SegmentedControl from '../SegmentedControl';
import { useLanding } from './LandingContext';
import Reveal, { SectionHeading } from './Reveal';

/** The two cards, in the order they sit side by side. */
export const MODE_CARDS = ['shariah', 'conventional'];

/**
 * How the example list changes when the preview switches: it fades and settles into place on
 * spring.smooth; under reduced motion it only fades, in place.
 */
export function exampleTransition(reduced) {
    return reduced
        ? { initial: { opacity: 0 }, animate: { opacity: 1 }, exit: { opacity: 0 }, transition: { duration: duration.fast, ease: ease.out } }
        : { initial: { opacity: 0, y: 12 }, animate: { opacity: 1, y: 0 }, exit: { opacity: 0, y: -12 }, transition: spring.smooth };
}

/**
 * The contracts the marketplace lists for one request in the previewed mode, with the terms as
 * the campaign page shows them (Campaign::termsForDisplay): Conventional lists all three, Shariah
 * only Murabahah and Mudarabah (Campaign::scopeVisibleTo).
 */
export function marketplaceRows(rows) {
    return Object.entries(rows)
        .filter(([, terms]) => terms !== null)
        .map(([type, terms]) => ({ type, terms }));
}

/**
 * "Two modes" (PB-67 follow-up): what choosing Conventional or Shariah means, replacing the
 * hero's bare "View the platform as" control.
 *
 * Two cards side by side, stacked below 768 px: Shariah mode in the sage tint and Conventional
 * mode in the blue one, whatever the page's mode. Each card carries its own data-mode (and the
 * current theme), so its canvas-top token, accent and badges come from that mode's palette; it is
 * not a [data-flood] tile, so the mode flood never repaints it. Under the cards, the same
 * MVR 50,000 request as the previewed mode lists it, the "What stays the same" strip, and the
 * notes on signed contracts and Settings.
 *
 * The toggle is a preview: it runs the same flood as before (the page's tint changes live), the
 * card for the previewed mode is marked "Previewing", the example list swaps, and the choice is
 * remembered for the visit and pre-sets the account's mode at sign-up (LandingMode), as the
 * hero's control did.
 */
export default function ModeSection({ onModeChange }) {
    const { copy, mode, reduced } = useLanding();
    const modes = copy.modes;
    const theme = useDocumentTheme();
    const toggleRef = useRef(null);
    const press = useRef(null);

    function change(next) {
        const rect = toggleRef.current?.getBoundingClientRect();
        const point = press.current ?? (rect ? { x: rect.left + rect.width / 2, y: rect.top + rect.height / 2 } : null);
        press.current = null;
        onModeChange?.(next, point);
    }

    const contracts = copy.contracts;
    const cards = {
        shariah: {
            ...modes.shariah,
            contracts: [`${contracts.murabahah.title}: ${contracts.murabahah.summary}`, `${contracts.mudarabah.title}: ${contracts.mudarabah.body}`],
        },
        conventional: { ...modes.conventional, contracts: [modes.conventional.loan] },
    };
    const rows = marketplaceRows(modes.marketplace.rows);

    return (
        <section id="modes" aria-labelledby="lp-modes-title" className="lp-section relative">
            <div className="mx-auto w-full max-w-310 px-8 max-md:px-5">
                <SectionHeading id="lp-modes-title" eyebrow={modes.eyebrow} title={modes.title} lead={modes.intro} />

                <Reveal className="mt-10 flex flex-wrap items-center gap-x-5 gap-y-3" data-mode-preview>
                    <div ref={toggleRef}>
                        <SegmentedControl
                            size="lg"
                            aria-label={modes.toggleLabel}
                            value={mode}
                            onChange={change}
                            onOptionPointerDown={(event) => {
                                press.current = { x: event.clientX, y: event.clientY };
                            }}
                            options={modes.modeLabels}
                        />
                    </div>
                    <div className="max-w-xl">
                        <p className="text-small-strong">{modes.toggleLabel}</p>
                        <p className="text-small text-ink-muted">{modes.toggleHint}</p>
                    </div>
                </Reveal>

                <div className="mt-10 grid grid-cols-2 items-stretch gap-8 max-md:mt-8 max-md:grid-cols-1 max-md:gap-5">
                    {MODE_CARDS.map((key, i) => (
                        <Reveal
                            key={key}
                            delay={i * 0.06}
                            data-mode={key}
                            data-theme={theme}
                            data-mode-card={key}
                            data-active={mode === key || undefined}
                            className="lp-mode-card flex flex-col gap-6 p-10 max-md:p-6"
                        >
                            <ModeCard words={cards[key]} labels={modes.labels} previewing={mode === key ? modes.previewing : null} />
                        </Reveal>
                    ))}
                </div>

                <Reveal data-flood className="lp-tile mt-8 p-10 max-md:p-6" aria-live="polite">
                    <AnimatePresence mode="wait" initial={false}>
                        <motion.div key={mode} {...exampleTransition(reduced)}>
                            <h3 className="text-title">{modes.marketplace.title}</h3>
                            <ul role="list" className="mt-5 grid gap-3">
                                {rows.map((row) => (
                                    <li key={row.type} className="flex flex-wrap items-center gap-x-4 gap-y-1.5">
                                        <ContractBadge type={row.type} />
                                        <span className="text-body tabular-nums">{row.terms}</span>
                                    </li>
                                ))}
                            </ul>
                            {modes.marketplace.hidden && <p className="mt-4 text-small text-ink-muted">{modes.marketplace.hidden}</p>}
                        </motion.div>
                    </AnimatePresence>
                </Reveal>

                <Reveal data-flood className="lp-tile mt-8 p-10 max-md:p-6">
                    <h3 className="text-title">{modes.stays.title}</h3>
                    <ul role="list" className="mt-6 grid grid-cols-4 gap-6 max-lg:grid-cols-2 max-md:grid-cols-1 max-md:gap-4">
                        {modes.stays.items.map((item) => (
                            <li key={item.title} className="flex gap-3">
                                <span className="lp-icon-chip" aria-hidden="true">
                                    <Icon name={item.icon} size={22} />
                                </span>
                                <div>
                                    <p className="text-body-strong">{item.title}</p>
                                    <p className="mt-1 text-small text-ink-muted">{item.body}</p>
                                </div>
                            </li>
                        ))}
                    </ul>
                    <div className="mt-8 grid gap-2 text-body">
                        <p>{modes.stays.signed}</p>
                        <p>{modes.stays.settings}</p>
                        <p className="lp-caption mt-2">{modes.stays.disclaimer}</p>
                    </div>
                </Reveal>
            </div>
        </section>
    );
}

/** One mode's card: who it is for, the contracts it shows, how returns are described, an example. */
function ModeCard({ words, labels, previewing }) {
    return (
        <>
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h3 className="text-title-lg">{words.title}</h3>
                {previewing && (
                    <Badge tone="primary" icon="eye">
                        {previewing}
                    </Badge>
                )}
            </div>
            <dl className="grid gap-5">
                <div>
                    <dt className="text-small-strong text-ink-muted">{labels.who}</dt>
                    <dd className="mt-1 text-body">{words.who}</dd>
                </div>
                <div>
                    <dt className="text-small-strong text-ink-muted">{labels.contracts}</dt>
                    <dd className="mt-1 text-body">
                        <ul role="list" className="grid gap-2">
                            {words.contracts.map((line) => (
                                <li key={line}>{line}</li>
                            ))}
                        </ul>
                        <p className="mt-2 text-ink-muted">{words.contractsNote}</p>
                    </dd>
                </div>
                <div>
                    <dt className="text-small-strong text-ink-muted">{labels.returns}</dt>
                    <dd className="mt-1 text-body">{words.returns}</dd>
                </div>
                <div>
                    <dt className="text-small-strong text-ink-muted">{labels.example}</dt>
                    <dd className="mt-1 text-body tabular-nums">{words.example}</dd>
                </div>
            </dl>
        </>
    );
}
