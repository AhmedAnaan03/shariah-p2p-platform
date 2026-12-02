import { motion, useInView } from 'motion/react';
import { useId, useRef } from 'react';
import { DIAGRAMS } from '../../landing/diagrams';
import { captionLayout, pathKeyframes, pathThrough, travelTime, wrapWords } from '../../landing/paths';
import { ICONS } from '../icons';
import { useLanding } from './LandingContext';

/**
 * How the money moves in one contract (PB-64): a flat, front-facing diagram, drawn left to right
 * on wide screens and top to bottom on phones (two inline SVGs; CSS shows one). Straight paths
 * carry small dots that travel along them, with static captions beside them.
 *
 *   <FlowDiagram contract="murabahah" copy={copy.contracts.murabahah.diagram} />
 *
 * `copy` holds the diagram's label (its text alternative), node words and captions. The SVG is
 * one image to assistive technology (role="img" with that label); everything inside is hidden.
 *
 * The dots only run while the diagram is on screen and its contract is the open one (`active`). Reduced motion: no dots at all, so nothing
 * moves; the paths, captions and boxes stay as they are.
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
    const inView = useInView(ref, { amount: 0.2 });
    const id = `lp-flow-${useId().replace(/[^a-zA-Z0-9_-]/g, '')}`;
    const keyNode = layout.nodes.find((node) => node.key);

    return (
        <svg ref={ref} className={className} viewBox={`0 0 ${layout.width} ${layout.height}`} role="img" aria-label={copy.label}>
            <defs>
                <radialGradient id={`${id}-glow`}>
                    <stop offset="0" style={{ stopColor: 'var(--accent-strong)', stopOpacity: 0.45 }} />
                    <stop offset="0.55" style={{ stopColor: 'var(--accent)', stopOpacity: 0.4 }} />
                    <stop offset="1" style={{ stopColor: 'var(--accent)', stopOpacity: 0 }} />
                </radialGradient>
            </defs>
            <g aria-hidden="true">
                {keyNode && (
                    <circle className="lp-flow__glow" cx={keyNode.x + keyNode.w / 2} cy={keyNode.y + keyNode.h / 2} r={150} fill={`url(#${id}-glow)`} />
                )}

                {layout.links.map((link, i) => (
                    <g key={i}>
                        <path className="lp-flow__base" d={pathThrough(link.points)} />
                        <path className="lp-flow__line" data-tone={link.tone} d={pathThrough(link.points)} />
                    </g>
                ))}

                {layout.nodes.map((node) => (
                    <Node key={node.id} node={node} words={copy.nodes[node.id]} />
                ))}

                {layout.parts && <Parts parts={layout.parts} captions={copy.captions} />}

                {layout.captions.map((caption) => (
                    <Caption key={caption.text} caption={caption} layout={layout} text={copy.captions[caption.text]} />
                ))}

                {!reduced && active && inView && layout.links.flatMap((link, i) => travellingDots(link, i))}
            </g>
        </svg>
    );
}

/** `link.dots` dots on one path, spaced evenly along its loop. */
function travellingDots(link, index) {
    const count = link.dots ?? 0;
    if (count === 0) return [];
    const frames = pathKeyframes(link.points);
    const seconds = travelTime(link.points);

    return Array.from({ length: count }, (_, n) => (
        <motion.circle
            key={`${index}-${n}`}
            className="lp-flow__dot"
            data-tone={link.tone}
            r={3.5}
            initial={{ cx: frames.cx[0], cy: frames.cy[0], opacity: 0 }}
            animate={{ cx: frames.cx, cy: frames.cy, opacity: 1 }}
            transition={{
                cx: { duration: seconds, times: frames.times, ease: 'linear', repeat: Infinity, delay: (n * seconds) / count },
                cy: { duration: seconds, times: frames.times, ease: 'linear', repeat: Infinity, delay: (n * seconds) / count },
                opacity: { duration: 0.16, delay: (n * seconds) / count },
            }}
        />
    ));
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
