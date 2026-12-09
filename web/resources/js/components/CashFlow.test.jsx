import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { monthSlide, spring } from '../lib/motion';
import CashFlowAgenda from './CashFlowAgenda';
import CashFlowChip from './CashFlowChip';
import CashFlowGrid, { CHIPS_PER_DAY, startDay } from './CashFlowGrid';
import CashFlowItem from './CashFlowItem';
import CashFlowTable, { overdueFirst } from './CashFlowTable';
import EmptyState from './EmptyState';
import UpcomingCashFlow from './UpcomingCashFlow';

const html = (element) => renderToStaticMarkup(element);
const item = (overrides) => ({
    id: 'schedule-1',
    date: '2026-12-05',
    dateLabel: '5 Dec 2026',
    dateShort: '5 Dec',
    kind: 'payment',
    short: 'Payment',
    direction: 'out',
    amount: '1240.50',
    state: 'expected',
    stateLabel: 'Expected',
    title: 'Instalment 2',
    campaign: 'Harbour Bakery',
    note: 'If paid as scheduled.',
    url: '/borrower/campaigns/3',
    counted: true,
    ...overrides,
});
const noop = () => {};

/** PB-63: the cash flow grid, agenda, chips, item rows and the dashboard widget. */
describe('CashFlowGrid', () => {
    const items = [item(), item({ id: 'ledger-2', direction: 'in', amount: '500.00', state: 'actual', stateLabel: 'Received' }), item({ id: 'kyc', kind: 'kyc', short: 'KYC review', direction: 'none', amount: null, state: 'marker', counted: false })];
    const grid = (props = {}) => html(<CashFlowGrid month="2026-12" label="December 2026" items={items} today="2026-12-01" onOpen={noop} {...props} />);

    it('TC-LF-08 each day is a size container, so its chips follow the day\u2019s own width, not the window\u2019s', () => {
        expect(grid()).toMatch(/<button type="button"[^>]*class="@container flex h-30/);
    });

    it('TC-63-V01 is a real table: a caption and a column header per weekday', () => {
        const markup = grid();
        expect(markup).toMatch(/<table[^>]*aria-describedby=/);
        expect(markup).toContain('<caption class="sr-only">December 2026</caption>');
        expect(markup.match(/<th scope="col"/g)).toHaveLength(7);
        expect(markup).toContain('abbr="Sunday"');
    });

    it('TC-63-V02 gives every day of the month a button named by its day, items and money', () => {
        const markup = grid();
        expect(markup.match(/<button/g)).toHaveLength(31);
        expect(markup).toContain('<span class="sr-only">5 December: 3 items, MVR 500.00 in, MVR 1,240.50 out</span>');
        expect(markup).toContain('<span class="sr-only">6 December: no items</span>');
        expect(markup).not.toMatch(/<button[^>]*aria-label=/); // the name never replaces the visible day number
    });

    it('TC-63-V03 puts only one day in the Tab order: today, marked as the current date', () => {
        const markup = grid();
        expect(markup.match(/tabindex="0"/g)).toHaveLength(1);
        expect(markup).toMatch(/<button[^>]*tabindex="0"[^>]*aria-current="date"[^>]*><span class="sr-only">1 December, today: no items</);
    });

    it(`TC-63-V04 shows at most ${CHIPS_PER_DAY} chips a day, then "+n more"`, () => {
        const markup = grid();
        expect(markup).toContain('+1 more');
        expect(markup.match(/KYC review/g)).toBeNull();
    });

    it('TC-63-V05 starts the focus on today, else the first day with something, else the 1st', () => {
        expect(startDay('2026-12', items, '2026-12-01')).toBe('2026-12-01');
        expect(startDay('2026-12', items, '2026-11-26')).toBe('2026-12-05');
        expect(startDay('2027-01', [], '2026-11-26')).toBe('2027-01-01');
    });
});

describe('CashFlowChip (never colour alone)', () => {
    it('TC-63-V06 gives money an arrow, a short amount and a label', () => {
        const markup = html(<CashFlowChip item={item()} />);
        expect(markup).toContain('aria-hidden="true"');
        expect(markup.replace(/<[^>]+>/g, '')).toBe('MVR 1.2KPayment');
        expect(markup.match(/<svg/g)).toHaveLength(1);
    });

    it('TC-70-16 in a narrow day (under 9rem of its own width) keeps the arrow and figure and drops the words', () => {
        const text = html(<CashFlowChip item={item()} />).replace(/<span class="[^"]*@max-\[9rem\]:hidden"[^>]*>[^<]*<\/span>/g, '');
        expect(text.replace(/<[^>]+>/g, '')).toBe('1.2K');
        expect(text).toContain('<svg');
    });

    it('TC-LF-07 the words never shrink to nothing: at least 1.5rem, ending in an ellipsis', () => {
        expect(html(<CashFlowChip item={item()} />)).toMatch(/<span class="min-w-6 truncate @max-\[9rem\]:hidden">Payment<\/span>/);
        // A marker has no figure, so its words always show.
        expect(html(<CashFlowChip item={item({ state: 'marker', amount: null, kind: 'deadline', short: 'Funding' })} />)).toMatch(/<span class="min-w-6 truncate">Funding<\/span>/);
    });

    it('TC-63-V07 tells expected from actual by outline, not only colour', () => {
        expect(html(<CashFlowChip item={item()} />)).toContain('border-dashed');
        expect(html(<CashFlowChip item={item({ state: 'actual' })} />)).not.toContain('border-dashed');
    });

    it('TC-63-V08 adds a warning icon when overdue', () => {
        expect(html(<CashFlowChip item={item({ state: 'overdue' })} />).match(/<svg/g)).toHaveLength(2);
    });

    it('TC-63-V09 a marker with no amount (blank) shows just its icon and label', () => {
        const markup = html(<CashFlowChip item={item({ kind: 'kyc', short: 'KYC review', direction: 'none', amount: null, state: 'marker' })} />);
        expect(markup).toContain('KYC review');
        expect(markup).not.toContain('MVR');
    });
});

describe('CashFlowItem', () => {
    it('TC-63-V10 says the direction in words, links the campaign and shows the state as a badge', () => {
        const markup = html(<CashFlowItem item={item()} returnTo="/borrower" />);
        expect(markup).toContain('Money out');
        expect(markup).toContain('href="/borrower/campaigns/3?return_to=%2Fborrower"');
        expect(markup).toContain('>Harbour Bakery</a>');
        expect(markup).toContain('Expected');
        expect(markup).toContain('If paid as scheduled.');
        expect(markup).toContain('−'); // money out shows with a minus sign
    });

    it('TC-63-V11 a marker’s amount has no sign, since it isn’t counted', () => {
        const markup = html(<CashFlowItem item={item({ kind: 'funding', short: 'Funding', direction: 'none', amount: '20000.00', state: 'marker', counted: false })} />);
        expect(markup).toContain('20,000.00');
        expect(markup).not.toMatch(/[−+]/);
    });

    it('TC-63-V12 links the title itself when there is no campaign (the KYC review)', () => {
        const markup = html(<CashFlowItem item={item({ kind: 'kyc', title: 'KYC review', campaign: null, url: '/borrower/kyc', direction: 'none', amount: null, state: 'marker' })} />);
        expect(markup).toContain('>KYC review</a>');
    });
});

describe('CashFlowAgenda (phones)', () => {
    it('TC-63-V13 (ACCOUNTS-2) is a table of the items, each date a button that opens its day', () => {
        const markup = html(<CashFlowAgenda items={[item(), item({ id: 'b', date: '2026-12-09', dateShort: '9 Dec' })]} caption="December 2026" empty="Nothing in December 2026." onOpen={noop} />);
        expect(markup).toContain('<caption class="sr-only">December 2026</caption>');
        expect(markup.match(/<button/g)).toHaveLength(2);
        expect(markup).toContain('5 Dec<span class="sr-only">, open Saturday 5 December 2026</span>');
        expect(markup).not.toContain('<ul');
    });

    it('TC-63-V14 an empty month (blank) says so', () => {
        expect(html(<CashFlowAgenda items={[]} today="2026-12-01" empty="Nothing in December 2026." onOpen={noop} />)).toContain('Nothing in December 2026.');
    });
});

describe('UpcomingCashFlow (dashboards)', () => {
    it('TC-63-V15 is titled, links to the calendar and lists each item with its date', () => {
        const markup = html(<UpcomingCashFlow items={[item({ state: 'overdue', stateLabel: 'Overdue' })]} href="/borrower/cash-flow" returnTo="/borrower" />);
        expect(markup).toContain('Upcoming cash flow');
        expect(markup).toMatch(/<a[^>]*href="\/borrower\/cash-flow"[^>]*>View calendar/);
        expect(markup).toContain('<table');
        expect(markup).toContain('5 Dec');
        expect(markup).toContain('Overdue');
    });

    it('TC-63-V16 with nothing (blank) shows the empty state', () => {
        expect(html(<UpcomingCashFlow items={[]} href="/investor/cash-flow" returnTo="/investor" />)).toContain('Nothing scheduled in the next 14 days');
    });

    it('TC-65-V19 the empty state has the calendar icon and the View calendar link, once, like the other empty states', () => {
        const markup = html(<UpcomingCashFlow items={[]} href="/individual/cash-flow" returnTo="/individual" />);
        const empty = markup.slice(markup.indexOf('Nothing scheduled'));
        expect(markup).toContain(html(<EmptyState kind="calendar" compact title="x" />).match(/<svg[\s\S]*?<\/svg>/)[0]);
        expect(empty).toMatch(/<a[^>]*href="\/individual\/cash-flow"[^>]*>View calendar/);
        expect(markup.match(/View calendar/g)).toHaveLength(1);
        expect(markup).not.toContain('<table');
    });

    it('TC-65-V20 with `fill` the card is as tall as its row, content top-aligned', () => {
        const markup = html(<UpcomingCashFlow items={[]} href="/x" fill />);
        expect(markup).toMatch(/<section class="[^"]*flex h-full flex-col/);
        expect(html(<UpcomingCashFlow items={[]} href="/x" />)).not.toContain('h-full');
    });
});

