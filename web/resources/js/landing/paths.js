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

/**
 * A connector with rounded bends (PB-64): straight runs joined by quarter-circle arcs of radius
 * `radius` (the platform's --radius-md, read from the token by the caller). A bend never takes
 * more than half of a run it shares with another bend, or all of an end run, so short runs get
 * a tighter arc. Returns the pieces in order, each a line or an arc, with its length.
 */
export function roundedPieces(points, radius) {
    const unit = (a, b) => {
        const length = Math.hypot(b[0] - a[0], b[1] - a[1]) || 1;
        return [(b[0] - a[0]) / length, (b[1] - a[1]) / length, length];
    };
    const pieces = [];
    let from = points[0];
    const last = points.length - 1;

    for (let i = 1; i < last; i++) {
        const [ix, iy, inLength] = unit(points[i - 1], points[i]);
        const [ox, oy, outLength] = unit(points[i], points[i + 1]);
        const r = Math.max(0, Math.min(radius, inLength * (i === 1 ? 1 : 0.5), outLength * (i + 1 === last ? 1 : 0.5)));
        const start = [points[i][0] - ix * r, points[i][1] - iy * r];
        const end = [points[i][0] + ox * r, points[i][1] + oy * r];
        pieces.push({ type: 'line', from, to: start, length: Math.hypot(start[0] - from[0], start[1] - from[1]) });
        if (r > 0) {
            // In screen coordinates (y down) a positive cross product is a clockwise turn: sweep 1.
            const sweep = ix * oy - iy * ox > 0 ? 1 : 0;
            const centre = [start[0] + ox * r, start[1] + oy * r];
            pieces.push({ type: 'arc', from: start, to: end, centre, r, sweep, length: (Math.PI / 2) * r });
        }
        from = end;
    }
    pieces.push({ type: 'line', from, to: points[last], length: Math.hypot(points[last][0] - from[0], points[last][1] - from[1]) });
    return pieces;
}

/** The SVG path of rounded pieces: "M … L … A r r 0 0 sweep x y …". */
export function roundedPath(pieces) {
    const round = (n) => Math.round(n * 100) / 100;
    const start = pieces[0].from;
    return [
        `M${round(start[0])} ${round(start[1])}`,
        ...pieces.map((piece) =>
            piece.type === 'arc'
                ? `A${round(piece.r)} ${round(piece.r)} 0 0 ${piece.sweep} ${round(piece.to[0])} ${round(piece.to[1])}`
                : `L${round(piece.to[0])} ${round(piece.to[1])}`,
        ),
    ].join(' ');
}

/** The total length of rounded pieces. */
export const piecesLength = (pieces) => pieces.reduce((total, piece) => total + piece.length, 0);

/**
 * The point `distance` along rounded pieces, exactly on the drawn path (on an arc too), so a dot
 * travelling by distance follows the rounded corners. Clamped to the ends.
 */
export function pointAlong(pieces, distance) {
    let left = Math.max(0, distance);
    for (const piece of pieces) {
        if (left <= piece.length || piece === pieces[pieces.length - 1]) {
            const t = piece.length ? Math.min(1, left / piece.length) : 0;
            if (piece.type === 'line') {
                return { x: piece.from[0] + (piece.to[0] - piece.from[0]) * t, y: piece.from[1] + (piece.to[1] - piece.from[1]) * t };
            }
            const a0 = Math.atan2(piece.from[1] - piece.centre[1], piece.from[0] - piece.centre[0]);
            const angle = a0 + (piece.sweep ? 1 : -1) * t * (Math.PI / 2);
            return { x: piece.centre[0] + piece.r * Math.cos(angle), y: piece.centre[1] + piece.r * Math.sin(angle) };
        }
        left -= piece.length;
    }
    return { x: pieces[0].from[0], y: pieces[0].from[1] };
}
