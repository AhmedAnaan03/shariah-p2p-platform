/**
 * Checking back for a risk score that is still being worked out (PB-25 / PB-26), so nobody has
 * to refresh the page. Plain JS with no React or Inertia in it, so the timing can be tested with
 * fake timers; useScorePolling wires it to a page.
 *
 * - Every `interval` (3 s) it asks for the page's risk props again with `reload`, one request
 *   at a time: the next wait only starts once the last answer is back.
 * - It stops for good as soon as an answer says the score is no longer pending (scored or
 *   failed), and calls `onDone(state)`.
 * - After `timeout` (about 2 minutes) of checking it gives up and calls `onTimeout`, so the page
 *   can say "Still scoring — check back shortly".
 * - While the tab is hidden it waits. Time spent hidden doesn't count towards the timeout,
 *   because only the checks themselves are counted.
 * - `stop()` clears the timer and cancels a request still on its way (leaving the page).
 *
 *   const poller = createScorePoller({ reload: (callbacks) => router.reload({ only: ['risk'], ...callbacks }) });
 *   poller.start();
 */
export const POLL_INTERVAL = 3000;
export const POLL_TIMEOUT = 120000;

const pendingState = (page) => page?.props?.risk?.state;

export function createScorePoller({ reload, interval = POLL_INTERVAL, timeout = POLL_TIMEOUT, isHidden = () => typeof document !== 'undefined' && document.hidden, stateOf = pendingState, onDone, onTimeout }) {
    const maxChecks = Math.max(1, Math.round(timeout / interval));
    let timer = null;
    let checks = 0;
    let running = false;
    let inFlight = false;
    let cancelToken = null;

    function clear() {
        clearTimeout(timer);
        timer = null;
    }

    function schedule() {
        clear();
        if (running && !inFlight && !isHidden()) {
            timer = setTimeout(check, interval);
        }
    }

    function finish(callback, value) {
        stop();
        callback?.(value);
    }

    function check() {
        timer = null;
        if (!running) return;
        if (checks >= maxChecks) {
            finish(onTimeout);
            return;
        }
        checks += 1;
        inFlight = true;
        reload({
            onCancelToken: (token) => {
                cancelToken = token;
            },
            onSuccess: (page) => {
                const state = stateOf(page);
                cancelToken = null; // answered: nothing left to cancel
                if (state !== undefined && state !== 'pending') {
                    finish(onDone, state);
                }
            },
            onFinish: () => {
                inFlight = false;
                cancelToken = null;
                schedule();
            },
        });
    }

    function start() {
        running = true;
        schedule();
    }

    function stop() {
        running = false;
        clear();
        cancelToken?.cancel();
        cancelToken = null;
    }

    /** Call on `visibilitychange`: hidden pauses, visible carries on where it left off. */
    function visibilityChanged() {
        if (isHidden()) {
            clear();
        } else {
            schedule();
        }
    }

    return {
        start,
        stop,
        visibilityChanged,
        get checks() {
            return checks;
        },
        get running() {
            return running;
        },
    };
}
