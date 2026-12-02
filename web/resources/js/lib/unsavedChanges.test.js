import { describe, expect, it, vi } from 'vitest';
import { allowVisit, isLeavingVisit, onBeforeUnload, UNSAVED_MESSAGE } from './unsavedChanges';

const visit = (overrides = {}) => ({ method: 'get', prefetch: false, async: false, only: [], ...overrides });

/** PB-32: warn before leaving the Shariah rules page with unsaved changes. */
describe('isLeavingVisit', () => {
    it('TC-32-J09 counts a normal link (GET) as leaving', () => {
        expect(isLeavingVisit(visit())).toBe(true);
    });

    it.each([
        ['saving the form (POST)', { method: 'post' }],
        ['a prefetch', { prefetch: true }],
        ['a background request', { async: true }],
        ['a partial reload', { only: ['saved'] }],
    ])('TC-32-J10 does not count %s as leaving', (name, overrides) => {
        expect(isLeavingVisit(visit(overrides))).toBe(false);
    });
});

describe('allowVisit', () => {
    it('TC-32-J11 never asks while nothing is unsaved', () => {
        const confirm = vi.fn();
        expect(allowVisit(visit(), false, confirm)).toBe(true);
        expect(confirm).not.toHaveBeenCalled();
    });

    it('TC-32-J12 asks before leaving with unsaved changes, and stays when the user cancels', () => {
        const cancel = vi.fn(() => false);
        expect(allowVisit(visit(), true, cancel)).toBe(false);
        expect(cancel).toHaveBeenCalledWith(UNSAVED_MESSAGE);

        expect(allowVisit(visit(), true, () => true)).toBe(true);
    });

    it('TC-32-J13 lets the save itself through without asking', () => {
        const confirm = vi.fn();
        expect(allowVisit(visit({ method: 'post' }), true, confirm)).toBe(true);
        expect(confirm).not.toHaveBeenCalled();
    });
});

describe('onBeforeUnload', () => {
    it('TC-32-J14 asks the browser to confirm closing or reloading the tab', () => {
        const event = { preventDefault: vi.fn(), returnValue: undefined };
        onBeforeUnload(event);
        expect(event.preventDefault).toHaveBeenCalled();
        expect(event.returnValue).toBe('');
    });
});
