import { animate, motion, useInView, useMotionValue, useTransform } from 'motion/react';
import { useEffect, useId, useMemo, useRef, useState } from 'react';
import { settle, spring } from '../../lib/motion';
import { DIAGRAMS } from '../../landing/diagrams';
import { captionLayout, piecesLength, pointAlong, roundedPath, roundedPieces, travelTime, wrapWords } from '../../landing/paths';
import { ICONS } from '../icons';
import { useLanding } from './LandingContext';

/** A length token as a number of px (e.g. --radius-md → 16), read from the theme; 0 off the page. */
export function tokenPx(name, doc = globalThis.document) {
    if (!doc?.documentElement || typeof getComputedStyle !== 'function') return 0;
    return parseFloat(getComputedStyle(doc.documentElement).getPropertyValue(name)) || 0;
}

/** The bend radius of every connector: the platform's --radius-md (16 px at the diagrams' scale). */
export const BEND_TOKEN = '--radius-md';

/** How long the redraw takes before the dots start: the paths' spring.fill, staggered. */
const DRAW_MS = settle.fill + 200;

/**
 * How the money moves in one contract (PB-64): a flat, front-facing diagram, drawn left to right
 * on wide screens and top to bottom on phones (two inline SVGs; CSS shows one). Connectors are
 * 2.25-unit lines with rounded caps, joins and bends (arcs of --radius-md), small dots travel along
 * them, and captions sit beside them with their dots lined up.
 *
 *   <FlowDiagram contract="murabahah" copy={copy.contracts.murabahah.diagram} active />
 *
 * Each time it becomes the open contract (`active`, by scroll or by click alike) and is on
 * screen, it redraws: the connectors draw in (pathLength 0 → 1, spring.fill), the boxes and
 * captions fade and rise in turn (spring.smooth), and then the dots start to flow, exactly along
 * the rounded path (pointAlong). Reduced motion: drawn complete from the start, no dots; the
 * detail around it only fades.
 *
 * `copy` holds the diagram's label (its text alternative), node words and captions. The SVG is
 * one image to assistive technology (role="img" with that label); everything inside is hidden.
 */
export default function FlowDiagram({ contract, copy, active = true }) {
    const spec = DIAGRAMS[contract];
    if (!spec || !copy) return null;

    return (
        <div className="w-full">
            <Diagram layout={spec.h} copy={copy} active={active} className="lp-flow lp-flow--h" />
            <Diagram layout={spec.v} copy={copy} active={active} className="lp-flow lp-flow--v" />
        </div>
    );
}

function Diagram({ layout, copy, active, className }) {
    const { reduced } = useLanding();
    const ref = useRef(null);
    const seen = useInView(ref, { once: true, amount: 0.2 });
    const id = `lp-flow-${useId().replace(/[^a-zA-Z0-9_-]/g, '')}`;
    const keyNode = layout.nodes.find((node) => node.key);
    const radius = tokenPx(BEND_TOKEN);
    const paths = useMemo(() => layout.links.map((link) => roundedPieces(link.points, radius)), [layout, radius]);
    const play = !reduced && active && seen;
    const [flowing, setFlowing] = useState(false);

    useEffect(() => {
        if (!play) {
            setFlowing(false);
            return undefined;
        }
        const timer = window.setTimeout(() => setFlowing(true), DRAW_MS);
        return () => window.clearTimeout(timer);
    }, [play]);

    // Reduced motion: everything drawn and still. Otherwise hidden until it plays, and reset
    // (instantly, while the detail is faded out) whenever it stops being the open contract.
    const state = reduced ? undefined : play ? 'shown' : 'hidden';

    return (
        <svg ref={ref} className={className} viewBox={`0 0 ${layout.width} ${layout.height}`} role="img" aria-label={copy.label}>
            <defs>
                <radialGradient id={`${id}-glow`}>
                    <stop offset="0" style={{ stopColor: 'var(--accent-strong)', stopOpacity: 0.45 }} />
                    <stop offset="0.55" style={{ stopColor: 'var(--accent)', stopOpacity: 0.4 }} />
                    <stop offset="1" style={{ stopColor: 'var(--accent)', stopOpacity: 0 }} />
                </radialGradient>
            </defs>
            <motion.g aria-hidden="true" initial={false} animate={state}>
                {keyNode && (
                    <circle className="lp-flow__glow" cx={keyNode.x + keyNode.w / 2} cy={keyNode.y + keyNode.h / 2} r={150} fill={`url(#${id}-glow)`} />
                )}

                {paths.map((pieces, i) => (
                    <g key={i}>
                        <path className="lp-flow__base" d={roundedPath(pieces)} />
                        <motion.path
                            className="lp-flow__line"
                            data-tone={layout.links[i].tone}
                            d={roundedPath(pieces)}
                            variants={reduced ? undefined : drawIn(i)}
                        />
                    </g>
                ))}

                {layout.nodes.map((node, i) => (
                    <motion.g key={node.id} variants={reduced ? undefined : riseIn(i)}>
                        <Node node={node} words={copy.nodes[node.id]} />
                    </motion.g>
                ))}

                {layout.parts && (
                    <motion.g variants={reduced ? undefined : riseIn(layout.nodes.length)}>
                        <Parts parts={layout.parts} captions={copy.captions} />
                    </motion.g>
                )}

                {layout.captions.map((caption, i) => (
                    <motion.g key={caption.text} variants={reduced ? undefined : riseIn(layout.nodes.length + 1 + i)}>
                        <Caption caption={caption} layout={layout} text={copy.captions[caption.text]} />
                    </motion.g>
                ))}

                {flowing && paths.flatMap((pieces, i) => travellingDots(layout.links[i], pieces, i))}
            </motion.g>
        </svg>
    );
}

