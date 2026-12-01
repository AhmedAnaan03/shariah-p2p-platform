/**
 * The cash flow calendar's words and date maths (PB-63). The server (App\Support\CashFlow\
 * CashFlowCalendar) works out every item, amount and label; these helpers only lay the month out
 * as weeks, group the items by day, word each day for screen readers and move the keyboard focus.
 *
 * Plain functions with no React, so they are unit-tested on their own (cashFlow.test.js). No
 * sentence here says interest, guaranteed, owed, instalment or late, so every one suits both
 * modes and every contract.
 */
import { formatMoney, toNumber } from './format';

export const TEXT = {
    title: 'Cash flow calendar',
    widgetTitle: 'Upcoming cash flow',
    widgetEmpty: 'Nothing scheduled in the next 14 days',
    viewCalendar: 'View calendar',
    kycSwitch: 'Show KYC review',
    keys: 'Use the arrow keys to move between days, and Enter to open one.',
    expectedNote: 'Expected amounts are shown if paid as scheduled.',
};

/** The In / Out / All filter (Tabs, segmented). `value` is the URL's `direction`, empty for all. */
export const DIRECTION_FILTERS = [
    { value: 'all', label: 'All' },
    { value: 'in', label: 'Money in' },
    { value: 'out', label: 'Money out' },
];

/** Never colour alone: each direction has an arrow and a word. */
export const DIRECTIONS = {
    in: { icon: 'arrow-down', word: 'In' },
    out: { icon: 'arrow-up', word: 'Out' },
};

/** A marker's icon by kind (it has no direction). */
export const MARKER_ICONS = {
    funding: 'hand-coins',
    report: 'clipboard-text',
    kyc: 'identification-card',
};

/** Each state's Badge tone and icon. The words come from the server (stateLabel). */
export const STATES = {
    actual: { tone: 'success', icon: 'check' },
    expected: { tone: 'neutral', icon: 'calendar-blank' },
    overdue: { tone: 'danger', icon: 'warning' },
    awaiting: { tone: 'info', icon: 'hourglass' },
    review: { tone: 'info', icon: 'clipboard-text' },
    marker: { tone: 'neutral', icon: 'calendar-blank' },
};

/** Weeks start on Sunday, as the Maldives working week does. */
export const WEEKDAYS = [
    ['Sun', 'Sunday'],
    ['Mon', 'Monday'],
    ['Tue', 'Tuesday'],
    ['Wed', 'Wednesday'],
    ['Thu', 'Thursday'],
    ['Fri', 'Friday'],
    ['Sat', 'Saturday'],
];

const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

const pad = (n) => String(n).padStart(2, '0');

/** "2026-12" → [2026, 11] (month from 0), or null. */
export function parseMonth(month) {
    const match = typeof month === 'string' && month.match(/^(\d{4})-(0[1-9]|1[0-2])$/);
    return match ? [Number(match[1]), Number(match[2]) - 1] : null;
}

/** The days of a month as "YYYY-MM-DD", in order. */
export function monthDays(month) {
    const parsed = parseMonth(month);
    if (!parsed) return [];
    const [year, index] = parsed;
    const count = new Date(year, index + 1, 0).getDate();
    return Array.from({ length: count }, (_, i) => `${year}-${pad(index + 1)}-${pad(i + 1)}`);
}

/**
 * The month as weeks of seven, Sunday first: each slot a "YYYY-MM-DD" in the month, or null for
 * a day of the month before or after (shown as an empty cell).
 */
export function monthWeeks(month) {
    const days = monthDays(month);
    if (days.length === 0) return [];
    const [year, index] = parseMonth(month);
    const slots = [...Array(new Date(year, index, 1).getDay()).fill(null), ...days];
    while (slots.length % 7 !== 0) slots.push(null);
    return Array.from({ length: slots.length / 7 }, (_, w) => slots.slice(w * 7, w * 7 + 7));
}

