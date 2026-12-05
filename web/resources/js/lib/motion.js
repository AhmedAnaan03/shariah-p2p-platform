/**
 * The motion tokens of design system v2 (resources/design/tokens.json, 2-Motion.md) as JS values
 * for Motion, which takes seconds and cubic-bezier arrays rather than CSS strings. motion.test.js
 * checks them against tokens.json (durations, easings, scale, lift, and each spring's CSS settle
 * time), so the two can't drift apart. Components import from here and never write a literal
 * spring or duration.
 *
 *   <motion.span layoutId="nav-pill" transition={spring.snappy} />
 *   <motion.div initial={{ opacity: 0 }} animate={{ opacity: 1 }} exit={{ opacity: 0, transition: exit }} />
 *
 * The app is wrapped once in <MotionConfig> (AppRoot): with Reduce motion on, Motion drops every
 * transform and layout animation (they jump) and keeps opacity and colour. That is the v2
 * fallback, so most patterns need no extra code; the helpers below spell it out where a pattern
 * asks for more (a fade at duration-fast, a number set at once).
 *
 * PB-65: Reduce motion is a setting (system, on or off) that overrides the device. AppRoot passes
 * it to MotionConfig ('user', 'always' or 'never'), and useReducedMotion below reads MotionConfig
 * rather than the device alone, so every component follows the setting.
 */
import { useInView, useReducedMotionConfig } from 'motion/react';
import { useRef } from 'react';

/** Whether to reduce motion here: the user's setting, or the device's when it is "system". */
export function useReducedMotion() {
    return Boolean(useReducedMotionConfig());
}

/** The setting (users.reduce_motion) as MotionConfig's reducedMotion. */
export const MOTION_CONFIG = { system: 'user', on: 'always', off: 'never' };

/** The setting as <html data-motion>, which the CSS reads (absent: follow the device). */
export const MOTION_ATTRIBUTE = { system: null, on: 'reduce', off: 'full' };

/** Put the setting on <html> at once (Settings, before the save returns). */
export function applyMotion(setting, doc = document) {
    const value = MOTION_ATTRIBUTE[setting] ?? null;
    if (value) doc.documentElement.dataset.motion = value;
    else delete doc.documentElement.dataset.motion;
}

/** Seconds (tokens.json duration-*). */
export const duration = {
    instant: 0, // duration-instant: the reduced-motion replacement for a movement
    fast: 0.16, // duration-fast: hover colour, fades, tooltips, every exit
    base: 0.24, // duration-base: a CSS transition without a spring
    slow: 0.32, // duration-slow: the mode and theme cross-fade
    stagger: 0.03, // duration-stagger: between tiles on page entry
    shimmer: 1.4, // duration-shimmer: one pass of the skeleton shimmer
};

/** Cubic-bezier arrays (tokens.json easing-*). Only for colour and opacity: anything that moves uses a spring. */
export const ease = {
    out: [0.22, 1, 0.36, 1], // easing-out: entrances and fades
    in: [0.4, 0, 1, 1], // easing-in: exits only, at duration-fast
    standard: [0.2, 0, 0, 1], // easing-standard: colour cross-fades
};

/**
 * The five v2 springs (2-Motion.md, "Tokens"). All critically damped except `snappy`, whose 0.12
 * is a barely visible settle for indicators that slide. `settle` is each one's CSS form in
 * tokens.json (duration-spring-*, the time to settle fully, used with easing-spring-*).
 */
export const spring = {
    press: { type: 'spring', visualDuration: 0.16, bounce: 0 }, // a press to scale-press and release
    snappy: { type: 'spring', visualDuration: 0.26, bounce: 0.12 }, // nav pill, tab underline, segmented thumb
    smooth: { type: 'spring', visualDuration: 0.3, bounce: 0 }, // page and card entry, hover lift, modal, sheet, toast
    number: { type: 'spring', visualDuration: 0.45, bounce: 0 }, // money rolling to a new value
    fill: { type: 'spring', visualDuration: 0.7, bounce: 0 }, // rings and bars filling on first view
};

/** The CSS settle time of each spring in ms (tokens.json duration-spring-*). */
export const settle = { press: 300, snappy: 403, smooth: 517, number: 734, fill: 1135 };

/**
 * spring.fill sampled as a curve (tokens.json easing-spring-fill, the points of its CSS linear()),
 * for animation code that can't run a Motion spring: Recharts takes `animationEasing` as a
 * function and `animationDuration` in ms, so a chart's bars grow on the same physics as the rings.
 *
 *   <Bar animationDuration={settle.fill} animationEasing={fillEasing} />
 */
export const FILL_CURVE = [0, 0.083, 0.246, 0.415, 0.564, 0.683, 0.775, 0.842, 0.89, 0.925, 0.949, 0.965, 0.977, 0.984, 0.99, 0.993, 0.995, 0.997, 1];

/** A piecewise-linear easing through evenly spaced points, like CSS linear(). */
export function curveEasing(points) {
    const steps = points.length - 1;
    return (t) => {
        if (t <= 0) return points[0];
        if (t >= 1) return points[steps];
        const x = t * steps;
        const i = Math.floor(x);
        return points[i] + (points[i + 1] - points[i]) * (x - i);
    };
}

export const fillEasing = curveEasing(FILL_CURVE);

