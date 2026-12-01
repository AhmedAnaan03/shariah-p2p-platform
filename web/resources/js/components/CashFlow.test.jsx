import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { monthSlide, spring } from '../lib/motion';
import CashFlowAgenda from './CashFlowAgenda';
import CashFlowChip from './CashFlowChip';
import CashFlowGrid, { CHIPS_PER_DAY, startDay } from './CashFlowGrid';
import CashFlowItem from './CashFlowItem';
import UpcomingCashFlow from './UpcomingCashFlow';

const html = (element) => renderToStaticMarkup(element);
const item = (overrides) => ({
    id: 'schedule-1',
    date: '2026-12-05',
    dateLabel: '5 Dec 2026',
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
        expect(markup).toContain('MVR 1.2K');
        expect(markup).toContain('Payment');
        expect(markup.match(/<svg/g)).toHaveLength(1);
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
    it('TC-63-V13 lists only the days with something, each a button with the day label', () => {
        const markup = html(<CashFlowAgenda items={[item(), item({ id: 'b', date: '2026-12-09' })]} today="2026-12-01" empty="Nothing in December 2026." onOpen={noop} />);
        expect(markup.match(/<button/g)).toHaveLength(2);
        expect(markup).toContain('Saturday 5 December 2026');
        expect(markup).toContain('<span class="sr-only">Saturday 5 December 2026: 1 item, MVR 1,240.50 out</span>');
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
        expect(markup).toContain('5 Dec 2026');
        expect(markup).toContain('Overdue');
    });

    it('TC-63-V16 with nothing (blank) shows the empty state', () => {
        expect(html(<UpcomingCashFlow items={[]} href="/investor/cash-flow" returnTo="/investor" />)).toContain('Nothing scheduled in the next 14 days');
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
