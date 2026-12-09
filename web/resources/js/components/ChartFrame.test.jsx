import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import ChartFrame from './ChartFrame';

/** PB-34: every chart has a visible title, a takeaway, a legend and "View as table". */
describe('ChartFrame', () => {
    const frame = (
        <ChartFrame title="Capital and markup by month" takeaway="MVR 11,000.00 over 3 months." legend={[{ label: 'Capital', color: 'var(--color-chart-1)' }]} table={{ columns: ['Month', 'Capital'], rows: [['Dec 2026', 'MVR 3,333.33']] }}>
            <svg />
        </ChartFrame>
    );

    it('names the chart by its title and describes it by its takeaway', () => {
        const html = renderToStaticMarkup(frame);
        expect(html).toMatch(/<figure aria-labelledby="[^"]+"/);
        expect(html).toContain('Capital and markup by month');
        expect(html).toContain('role="img" aria-label="MVR 11,000.00 over 3 months."');
    });

    it('has a legend with theme colours and a View as table button', () => {
        const html = renderToStaticMarkup(frame);
        expect(html).toContain('aria-label="Legend"');
        expect(html).toContain('background-color:var(--color-chart-1)');
        expect(html).toContain('View as table');
        expect(html).toContain('aria-pressed="false"');
    });

    it('TC-40-J22 keeps View as table on the title’s line, at its end, with the takeaway on a line of its own', () => {
        const html = renderToStaticMarkup(frame);
        expect(html).toMatch(/<h3 [^>]*class="[^"]*@3xs:col-span-1/);
        expect(html).toMatch(/<p class="col-span-2[^"]*">MVR 11,000\.00 over 3 months\./);
        expect(html).toMatch(/@3xs:col-start-2 @3xs:row-start-1[^"]*"><button/);
    });
});
