import { usePage } from '@inertiajs/react';
import { AnimatePresence, motion } from 'motion/react';
import { pageVariants, useReducedMotion } from '../lib/motion';

/**
 * Page entry (2-Motion.md, pattern 2): on every Inertia visit the old page fades out over
 * duration-fast, then the new page's tiles fade and rise 8 px on spring.smooth, 30 ms apart
 * (capped at 240 ms, so a long page never drags). Only the content inside the layout animates;
 * the layout (the nav rail and the page header) stays mounted and still.
 *
 * The tiles don't need to know: this wrapper is `variants`, and Card, StatCard, CampaignCard and
 * WalletCard carry the tile variants, so Motion hands them "hidden" then "show" through every plain
 * element in between, in the order they render.
 *
 * Keyed by the URL path, so a partial reload, a poll or a form that redirects back to the same
 * page doesn't replay it. Reduced motion: every tile fades in at once over duration-fast.
 */
export default function PageTransition({ children }) {
    const { url } = usePage();
    const reduced = useReducedMotion();
    const path = url.split('?')[0];

    return (
        <AnimatePresence mode="wait">
            <motion.div key={path} variants={pageVariants(reduced)} initial="hidden" animate="show" exit="leave">
                {children}
            </motion.div>
        </AnimatePresence>
    );
}
