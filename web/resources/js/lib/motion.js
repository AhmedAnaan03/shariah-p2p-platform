/**
 * The motion tokens of design system v2 (resources/design/tokens.json, 2-Motion.md) as JS values
 * for Motion, which takes seconds and cubic-bezier arrays rather than CSS strings. motion.test.js
 * checks they still match tokens.json, so the two can't drift apart.
 *
 *   <motion.div transition={{ duration: duration.base, ease: ease.enter }} />
 *
 * REDESIGN-1 moved the values onto v2 and kept the v1 names the components use (moderate, mode,
 * count, enter, exit) as aliases of the nearest v2 token. REDESIGN-3 adds the v2 springs.
 */
import { useReducedMotion } from 'motion/react';

export { useReducedMotion };

/** Seconds. */
export const duration = {
    instant: 0, // duration-instant: the reduced-motion replacement for a movement
    fast: 0.16, // duration-fast: hover, fades, exits
    base: 0.24, // duration-base: default UI transition
    moderate: 0.24, // v1 name, now duration-base
    slow: 0.32, // duration-slow: progress, bars, the colour cross-fade
    mode: 0.32, // v1 name, now duration-slow (the mode and theme cross-fade)
    count: 0.734, // v1 name, now duration-spring-number (a figure rolling to a new value)
};

export const ease = {
    standard: [0.2, 0, 0, 1], // easing-standard
    enter: [0.22, 1, 0.36, 1], // easing-out
    exit: [0.4, 0, 1, 1], // easing-in
    mode: [0.2, 0, 0, 1], // easing-standard
};

/** If a spring is ever needed. No bounce. */
export const spring = { type: 'spring', stiffness: 400, damping: 40 };

/**
 * The page change: the new page fades in and rises 8 px over duration-base, the old one fades
 * out over duration-fast. With reduced motion there is no movement and no fade.
 */
export function pageTransition(reduced) {
    if (reduced) {
        return {
            initial: { opacity: 0 },
            animate: { opacity: 1, transition: { duration: duration.instant } },
            exit: { opacity: 0, transition: { duration: duration.instant } },
        };
    }
    return {
        initial: { opacity: 0, y: 8 },
        animate: { opacity: 1, y: 0, transition: { duration: duration.moderate, ease: ease.enter } },
        exit: { opacity: 0, transition: { duration: duration.fast, ease: ease.exit } },
    };
}

/** A row leaving a list (an approved user leaving the queue): height and opacity, duration-base. */
export function rowExit(reduced) {
    return reduced
        ? { opacity: 0, transition: { duration: duration.instant } }
        : { opacity: 0, height: 0, transition: { duration: duration.base, ease: ease.exit } };
}

/** Button press: scale to 0.98 over duration-fast (none with reduced motion). REDESIGN-3: spring.press to 0.97. */
export function pressProps(reduced, disabled = false) {
    return reduced || disabled ? {} : { whileTap: { scale: 0.98 }, transition: { duration: duration.fast } };
}
