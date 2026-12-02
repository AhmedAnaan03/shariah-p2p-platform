/**
 * Scroll-linked progress for the landing page (PB-64), as plain functions so they can be tested
 * without a browser. Motion's useScroll gives a 0..1 progress; useTransform passes it through
 * these. They only ever move graphics (tiles, dots, the plane): no figure or label depends on
 * them.
 */

const clamp01 = (value) => Math.min(1, Math.max(0, value));

/**
 * "How it works": how built step `index`'s tile is (0 hidden, 1 in place) when the list of `count`
 * steps has scrolled `progress` (0 when its top reaches the middle of the screen, 1 when its
 * bottom does). Each tile builds over the half step before its own, so the first tile is already
 * in place when the list arrives.
 */
export function stepBuild(progress, index, count) {
    const position = progress * count;
    return clamp01((position - (index - 0.5)) / 0.5);
}

/** True while step `index` is the one in the middle of the screen (its title is ink, not muted). */
export function stepInFocus(progress, index, count) {
    const position = Math.min(progress * count, count - 0.0001);
    return Math.floor(Math.max(0, position)) === index;
}

/** Hero plane: from tilted (0) to nearly flat (1) as the stage scrolls through the screen. */
export const PLANE = { from: 0.18, to: 0.62, tilt: [50, 20], scale: [1, 1.06], turn: -30 };

/** The plane's resting pose: what reduced motion shows, and where the scroll ends. */
export const PLANE_FLAT = { rotateX: PLANE.tilt[1], rotateZ: PLANE.turn, scale: PLANE.scale[1] };

/**
 * The contract deck fanning in: card `index` of three slides in from behind the middle one.
 * Returns its offset as a share of its own width, its rise in px and its turn in degrees, at
 * `progress` (0 the deck just entering, 1 in place).
 */
export const FAN = [
    { x: 1.08, y: 18, rotate: -7 },
    { x: 0, y: 0, rotate: 2 },
    { x: -1.08, y: 30, rotate: 9 },
];

export function fanPose(progress, index) {
    const from = FAN[index] ?? FAN[1];
    const rest = 1 - clamp01(progress);
    // `+ 0` turns -0 into 0, so a card at rest has no turn at all.
    return { x: `${from.x * rest * 100 + 0}%`, y: from.y * rest + 0, rotate: from.rotate * rest + 0 };
}

/**
 * A pinned sequence's progress (PB-64): 0 when the pinned block reaches its sticky position,
 * 1 when the track it scrolls through ends. `trackTop` is the track's top relative to the
 * viewport, `trackHeight` its height, `blockHeight` the pinned block's, `top` the sticky offset.
 */
export function pinnedProgress(trackTop, trackHeight, blockHeight, top) {
    const distance = trackHeight - blockHeight;
    if (distance <= 0) return 0;
    return clamp01((top - trackTop) / distance);
}

/** Which of `count` steps a sequence is on at `progress`: equal shares of the scroll. */
export function sequenceIndex(progress, count) {
    return Math.min(count - 1, Math.max(0, Math.floor(clamp01(progress) * count)));
}

/**
 * The sticky offset: just under the floating header, or higher when the block is taller than
 * the room left, so its bottom stays on screen.
 */
export function stickyTop(viewportHeight, headerBottom, blockHeight, margin = 16) {
    return Math.min(headerBottom, viewportHeight - blockHeight - margin);
}

/**
 * The zoom that makes the "How it works" tile stack fit: the room left in the viewport once
 * the sticky offset, a margin and everything else in the pinned block (`fixed`) are taken,
 * divided by the stack's natural height, within [min, max].
 */
export function fitZoom({ viewportHeight, top, fixed, base, margin = 16, min = 0.35, max = 0.8 }) {
    const room = viewportHeight - top - margin - fixed;
    return Math.min(max, Math.max(min, room / base));
}

/**
 * The contract open in the deck (PB-64): while the visitor hasn't chosen one, the one the
 * scroll has reached; once they click a card, theirs, for the rest of the visit.
 */
export function openContract({ manual, chosen, progress, contracts }) {
    if (manual) return chosen;
    return contracts[sequenceIndex(progress, contracts.length)];
}