/** A connector drawing in, a little after the one before. Hidden again at once. */
const drawIn = (i) => ({
    hidden: { pathLength: 0, transition: { duration: 0 } },
    shown: { pathLength: 1, transition: { ...spring.fill, delay: i * 0.05 } },
});

/** A box, the price bar or a caption fading and rising into place in turn. Hidden again at once. */
const riseIn = (i) => ({
    hidden: { opacity: 0, y: 8, transition: { duration: 0 } },
    shown: { opacity: 1, y: 0, transition: { ...spring.smooth, delay: 0.1 + i * 0.05 } },
});

/** `link.dots` dots on one connector, spaced evenly along it, following its rounded bends. */
function travellingDots(link, pieces, index) {
    const count = link.dots ?? 0;
    return Array.from({ length: count }, (_, n) => (
        <Dot key={`${index}-${n}`} tone={link.tone} pieces={pieces} seconds={travelTime(link.points)} offset={n / count} />
    ));
}

/** One dot travelling along rounded pieces by distance, so it stays exactly on the drawn path. */
function Dot({ tone, pieces, seconds, offset }) {
    const total = piecesLength(pieces);
    const distance = useMotionValue(offset * total);
    const cx = useTransform(distance, (d) => pointAlong(pieces, d).x);
    const cy = useTransform(distance, (d) => pointAlong(pieces, d).y);

    useEffect(() => {
        // From its spaced start to the end, then round again from the start, at one steady speed.
        const first = animate(distance, total, { duration: seconds * (1 - offset), ease: 'linear' });
        let loop;
        first.then(() => {
            distance.set(0);
            loop = animate(distance, total, { duration: seconds, ease: 'linear', repeat: Infinity });
        });
        return () => {
            first.stop();
            loop?.stop();
        };
    }, [distance, total, seconds, offset]);

    return (
        <motion.circle
            className="lp-flow__dot"
            data-tone={tone}
            r={3.5}
            cx={cx}
            cy={cy}
            initial={{ opacity: 0 }}
            animate={{ opacity: 1 }}
            transition={{ duration: 0.16 }}
        />
    );
}

function Node({ node, words }) {
    const [title, sub] = words ?? ['', ''];
    const Icon = ICONS[node.icon];
    const lines = wrapWords(sub, Math.floor((node.w - 68) / 6.2));
    const block = 18 + lines.length * 15;
    const top = node.y + (node.h - block) / 2 + 13;

    return (
        <g>
            <rect className="lp-flow__node" data-key={node.key || undefined} x={node.x} y={node.y} width={node.w} height={node.h} rx={16} />
            <rect className="lp-flow__chip" x={node.x + 12} y={node.y + node.h / 2 - 18} width={36} height={36} rx={11} />
            {Icon && <Icon className="lp-flow__icon" x={node.x + 20} y={node.y + node.h / 2 - 10} size={20} />}
            <text className="lp-flow__title" x={node.x + 60} y={top}>
                {title}
            </text>
            {lines.map((line, i) => (
                <text key={line} className="lp-flow__sub" x={node.x + 60} y={top + 17 + i * 15}>
                    {line}
                </text>
            ))}
        </g>
    );
}

function Caption({ caption, layout, text }) {
    const placed = captionLayout(caption, layout.links, layout.offset, text);

    return (
        <g>
            <circle className="lp-flow__mark" data-tone={caption.tone} cx={placed.dot.x} cy={placed.dot.y} r={3.5} />
            {placed.lines.map((line) => (
                <text key={line.text} className="lp-flow__caption" x={line.x} y={line.y} textAnchor={placed.anchor}>
                    {line.text}
                </text>
            ))}
        </g>
    );
}

/** The price bar: capital and return (conventional), or cost and a locked markup (Murabahah). */
function Parts({ parts, captions }) {
    const inner = parts.w - 24;
    const first = Math.round(inner * parts.split) - 3;
    const second = inner - first - 6;
    const barY = parts.y + 8;
    const barH = parts.h - 16;
    const [firstLabel, secondLabel] = parts.labels;
    const Lock = ICONS.lock;

    return (
        <g>
            <rect className="lp-flow__node" x={parts.x} y={parts.y} width={parts.w} height={parts.h} rx={12} />
            <rect className="lp-flow__part" data-tone="capital" x={parts.x + 12} y={barY} width={first} height={barH} rx={6} />
            <rect className="lp-flow__part" data-tone="return" x={parts.x + 12 + first + 6} y={barY} width={second} height={barH} rx={6} />
            {firstLabel && (
                <text className="lp-flow__part-label" x={parts.x + 22} y={barY + barH / 2 + 4}>
                    {captions[firstLabel]}
                </text>
            )}
            {secondLabel && (
                <text className="lp-flow__part-label" x={parts.x + 12 + first + 16} y={barY + barH / 2 + 4}>
                    {captions[secondLabel]}
                </text>
            )}
            {parts.lock && <Lock className="lp-flow__lock" x={parts.x + 12 + first + 6 + second / 2 - 7} y={barY + barH / 2 - 7} size={14} />}
            {parts.caption && (
                <text className="lp-flow__caption" x={parts.x + parts.w / 2} y={parts.y + parts.h + 20} textAnchor="middle">
                    {captions[parts.caption]}
                </text>
            )}
        </g>
    );
}
