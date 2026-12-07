import { Head } from '@inertiajs/react';
import { lazy, Suspense, useCallback, useEffect, useMemo, useRef, useState } from 'react';
import '../components/landing/landing.css';
import Hero from '../components/landing/Hero';
import LandingBackground, { useModeFlood } from '../components/landing/LandingBackground';
import { LandingContext, landingValue } from '../components/landing/LandingContext';
import LandingNav from '../components/landing/LandingNav';
import { usePlatformMode } from '../lib/mode';
import { useReducedMotion } from '../lib/motion';

// Everything below the hero is its own chunk (PB-64): prefetched when the browser is idle, and
// loaded at once when a section link is followed.
const loadBelowFold = () => import('../components/landing/BelowFold');
const BelowFold = lazy(loadBelowFold);
const LandingFooter = lazy(() => loadBelowFold().then((module) => ({ default: module.LandingFooter })));

/**
 * The public landing page at `/` (PB-64), ported from the approved Claude Design export into
 * our components. This page itself is a separate chunk (app.jsx), so it adds nothing to the app
 * bundle the portals load.
 *
 * Props from LandingController: `mode` (the first paint's mode: the visitor's choice this visit,
 * else the signed-in user's own, else Conventional), `dashboardUrl` (the signed-in user's
 * portal, or null for a guest), and `gradeBands` / `factorWeights` (the risk model's measured
 * figures from the committed reports).
 *
 * The mode lives in <html data-mode>, like everywhere else: the "Preview a mode" control (in
 * the "Two modes" section since PB-67; the hero links to it) runs the flood, writes the
 * attribute and remembers the choice in a session cookie, and the wording follows the attribute (usePlatformMode), so only the active mode's words are on the
 * page. Reduced motion is read once here and handed to every section through LandingContext:
 * each scroll-linked or pinned sequence then renders its final static layout.
 */
export default function Landing({ mode: firstMode, dashboardUrl = null, gradeBands = null, factorWeights = null }) {
    const [documentMode] = usePlatformMode(firstMode);
    // The mode just chosen, while the flood carries it across the page (null otherwise): the
    // control and the wording switch at once, before <html> does.
    const [pending, setPending] = useState(null);
    const mode = pending ?? documentMode;
    const reduced = Boolean(useReducedMotion());
    const root = useRef(null);
    const flood = useModeFlood(root, reduced, setPending);
    const value = useMemo(
        () => landingValue({ mode, reduced, dashboardUrl, gradeBands, factorWeights }),
        [mode, reduced, dashboardUrl, gradeBands, factorWeights],
    );

    const changeMode = useCallback((next, point) => flood.switchMode(mode, next, point), [flood, mode]);

    const goTo = useCallback(
        (hash) => {
            loadBelowFold().then(() =>
                whenRendered(hash, (target) => {
                    target.scrollIntoView({ behavior: reduced ? 'auto' : 'smooth', block: 'start' });
                    window.history.replaceState(window.history.state, '', hash);
                }),
            );
        },
        [reduced],
    );

    useEffect(() => {
        // Arriving with a section in the URL (/#faq): it is in the lazy chunk, so go once it renders.
        if (window.location.hash && window.location.hash !== '#top') {
            goTo(window.location.hash);
        }
        const idle = window.requestIdleCallback ?? ((callback) => window.setTimeout(callback, 200));
        const cancel = window.cancelIdleCallback ?? window.clearTimeout;
        const handle = idle(() => loadBelowFold());
        return () => cancel(handle);
    }, [goTo]);

    return (
        <LandingContext.Provider value={value}>
            <Head title={value.copy.meta.title} />
            <div ref={root} className="lp relative isolate min-h-dvh overflow-x-clip">
                <LandingBackground flood={flood} />
                <div className="relative z-1">
                    <LandingNav onSection={goTo} />
                    <main>
                        <Hero onSection={goTo} />
                        <Suspense fallback={<div className="min-h-dvh" />}>
                            <BelowFold onModeChange={changeMode} />
                        </Suspense>
                    </main>
                    <Suspense fallback={null}>
                        <LandingFooter onSection={goTo} />
                    </Suspense>
                </div>
            </div>
        </LandingContext.Provider>
    );
}

/** Call `then(element)` once `selector` is on the page (the lazy chunk may still be rendering). */
function whenRendered(selector, then, frames = 60) {
    const target = document.querySelector(selector);
    if (target) {
        then(target);
    } else if (frames > 0) {
        window.requestAnimationFrame(() => whenRendered(selector, then, frames - 1));
    }
}
