/**
 * Helpers for the contract diagrams (PB-64): straight paths drawn from a list of points, the dots
 * that travel along them, and captions wrapped onto lines. No DOM access, so each is tested.
 */

/** An SVG path through `points`, with straight segments: "M x y L x y …". */
export function pathThrough(points) {
    return points.map(([x, y], i) => `${i === 0 ? 'M' : 'L'}${x} ${y}`).join(' ');
}

/** Total length of a polyline. */
export function lengthOf(points) {
    let total = 0;
    for (let i = 1; i < points.length; i++) {
        total += Math.hypot(points[i][0] - points[i - 1][0], points[i][1] - points[i - 1][1]);
    }
    return total;
}

/**
 * Keyframes that move a dot along `points` at a steady speed: `cx` and `cy` for each corner, and
 * `times` (0..1) proportional to the distance travelled, so it never rushes a short segment.
 */
export function pathKeyframes(points) {
    const total = lengthOf(points) || 1;
    let travelled = 0;
    const times = points.map((point, i) => {
        if (i > 0) travelled += Math.hypot(point[0] - points[i - 1][0], point[1] - points[i - 1][1]);
        return travelled / total;
    });
    return { cx: points.map(([x]) => x), cy: points.map(([, y]) => y), times };
}

/** Seconds for a dot to travel `length` SVG units: one steady speed for every diagram. */
export const DOT_SPEED = 160; // units a second

export function travelTime(points) {
    return Math.max(0.6, lengthOf(points) / DOT_SPEED);
}

/** Words of `text` on lines of at most `max` characters (a single long word stays whole). */
export function wrapWords(text, max) {
    const lines = [];
    let line = '';
    for (const word of String(text).split(/\s+/).filter(Boolean)) {
        const next = line ? `${line} ${word}` : word;
        if (next.length > max && line) {
            lines.push(line);
            line = word;
        } else {
            line = next;
        }
    }
    if (line) lines.push(line);
    return lines;
}

/** Space between the lines of a wrapped caption, in SVG units. */
export const CAPTION_LINE = 16;

/** Roughly how wide a caption line is (12 px Geist, weight 600), for the layout tests. */
export const captionWidth = (text) => String(text).length * 6.6;

/**
 * Where a caption goes, from the connector it describes (PB-64). Its dot sits `offset` away from
 * the segment: above or below a horizontal one (12 units in from its left end), left or right
 * of a vertical one (at its middle). A wrapped caption grows away from the connector, so the dot
 * always stays on the line nearest the connector: the last line above, the first line below or
 * beside. The same `offset` for every caption in a diagram keeps all their dots in line.
 *
 * Returns { dot: {x, y}, anchor, lines: [{ text, x, y }], dotLine } (y is the text baseline;
 * dotLine is the index of the line the dot sits on).
 */
export function captionLayout(caption, links, offset, text) {
    const points = links[caption.link].points;
    const seg = caption.seg ?? 0;
    const [a, b] = [points[seg], points[seg + 1]];
    const words = caption.wrap ? wrapWords(text, caption.wrap) : [String(text)];
    const horizontal = a[1] === b[1];

    let dot;
    let anchor = 'start';
    let textX;
    let dotLine = 0;
    let baseline;

    if (horizontal) {
        const x = Math.min(a[0], b[0]) + 12;
        textX = x + 9;
        if (caption.side === 'below') {
            dot = { x, y: a[1] + offset };
            baseline = (i) => dot.y + 4 + i * CAPTION_LINE;
        } else {
            dot = { x, y: a[1] - offset };
            dotLine = words.length - 1;
            baseline = (i) => dot.y + 4 - (words.length - 1 - i) * CAPTION_LINE;
        }
    } else {
        const y = (a[1] + b[1]) / 2;
        if (caption.side === 'left') {
            dot = { x: a[0] - offset, y };
            anchor = 'end';
            textX = dot.x - 9;
        } else {
            dot = { x: a[0] + offset, y };
            textX = dot.x + 9;
        }
        baseline = (i) => dot.y + 4 + i * CAPTION_LINE;
    }

    return { dot, anchor, dotLine, lines: words.map((line, i) => ({ text: line, x: textX, y: baseline(i) })) };
}
