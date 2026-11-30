import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createScorePoller, POLL_INTERVAL, POLL_TIMEOUT } from './scorePolling';

/**
 * A stand-in for router.reload: answers after `latency` ms with the next state in `states`
 * (the last one repeats), the way Inertia calls onSuccess and then onFinish.
 */
function fakeReload(states, latency = 100) {
    const calls = [];
    const cancels = [];
    const reload = vi.fn((callbacks) => {
        const state = states[Math.min(calls.length, states.length - 1)];
        calls.push(state);
        let cancelled = false;
        const token = { cancel: vi.fn(() => (cancelled = true)) };
        cancels.push(token);
        callbacks.onCancelToken(token);
        setTimeout(() => {
            if (!cancelled) callbacks.onSuccess({ props: { risk: { state } } });
            callbacks.onFinish();
        }, latency);
    });

    return { reload, calls, cancels };
}

/** PB-26: no manual refresh while a score is pending. */
describe('createScorePoller', () => {
    let hidden;

    beforeEach(() => {
        vi.useFakeTimers();
        hidden = false;
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    function poller(states, extra = {}) {
        const fake = fakeReload(states);
        const onDone = vi.fn();
        const onTimeout = vi.fn();
        const p = createScorePoller({ reload: fake.reload, isHidden: () => hidden, onDone, onTimeout, ...extra });

        return { p, fake, onDone, onTimeout };
    }

    it('TC-26-P01: checks every 3 seconds while the score is pending', () => {
        const { p, fake } = poller(['pending']);
        p.start();

        expect(fake.reload).not.toHaveBeenCalled();
        vi.advanceTimersByTime(POLL_INTERVAL);
        expect(fake.reload).toHaveBeenCalledTimes(1);
        vi.advanceTimersByTime(100 + POLL_INTERVAL);
        expect(fake.reload).toHaveBeenCalledTimes(2);
    });

    it('TC-26-P02: stops as soon as the score is in', () => {
        const { p, fake, onDone, onTimeout } = poller(['pending', 'ready']);
        p.start();

        vi.advanceTimersByTime(2 * (POLL_INTERVAL + 100));
        expect(fake.reload).toHaveBeenCalledTimes(2);
        expect(onDone).toHaveBeenCalledWith('ready');
        expect(p.running).toBe(false);

        vi.advanceTimersByTime(60000);
        expect(fake.reload).toHaveBeenCalledTimes(2);
        expect(onTimeout).not.toHaveBeenCalled();
    });

    it('TC-26-P03: stops as soon as scoring has failed', () => {
        const { p, fake, onDone } = poller(['failed']);
        p.start();

        vi.advanceTimersByTime(POLL_INTERVAL + 100);
        expect(onDone).toHaveBeenCalledWith('failed');

        vi.advanceTimersByTime(60000);
        expect(fake.reload).toHaveBeenCalledTimes(1);
    });

    it('TC-26-P04: gives up after about 2 minutes and says so once', () => {
        const { p, fake, onTimeout, onDone } = poller(['pending']);
        p.start();

        vi.advanceTimersByTime(POLL_TIMEOUT - POLL_INTERVAL);
        expect(onTimeout).not.toHaveBeenCalled();

        vi.advanceTimersByTime(10000);
        expect(onTimeout).toHaveBeenCalledTimes(1);
        expect(fake.reload).toHaveBeenCalledTimes(POLL_TIMEOUT / POLL_INTERVAL);
        expect(onDone).not.toHaveBeenCalled();

        vi.advanceTimersByTime(60000);
        expect(fake.reload).toHaveBeenCalledTimes(POLL_TIMEOUT / POLL_INTERVAL);
        expect(onTimeout).toHaveBeenCalledTimes(1);
    });

    it('TC-26-P05: waits while the tab is hidden and carries on when it is shown', () => {
        hidden = true;
        const { p, fake } = poller(['pending']);
        p.start();

        vi.advanceTimersByTime(30000);
        expect(fake.reload).not.toHaveBeenCalled();

        hidden = false;
        p.visibilityChanged();
        vi.advanceTimersByTime(POLL_INTERVAL);
        expect(fake.reload).toHaveBeenCalledTimes(1);

        // Hidden again after that answer: no more checks until it is shown.
        vi.advanceTimersByTime(100);
        hidden = true;
        p.visibilityChanged();
        vi.advanceTimersByTime(30000);
        expect(fake.reload).toHaveBeenCalledTimes(1);
    });

    it('TC-26-P06: time spent hidden does not count towards the timeout', () => {
        const { p, onTimeout } = poller(['pending']);
        p.start();

        vi.advanceTimersByTime(60000);
        hidden = true;
        p.visibilityChanged();
        vi.advanceTimersByTime(10 * 60000);
        expect(onTimeout).not.toHaveBeenCalled();

        hidden = false;
        p.visibilityChanged();
        vi.advanceTimersByTime(POLL_TIMEOUT);
        expect(onTimeout).toHaveBeenCalledTimes(1);
    });

    it('TC-26-P07: never sends a second check while one is still on its way', () => {
        const reload = vi.fn(); // never answers
        const p = createScorePoller({ reload, isHidden: () => false });
        p.start();

        vi.advanceTimersByTime(10 * POLL_INTERVAL);
        expect(reload).toHaveBeenCalledTimes(1);
    });

    it('TC-26-P08: stop() on leaving the page clears the timer and cancels a check on its way', () => {
        const { p, fake } = poller(['pending']);
        p.start();

        vi.advanceTimersByTime(POLL_INTERVAL); // a check is now on its way
        p.stop();
        expect(fake.cancels[0].cancel).toHaveBeenCalled();

        vi.advanceTimersByTime(60000);
        expect(fake.reload).toHaveBeenCalledTimes(1);
        expect(vi.getTimerCount()).toBe(0);
    });
});
