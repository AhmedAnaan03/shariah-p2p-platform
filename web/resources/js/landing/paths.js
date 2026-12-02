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
