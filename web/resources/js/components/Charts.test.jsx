import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import DonutChart, { DonutTooltip } from './DonutChart';
import HorizontalBarChart from './HorizontalBarChart';
import LegendLinks from './LegendLinks';
import Money from './Money';
import Table from './Table';

const slices = [
    { label: 'Murabahah', value: 6000, color: 'var(--color-chart-1)' },
    { label: 'Mudarabah', value: 4000, color: 'var(--color-chart-2)' },
];

/** PB-37: the portfolio charts. */
describe('DonutChart', () => {
    it('TC-3738-J12 renders at its size with the total in the centre', () => {
        const html = renderToStaticMarkup(<DonutChart data={slices} centerLabel="MVR 10,000.00" centerCaption="at work" />);

        expect(html).toContain('MVR 10,000.00');
        expect(html).toContain('at work');
        expect(html).toContain('width:176px');
    });
});

describe('DonutChart tooltip', () => {
    const hovered = (value) => [{ payload: { label: 'Paid on time', value, color: 'var(--color-success)' } }];

    it('TC-LF-09 a ring of counts shows a count, never money ("135 instalments", not "MVR 135.00")', () => {
        const count = (n) => `${n} ${n === 1 ? 'instalment' : 'instalments'}`;
        const html = renderToStaticMarkup(<DonutTooltip active payload={hovered(135)} format={count} />);
        expect(html).toContain('Paid on time');
        expect(html).toContain('>135 instalments<');
        expect(html).not.toContain('MVR');
        expect(renderToStaticMarkup(<DonutTooltip active payload={hovered(1)} format={count} />)).toContain('>1 instalment<');
    });

    it('TC-LF-10 without a format the value is money, as in the portfolio and contract donuts', () => {
        const html = renderToStaticMarkup(<DonutTooltip active payload={hovered(1666.68)} />);
        expect(html).toContain('>MVR<');
        expect(html).toContain('1,666.68');
    });

    it('TC-LF-11 shows nothing until a slice is hovered', () => {
        expect(renderToStaticMarkup(<DonutTooltip active={false} payload={hovered(1)} />)).toBe('');
    });
});

describe('HorizontalBarChart', () => {
    it('TC-3738-J13 renders without warnings', () => {
        expect(() => renderToStaticMarkup(<HorizontalBarChart data={[{ label: 'Grade A', value: 4000, color: 'var(--color-risk-a)' }]} />)).not.toThrow();
    });
});

/** ACCOUNTS-2: amounts never wrap, in any chart or table. */
describe('amounts on one line', () => {
    it('TC-A2-W01 the grade bars give each amount its own column after the bar, on one line', () => {
        const html = renderToStaticMarkup(<HorizontalBarChart data={[{ label: 'Grade A', value: 8000, color: 'var(--color-risk-a)' }, { label: 'Not graded', value: 0, color: 'var(--color-chart-5)' }]} />);

        expect(html).toContain('grid-cols-[max-content_minmax(0,1fr)_max-content]');
        expect(html).toMatch(/whitespace-nowrap text-ink">MVR 8,000\.00<\/span>/);
        expect(html).toMatch(/whitespace-nowrap text-ink">Not graded<\/span>/);
    });

    it('TC-A2-W02 a table keeps right-aligned and figure columns on one line', () => {
        const html = renderToStaticMarkup(
            <Table caption="x" rows={[{ id: 1, name: 'A', amount: '8000.00' }]} columns={[{ key: 'name', label: 'Name' }, { key: 'amount', label: 'Amount', align: 'right', render: (row) => <Money value={row.amount} /> }]} />,
        );
        const amountCell = html.slice(html.lastIndexOf('<td'));

        expect(amountCell).toContain('whitespace-nowrap');
        expect(html).toContain('break-words'); // the text column can still wrap
    });

    it('TC-A2-W03 Money and the donut centre never wrap', () => {
        expect(renderToStaticMarkup(<Money value="8000.00" />)).toMatch(/^<span class="[^"]*whitespace-nowrap/);
        expect(renderToStaticMarkup(<Money value="8000.00" size="fit" />)).toMatch(/^<span class="[^"]*whitespace-nowrap/);
        expect(renderToStaticMarkup(<DonutChart data={[{ label: 'A', value: 1, color: 'red' }]} centerLabel="MVR 150,000.00" centerCaption="at work" />)).toMatch(/whitespace-nowrap text-ink text-body-strong">MVR 150,000\.00/);
    });
});

describe('LegendLinks', () => {
    it('TC-3738-J14 labels each slice with its name as a link, its share and its amount', () => {
        const html = renderToStaticMarkup(
            <LegendLinks items={[{ key: 'murabahah', label: 'Murabahah', color: 'var(--color-chart-1)', percent: 60, value: '6000.00', href: '/investor/investments?contract=murabahah' }]} />,
        );

        expect(html).toContain('href="/investor/investments?contract=murabahah"');
        expect(html).toContain('Murabahah');
        expect(html).toContain('60.0%');
        expect(html).toContain('6,000.00');
    });
});
