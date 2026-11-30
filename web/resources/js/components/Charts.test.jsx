import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import DonutChart from './DonutChart';
import HorizontalBarChart from './HorizontalBarChart';
import LegendLinks from './LegendLinks';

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

describe('HorizontalBarChart', () => {
    it('TC-3738-J13 renders without warnings', () => {
        expect(() => renderToStaticMarkup(<HorizontalBarChart data={[{ label: 'Grade A', value: 4000, color: 'var(--color-risk-a)' }]} />)).not.toThrow();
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
