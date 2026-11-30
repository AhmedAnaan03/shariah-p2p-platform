import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { createScorePoller, POLL_INTERVAL, POLL_TIMEOUT } from './scorePolling';

// Stable, so a re-render after each reload doesn't restart the poller (and its timeout).
const inertiaReload = (options) => router.reload(options);

/**
 * While a request's risk score is pending, reload only the page's risk props every 3 s (an
 * Inertia partial reload) until it is scored or failed (PB-26). No websockets: the score
 * normally lands within seconds of submitting, so a short poll is enough.
 *
 * - `state`: the `risk.state` prop. Polling runs while it is `pending` and `enabled` is true
 *   (the server sets `risk.queued` when a score is actually on its way).
 * - `only`: the props to reload, e.g. `['risk', 'health']`.
 * - Pauses while the tab is hidden; stops on leaving the page.
 *
 * Returns `{ polling, timedOut }`: `timedOut` after about 2 minutes, for "Still scoring — check
 * back shortly". Clicking "Score again" (pending again) starts a fresh round.
 *
 *   const poll = useScorePolling(risk.state, { only: ['risk', 'health'], enabled: risk.queued });
 */
export default function useScorePolling(state, { only, enabled = true, interval = POLL_INTERVAL, timeout = POLL_TIMEOUT, reload = inertiaReload }) {
    const [timedOut, setTimedOut] = useState(false);
    const active = enabled && state === 'pending' && !timedOut;
    const onlyKey = only.join(',');
    const reloadRef = useRef(reload);
    reloadRef.current = reload;

    useEffect(() => {
        if (state !== 'pending') {
            setTimedOut(false);
        }
    }, [state]);

    useEffect(() => {
        if (!active) return undefined;

        const poller = createScorePoller({
            reload: (callbacks) => reloadRef.current({ only: onlyKey.split(','), ...callbacks }),
            interval,
            timeout,
            onTimeout: () => setTimedOut(true),
        });
        const onVisibility = () => poller.visibilityChanged();
        document.addEventListener('visibilitychange', onVisibility);
        poller.start();

        return () => {
            document.removeEventListener('visibilitychange', onVisibility);
            poller.stop();
        };
    }, [active, onlyKey, interval, timeout]);

    return { polling: active, timedOut: timedOut && state === 'pending' };
}
