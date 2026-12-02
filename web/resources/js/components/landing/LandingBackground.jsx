import { animate, motion, useMotionTemplate, useMotionValue } from 'motion/react';
import { useCallback, useEffect, useRef } from 'react';
import { duration, ease, spring } from '../../lib/motion';
import { useDocumentTheme } from '../../lib/theme';
import { FLOOD_MS, floodDelay, floodRadius } from '../../landing/flood';
import { writeDocumentMode } from '../../lib/mode';
import { rememberLandingMode, switchLandingMode } from '../../landing/mode';

/**
 * The landing page's one background (PB-64): the canvas gradient on a layer fixed to the
 * viewport, the Shariah flood above it, and a dot grid across the whole page. Every section is
 * transparent, so the page never shows a colour line where one section meets the next.
 *
 * `flood` (from useModeFlood) gives the flood layer's clip-path and look as Motion values. The
 * layer is always painted in the Shariah canvas (data-mode="shariah") and the current theme.
 */
export default function LandingBackground({ flood }) {
    const theme = useDocumentTheme();

    return (
        <>
            <div aria-hidden="true" className="lp-bg" />
            <motion.div
                aria-hidden="true"
                data-mode="shariah"
                data-theme={theme}
                className="lp-flood"
                style={{ clipPath: flood.clipPath, opacity: flood.opacity }}
            />
            <div aria-hidden="true" className="lp-dots" data-dot-grid />
        </>
    );
}

/**
 * The mode flood. `switchMode(current, next, point)` switches the page to `next`:
 *
 *  - Entering Shariah, a circle of the Shariah canvas grows from `point` (where the visitor
 *    pressed) on spring.fill until it covers the screen, then fades. Each tile ([data-flood])
 *    changes colour as the circle's edge reaches it, nearest first, and the page itself (the
 *    canvas and the text on it) once the circle has nearly covered the screen.
 *  - Leaving Shariah, the circle starts full and shrinks back to `point`; the page changes at
 *    once under it and the farthest tiles first.
 *  - Reduced motion: no circle and no wave. <html data-mode> changes and every colour
 *    cross-fades together over duration-slow, which is not movement and stays.
 *
 * How a tile changes on its own: for the length of the flood every tile carries its own
 * data-mode and data-theme (first the old mode, then the new one at its moment), and
 * `.lp[data-flooding] [data-flood]` cross-fades its colour tokens. A tile's colours come from its
 * own attributes, not from a parent that is itself cross-fading, so the fades never stack up.
 * When the flood ends the attributes go and everything follows <html> again.
 *
 * `onPending(mode)` gets the chosen mode at once (so the control and the wording switch straight
 * away) and null when the flood is over and <html> carries it.
 */
export function useModeFlood(rootRef, reduced, onPending = () => {}) {
    const radius = useMotionValue(0);
    const x = useMotionValue(0);
    const y = useMotionValue(0);
    const opacity = useMotionValue(0);
    const clipPath = useMotionTemplate`circle(${radius}px at ${x}px ${y}px)`;
    const timers = useRef([]);
    const finish = useRef(null);

    useEffect(() => () => finish.current?.(), []);

    const switchMode = useCallback(
        (current, next, point) => {
            if (next === current) return;
            // A flood still running ends now, in its final state.
            finish.current?.();
            const root = rootRef.current;

            if (reduced || !root || !point) {
                switchLandingMode(next);
                return;
            }

            const entering = next === 'shariah';
            const theme = document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light';
            const reach = floodRadius(point, { width: window.innerWidth, height: window.innerHeight });
            const tiles = [...root.querySelectorAll('[data-flood]')];
            const paint = (tile, mode) => {
                tile.dataset.mode = mode;
                tile.dataset.theme = theme;
            };
            const later = (ms, run) => timers.current.push(window.setTimeout(run, ms));

            root.dataset.flooding = 'true';
            onPending(next);
            rememberLandingMode(next);
            for (const tile of tiles) {
                paint(tile, current);
                later(floodDelay(tile.getBoundingClientRect(), point, reach, { entering }), () => paint(tile, next));
            }
            later(entering ? Math.round(FLOOD_MS * 0.7) : 0, () => writeDocumentMode(next));

            x.set(point.x);
            y.set(point.y);
            opacity.set(1);
            if (entering) {
                radius.set(0);
                animate(radius, reach, spring.fill).then(() => animate(opacity, 0, { duration: duration.slow, ease: ease.standard }));
            } else {
                radius.set(reach);
                animate(radius, 0, spring.fill).then(() => opacity.set(0));
            }

            const done = () => {
                timers.current.forEach((timer) => window.clearTimeout(timer));
                timers.current = [];
                writeDocumentMode(next);
                for (const tile of tiles) {
                    delete tile.dataset.mode;
                    delete tile.dataset.theme;
                }
                delete root.dataset.flooding;
                finish.current = null;
                onPending(null);
            };
            finish.current = done;
            later(FLOOD_MS + duration.slow * 1000, done);
        },
        [rootRef, reduced, onPending, radius, x, y, opacity],
    );

    return { clipPath, opacity, switchMode };
}