/** "2026-12-05" → "5 December". */
export function dayMonth(date) {
    const [, m, d] = date.split('-').map(Number);
    return `${d} ${MONTHS[m - 1]}`;
}

/** "2026-12-05" → "Saturday 5 December 2026", for the day panel's heading. */
export function longDate(date) {
    const [y, m, d] = date.split('-').map(Number);
    return `${WEEKDAYS[new Date(y, m - 1, d).getDay()][1]} ${d} ${MONTHS[m - 1]} ${y}`;
}

/** The day of the month, "5". */
export function dayNumber(date) {
    return String(Number(date.slice(8)));
}

/** The items grouped by day, in the server's order. */
export function byDay(items) {
    const days = new Map();
    for (const item of items ?? []) {
        if (!days.has(item.date)) days.set(item.date, []);
        days.get(item.date).push(item);
    }
    return days;
}

/** Money in and out for a list of items, counted ones only (markers aren't), in cents. */
export function totals(items) {
    const sum = { in: 0, out: 0 };
    for (const item of items ?? []) {
        if (item.counted && sum[item.direction] !== undefined) {
            sum[item.direction] += Math.round((toNumber(item.amount) ?? 0) * 100);
        }
    }
    return sum;
}

/**
 * A day cell's accessible name: "5 December: 2 items, MVR 1,240.50 out". Today says so, and a
 * day with markers only still counts them as items. `long` starts it with the full date the
 * phone agenda shows ("Saturday 5 December 2026"), so the visible words are part of the name
 * (WCAG 2.5.3).
 */
export function dayLabel(date, items = [], today = null, { long = false } = {}) {
    const name = `${long ? longDate(date) : dayMonth(date)}${date === today ? ', today' : ''}`;
    if (items.length === 0) return `${name}: no items`;
    const sum = totals(items);
    const overdue = items.filter((item) => item.state === 'overdue').length;
    const awaiting = items.filter((item) => item.state === 'awaiting').length;
    const parts = [
        items.length === 1 ? '1 item' : `${items.length} items`,
        sum.in > 0 && `${formatMoney(sum.in / 100)} in`,
        sum.out > 0 && `${formatMoney(sum.out / 100)} out`,
        overdue > 0 && `${overdue} overdue`,
        awaiting > 0 && `${awaiting} awaiting a business report`,
    ].filter(Boolean);
    return `${name}: ${parts.join(', ')}`;
}

/** One item read out in full: "Money in, Distribution, Instalment 2, Harbour Bakery: MVR 400.00, Expected". */
export function itemLabel(item) {
    const direction = DIRECTIONS[item.direction] ? `Money ${item.direction}` : null;
    const what = [direction, item.title, item.campaign].filter(Boolean).join(', ');
    return `${what}${item.amount ? `: ${formatMoney(item.amount)}` : ''}, ${item.stateLabel}`;
}

/**
 * Where the focus goes from `date` on a key press inside the grid (roving tabindex): a day left or
 * right, a week up or down, the start or end of the week with Home and End. It never leaves the
 * month (the Previous and Next buttons do that). Null for a key the grid doesn't use.
 */
export function moveDate(date, key, month) {
    const days = monthDays(month);
    const at = days.indexOf(date);
    if (at === -1) return null;
    const [y, m, d] = date.split('-').map(Number);
    const weekday = new Date(y, m - 1, d).getDay();
    const step = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7, Home: -weekday, End: 6 - weekday }[key];
    if (step === undefined) return null;
    return days[Math.min(days.length - 1, Math.max(0, at + step))];
}

/** The URL's query for a view: the month unless it is the current one, and the filters that are set. */
export function viewParams({ month, current, direction, kyc }) {
    return Object.fromEntries(
        Object.entries({ month: month === current ? null : month, direction: direction === 'all' ? null : direction, kyc }).filter(([, v]) => v),
    );
}
