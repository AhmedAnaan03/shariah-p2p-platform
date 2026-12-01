import { describe, expect, it } from 'vitest';
import { DIRECTION_FILTERS, TEXT, byDay, dayLabel, itemLabel, longDate, monthDays, monthWeeks, moveDate, totals, viewParams } from './cashFlow';

const item = (overrides) => ({
    id: 'schedule-1',
    date: '2026-12-05',
    kind: 'payment',
    short: 'Payment',
    direction: 'out',
    amount: '1240.50',
    state: 'expected',
    stateLabel: 'Expected',
    title: 'Instalment 2',
    campaign: 'Harbour Bakery',
    counted: true,
    ...overrides,
});

/** PB-63: the cash flow calendar's date maths and words. */
describe('month layout', () => {
    it('TC-63-J01 lays December 2026 out as Sunday-first weeks, with empty slots around it', () => {
        const weeks = monthWeeks('2026-12');
        expect(weeks).toHaveLength(5);
        expect(weeks[0]).toEqual([null, null, '2026-12-01', '2026-12-02', '2026-12-03', '2026-12-04', '2026-12-05']); // 1 Dec 2026 is a Tuesday
        expect(weeks[4]).toEqual(['2026-12-27', '2026-12-28', '2026-12-29', '2026-12-30', '2026-12-31', null, null]);
        expect(weeks.flat().filter(Boolean)).toHaveLength(31);
    });

    it('TC-63-J02 knows February in a common year', () => {
        expect(monthDays('2027-02')).toHaveLength(28);
        expect(monthDays('2027-02').at(-1)).toBe('2027-02-28');
    });

    it.each([[''], ['2026-13'], ['december'], [null]])('TC-63-J03 gives nothing for an invalid month (%s)', (month) => {
        expect(monthWeeks(month)).toEqual([]);
        expect(monthDays(month)).toEqual([]);
    });

    it('TC-63-J04 words a date in full for the day panel', () => {
        expect(longDate('2026-12-05')).toBe('Saturday 5 December 2026');
    });
});

describe('day labels (the grid cells’ accessible names)', () => {
    it('TC-63-J05 says the day, the number of items and the money out', () => {
        expect(dayLabel('2026-12-05', [item(), item({ id: 'kyc', kind: 'kyc', direction: 'none', amount: null, state: 'marker', counted: false })])).toBe(
            '5 December: 2 items, MVR 1,240.50 out',
        );
    });

    it('TC-63-J06 gives money in and out separately, and says today', () => {
        const items = [item(), item({ id: 'ledger-9', direction: 'in', amount: '500.00', state: 'actual' })];
        expect(dayLabel('2026-12-05', items, '2026-12-05')).toBe('5 December, today: 2 items, MVR 500.00 in, MVR 1,240.50 out');
    });

    it('TC-63-J07 an empty day (blank) says so', () => {
        expect(dayLabel('2026-12-06', [])).toBe('6 December: no items');
    });

    it('TC-63-J08 a marker’s amount is never counted', () => {
        const target = item({ kind: 'funding', direction: 'none', amount: '20000.00', state: 'marker', counted: false });
        expect(dayLabel('2026-12-20', [target])).toBe('20 December: 1 item');
        expect(totals([target])).toEqual({ in: 0, out: 0 });
    });

    it('TC-63-J09 says what is overdue or awaiting a report, not by colour alone', () => {
        expect(dayLabel('2026-11-28', [item({ state: 'overdue' })])).toBe('28 November: 1 item, MVR 1,240.50 out, 1 overdue');
        expect(dayLabel('2026-11-28', [item({ state: 'awaiting', kind: 'capital_return' })])).toBe('28 November: 1 item, MVR 1,240.50 out, 1 awaiting a business report');
    });

    it('TC-63-J10 adds amounts in cents, so they never drift', () => {
        expect(totals([item({ amount: '0.10' }), item({ amount: '0.20' })])).toEqual({ in: 0, out: 30 });
    });

    it('TC-63-J11 reads one item out in full', () => {
        expect(itemLabel(item({ direction: 'in' }))).toBe('Money in, Instalment 2, Harbour Bakery: MVR 1,240.50, Expected');
    });

    it('TC-63-J12 groups items by day in the server’s order', () => {
        const days = byDay([item({ id: 'a' }), item({ id: 'b', date: '2026-12-07' }), item({ id: 'c' })]);
        expect([...days.keys()]).toEqual(['2026-12-05', '2026-12-07']);
        expect(days.get('2026-12-05').map((i) => i.id)).toEqual(['a', 'c']);
    });
});

describe('keyboard movement (roving tabindex)', () => {
    it.each([
        ['ArrowRight', '2026-12-10', '2026-12-11'],
        ['ArrowLeft', '2026-12-10', '2026-12-09'],
        ['ArrowDown', '2026-12-10', '2026-12-17'],
        ['ArrowUp', '2026-12-10', '2026-12-03'],
        ['Home', '2026-12-10', '2026-12-06'], // Thursday → Sunday
        ['End', '2026-12-10', '2026-12-12'], // Thursday → Saturday
    ])('TC-63-J13 %s from %s goes to %s', (key, from, to) => {
        expect(moveDate(from, key, '2026-12')).toBe(to);
    });

    it('TC-63-J14 never leaves the month', () => {
        expect(moveDate('2026-12-01', 'ArrowLeft', '2026-12')).toBe('2026-12-01');
        expect(moveDate('2026-12-02', 'ArrowUp', '2026-12')).toBe('2026-12-01');
        expect(moveDate('2026-12-30', 'ArrowDown', '2026-12')).toBe('2026-12-31');
        expect(moveDate('2026-12-01', 'Home', '2026-12')).toBe('2026-12-01'); // its Sunday is in November
    });

    it('TC-63-J15 ignores other keys and days outside the month (invalid)', () => {
        expect(moveDate('2026-12-10', 'Tab', '2026-12')).toBeNull();
        expect(moveDate('2026-11-30', 'ArrowRight', '2026-12')).toBeNull();
    });
});

describe('the URL', () => {
    it('TC-63-J16 leaves out the current month and "all", and keeps the rest', () => {
        expect(viewParams({ month: '2026-12', current: '2026-12', direction: 'all', kyc: null })).toEqual({});
        expect(viewParams({ month: '2027-01', current: '2026-12', direction: 'in', kyc: 'hide' })).toEqual({ month: '2027-01', direction: 'in', kyc: 'hide' });
    });
});

describe('wording', () => {
    it('TC-63-J17 never says interest, guaranteed, owed, instalment or late', () => {
        const text = [...Object.values(TEXT), ...DIRECTION_FILTERS.map((f) => f.label)].join(' ');
        expect(text).not.toMatch(/\b(interest|guarantee\w*|owed?|instalments?|late)\b/i);
        expect(TEXT.widgetEmpty).toBe('Nothing scheduled in the next 14 days');
    });
});
