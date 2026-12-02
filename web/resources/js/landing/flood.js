/**
 * The geometry of the landing page's mode flood (PB-64): a circle of the Shariah canvas that grows
 * from where the visitor pressed the mode control, and tiles that change colour as its edge
 * reaches them. Plain functions with no DOM access, so each is unit-tested.
 */
import { settle } from '../lib/motion';

/** The flood's whole travel in ms: spring.fill's settle time, the same physics as its radius. */
export const FLOOD_MS = settle.fill;

/** The radius that covers the whole viewport from `point`: the distance to its farthest corner. */
export function floodRadius(point, viewport) {
    const dx = Math.max(point.x, viewport.width - point.x);
    const dy = Math.max(point.y, viewport.height - point.y);
    return Math.hypot(dx, dy);
}

/** The point of `rect` nearest to `point` (the point itself when it is inside). */
export function nearestPoint(rect, point) {
    return {
        x: Math.min(Math.max(point.x, rect.left), rect.right),
        y: Math.min(Math.max(point.y, rect.top), rect.bottom),
    };
}

/**
 * When a tile's colours start to change, in ms. Entering Shariah the wave grows outwards, so a
 * near tile changes first; leaving it the wave shrinks back, so a far tile changes first.
 * Reduced motion: 0 for every tile (the colours cross-fade together, which is not movement).
 */
export function floodDelay(rect, point, radius, { entering, reduced = false, total = FLOOD_MS }) {
    if (reduced || radius <= 0) return 0;
    const near = nearestPoint(rect, point);
    const share = Math.min(1, Math.hypot(near.x - point.x, near.y - point.y) / radius);
    return Math.round((entering ? share : 1 - share) * total);
}

/** The centre of an element's box: where the flood starts if there was no press to read. */
export function centreOf(rect) {
    return { x: rect.left + rect.width / 2, y: rect.top + rect.height / 2 };
}
