import { router } from '@inertiajs/react';
import { useEffect } from 'react';

/**
 * Warn before leaving a page with unsaved changes (PB-32, the Shariah rules form).
 *
 * Two ways to leave are covered:
 * - closing the tab, reloading or typing a new address: the browser's own "Leave site?" prompt,
 *   asked for through the `beforeunload` event (browsers show their own wording, not ours);
 * - an Inertia link inside the app (the nav rail, a breadcrumb): `window.confirm` with our
 *   message, through Inertia's cancellable `before` event.
 *
 * Saving the form (a POST), a partial reload (`only`), a background (`async`) request and a
 * prefetch are not leaving the page, so they are never interrupted.
 */
export const UNSAVED_MESSAGE = 'You have unsaved changes. Leave this page and lose them?';

/** Whether this Inertia visit takes the user to another page. */
export function isLeavingVisit(visit) {
    return String(visit.method).toLowerCase() === 'get' && !visit.prefetch && !visit.async && (visit.only ?? []).length === 0;
}

/**
 * Whether to let the visit go ahead: always while nothing is unsaved or the visit doesn't leave
 * the page, otherwise only if the user confirms.
 */
export function allowVisit(visit, dirty, confirm, message = UNSAVED_MESSAGE) {
    if (!dirty || !isLeavingVisit(visit)) {
        return true;
    }
    return confirm(message);
}

/** The `beforeunload` handler: asks the browser to confirm leaving. */
export function onBeforeUnload(event) {
    event.preventDefault();
    // Older browsers only prompt when returnValue is set.
    event.returnValue = '';
}

export function useUnsavedChangesWarning(dirty, message = UNSAVED_MESSAGE) {
    useEffect(() => {
        if (!dirty) {
            return undefined;
        }

        window.addEventListener('beforeunload', onBeforeUnload);
        const stopListening = router.on('before', (event) => {
            if (!allowVisit(event.detail.visit, dirty, (text) => window.confirm(text), message)) {
                event.preventDefault();
                return false;
            }
            return true;
        });

        return () => {
            window.removeEventListener('beforeunload', onBeforeUnload);
            stopListening();
        };
    }, [dirty, message]);
}
