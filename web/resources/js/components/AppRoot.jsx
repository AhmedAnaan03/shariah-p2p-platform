import { usePage } from '@inertiajs/react';
import { MotionConfig } from 'motion/react';
import { CSP_NONCE } from '../lib/cspNonce';
import { useEffect } from 'react';
import { MOTION_CONFIG, applyMotion, spring } from '../lib/motion';
import { applyTheme, onSystemThemeChange, resolveTheme, systemTheme } from '../lib/theme';
import ModeScope from './ModeScope';
import { ToastProvider } from './Toast';
import { TooltipProvider } from './Tooltip';

/**
 * The outermost layout of every page (set in app.jsx). Inertia keeps it mounted from page to
 * page and passes it the page props, so `mode` and `theme` are the shared props from
 * HandleInertiaRequests. It puts the app in that mode and theme and provides tooltips and toasts
 * to everything inside.
 *
 * MotionConfig (REDESIGN-3, 2-Motion.md): with Reduce motion on, every transform and layout
 * animation jumps while opacity and colour still change; spring.smooth is the default for anything
 * that doesn't name its own. PB-65: the user's setting decides (system follows the device).
 */
export default function AppRoot({ mode, theme, preferences, children }) {
    // The page URL: ModeScope re-applies the server's mode whenever it changes.
    const { url, props } = usePage();
    // PB-69: toasts belong to the signed-in user; a different user (or none) starts with none.
    const owner = props.auth?.user?.id ?? null;

    // The theme (PB-55, PB-57). The head script painted the first page; keep <html> in step when
    // the saved choice changes, and follow the device at once if its setting changes while the
    // page is open: that change is then the most recent one.
    const choice = theme?.choice ?? null;
    const systemAtChoice = theme?.systemAtChoice ?? null;
    useEffect(() => {
        applyTheme(resolveTheme({ choice, systemAtChoice }, systemTheme()));
        return onSystemThemeChange((system) => applyTheme(system));
    }, [choice, systemAtChoice]);

    // PB-65: Reduce motion (system, on, off). The server painted <html data-motion>; keep it in
    // step when the setting changes.
    const reduceMotion = preferences?.reduceMotion ?? 'system';
    useEffect(() => applyMotion(reduceMotion), [reduceMotion]);

    return (
        <MotionConfig reducedMotion={MOTION_CONFIG[reduceMotion] ?? 'user'} transition={spring.smooth} nonce={CSP_NONCE}>
            <ModeScope mode={mode} pageKey={url}>
                {/* v2: tooltips appear after a 250 ms hover. */}
                <TooltipProvider delayDuration={250}>
                    <ToastProvider owner={owner}>{children}</ToastProvider>
                </TooltipProvider>
            </ModeScope>
        </MotionConfig>
    );
}