describe('month change motion', () => {
    it('TC-63-V17 slides the new month in on spring.smooth from the side it comes from', () => {
        const slide = monthSlide(false);
        expect(slide.enter(1)).toEqual({ opacity: 0, x: 24 });
        expect(slide.enter(-1)).toEqual({ opacity: 0, x: -24 });
        expect(slide.center.transition).toBe(spring.smooth);
    });

    it('TC-63-V18 reduced motion: instant, with no slide', () => {
        const slide = monthSlide(true);
        expect(slide.enter).toEqual({ opacity: 1, x: 0, transition: { duration: 0 } });
        expect(slide.center.transition).toEqual({ duration: 0 });
    });
});

/** ACCOUNTS-2: Upcoming cash flow and the phone agenda as a readable table. */
describe('CashFlowTable', () => {
    const rows = [
        item({ id: 'a', date: '2026-12-09', dateShort: '9 Dec', direction: 'in', amount: '300.00', title: 'Distribution 1' }),
        item({ id: 'b', state: 'overdue', stateLabel: 'Overdue', dateShort: '28 Nov', date: '2026-11-28' }),
        item({ id: 'kyc', kind: 'kyc', title: 'KYC review', campaign: null, url: '/individual/kyc', direction: 'none', amount: null, state: 'marker', stateLabel: 'Review date', counted: false }),
    ];

    it('TC-A2-C01 has the columns date, for, status and amount', () => {
        const markup = html(<CashFlowTable items={rows} caption="Upcoming cash flow" />);
        expect([...markup.matchAll(/<th[^>]*>([^<]*)<\/th>/g)].map((m) => m[1])).toEqual(['Date', 'For', 'Status', 'Amount']);
    });

    it('TC-A2-C02 puts overdue rows first and keeps the rest in the order given', () => {
        expect(overdueFirst(rows).map((row) => row.id)).toEqual(['b', 'a', 'kyc']);
        const markup = html(<CashFlowTable items={rows} caption="Upcoming cash flow" />);
        expect(markup.indexOf('28 Nov')).toBeLessThan(markup.indexOf('9 Dec'));
    });

    it('TC-A2-C03 shows the type and the campaign as a link on one line, with the note in small muted text', () => {
        const markup = html(<CashFlowTable items={[item()]} caption="x" returnTo="/individual" />);
        expect(markup).toMatch(/Instalment 2<span aria-hidden="true" class="text-ink-muted"> · <\/span><span class="sr-only">, <\/span><a[^>]*href="\/borrower\/campaigns\/3\?return_to=%2Findividual"[^>]*>Harbour Bakery<\/a>/);
        expect(markup).toContain('<p class="text-small text-ink-muted">If paid as scheduled.</p>');
    });

    it('TC-A2-C04 signs the amount, with an arrow and words for money in or out, and never wraps it', () => {
        const markup = html(<CashFlowTable items={rows.slice(0, 2)} caption="x" />);
        expect(markup).toContain('Money in: ');
        expect(markup).toContain('Money out: ');
        expect(markup).toContain('+');
        expect(markup).toMatch(/−|-1,240.50/);
        expect(markup.match(/whitespace-nowrap/g).length).toBeGreaterThanOrEqual(6);
    });

    it('TC-A2-C05 a row with no amount (a KYC review date) shows a dash, and its title links to its page', () => {
        const markup = html(<CashFlowTable items={[rows[2]]} caption="x" />);
        expect(markup).toMatch(/<a[^>]*href="\/individual\/kyc"[^>]*>KYC review<\/a>/);
        expect(markup).toContain('—');
    });

    it('TC-A2-C06 uses compact rows, and on a narrow table drops the status column and shows the pill under the words', () => {
        const markup = html(<CashFlowTable items={[item()]} caption="x" />);
        expect(markup).toContain('min-h-(--row-compact)');
        expect(markup).toContain('hidden @min-[30rem]:table-cell');
        expect(markup).toContain('@min-[30rem]:hidden');
    });
});