/** A fade in (duration-fast, easing-out), and an exit (duration-fast, easing-in: never a spring). */
export const fade = { duration: duration.fast, ease: ease.out };
export const exit = { duration: duration.fast, ease: ease.in };

/** scale-press, the pressable-card press, and lift-hover (px). */
export const scale = { press: 0.97, card: 0.99 };
export const lift = { hover: -2 };

/** Page entry: tiles stagger 30 ms apart, and the delay stops growing after 8 tiles (240 ms). */
export const STAGGER_CAP = 8;
export const staggerDelay = (index) => Math.min(index, STAGGER_CAP) * duration.stagger;

/**
 * The page (2-Motion.md, pattern 2). The page's wrapper is `variants={pageVariants(reduced)}`
 * with initial="hidden" animate="show" exit="leave", and every tile inside it (Card, StatCard,
 * CampaignCard, WalletCard) is `variants={tileVariants(reduced)}`: Motion passes the labels down
 * through the plain elements between them, so the tiles rise in order without the pages knowing.
 * Reduced motion: an opacity fade over duration-fast, all at once.
 */
export function pageVariants(reduced) {
    return {
        hidden: {},
        show: { transition: { delayChildren: reduced ? 0 : staggerDelay } },
        // Not called "exit": a Table row's own exit variant has that name, and the page's label
        // would reach it and close every row up as the page leaves.
        leave: { opacity: 0, transition: exit },
    };
}

export function tileVariants(reduced) {
    return reduced
        ? { hidden: { opacity: 0 }, show: { opacity: 1, transition: fade } }
        : { hidden: { opacity: 0, y: 8 }, show: { opacity: 1, y: 0, transition: spring.smooth } };
}

/**
 * A row leaving a list (an approved user leaving the queue): it fades and closes up. An exit, so
 * duration-fast with easing-in, never a spring. Reduced motion: it only fades.
 */
export function rowExit(reduced) {
    return reduced ? { opacity: 0, transition: exit } : { opacity: 0, height: 0, transition: exit };
}

/** Button press (pattern 4): scale-press on spring.press. None with reduced motion or when disabled. */
export function pressProps(reduced, disabled = false) {
    return reduced || disabled ? {} : { whileTap: { scale: scale.press }, transition: spring.press };
}

/**
 * A card that navigates or opens something (pattern 3): lifts 2 px on hover and presses to 0.99,
 * on spring.smooth. Static tiles never lift. Reduced motion: no lift (the shadow still deepens in CSS).
 */
export function liftProps(reduced) {
    return reduced ? {} : { whileHover: { y: lift.hover }, whileTap: { scale: scale.card }, transition: spring.smooth };
}

/**
 * An action link's arrow (REDESIGN-4): the link gets `nudgeProps(reduced)` and its arrow
 * `variants={arrowNudge}`, so hovering the link slides the arrow 2 px right on spring.snappy and
 * back. Reduced motion: no props, so the arrow stays still.
 */
export const arrowNudge = {
    rest: { x: 0, transition: spring.snappy },
    hover: { x: 2, transition: spring.snappy },
};

export function nudgeProps(reduced) {
    return reduced ? {} : { initial: 'rest', animate: 'rest', whileHover: 'hover' };
}

/**
 * The cash flow calendar changing month (PB-63): the new month slides in 24 px from the side it
 * comes from (`custom` is 1 for later, -1 for earlier) on spring.smooth, and the old one fades out
 * at duration-fast. Reduced motion: the new month is simply there, with no slide and no fade.
 */
export const MONTH_SHIFT = 24;

export function monthSlide(reduced) {
    if (reduced) {
        const instant = { opacity: 1, x: 0, transition: { duration: duration.instant } };
        return { enter: instant, center: instant, leave: { opacity: 0, transition: { duration: duration.instant } } };
    }
    return {
        enter: (dir) => ({ opacity: 0, x: dir * MONTH_SHIFT }),
        center: { opacity: 1, x: 0, transition: spring.smooth },
        leave: (dir) => ({ opacity: 0, x: -dir * MONTH_SHIFT, transition: exit }),
    };
}

/**
 * A ring or bar filling (pattern 6): spring.fill the first time it is seen, spring.smooth for a
 * later change. Reduced motion: the final value at once.
 */
export function fillTransition(reduced, first = true) {
    if (reduced) return { duration: duration.instant };
    return first ? spring.fill : spring.smooth;
}

/**
 * A ring or bar that fills on first view (pattern 6): `ref` goes on the element, `shown` is true
 * once 10 % of it has scrolled into view (once per mount), and `transition` is spring.fill for the
 * value it first showed and spring.smooth for a later one (a pledge landing). Reduced motion:
 * `shown` is true at once and the transition instant, so the final value is drawn straight away.
 *
 *   const fill = useFill(percent);
 *   <motion.div ref={fill.ref} initial={fill.initial({ width: '0%' })} animate={{ width: fill.shown ? `${percent}%` : '0%' }} transition={fill.transition} />
 */
export function useFill(value) {
    const ref = useRef(null);
    const reduced = useReducedMotion();
    const inView = useInView(ref, { once: true, margin: '-10% 0px' });
    const first = useRef(value);

    return {
        ref,
        shown: reduced || inView,
        transition: fillTransition(reduced, value === first.current),
        initial: (from) => (reduced ? false : from),
    };
}
