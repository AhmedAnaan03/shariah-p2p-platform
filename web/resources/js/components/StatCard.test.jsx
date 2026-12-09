import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import StatCard, { StatGrid } from './StatCard';

/** PB-62 review: the figure scales to fit its card, and "not applicable" reads as a dash. */
describe('StatCard', () => {
    it('TC-62-Y01 is a size container whose figure scales with it', () => {
        const html = renderToStaticMarkup(<StatCard label="Amount outstanding" value="21600.00" format="money" />);

        expect(html).toContain('@container');
        expect(html).toContain('text-figure-fit');
        expect(html).toContain('text-figure-fit-code');
        expect(html).not.toContain('text-money-hero');
    });

    it('TC-62-Y02 keeps tabular figures (REDESIGN-1: Geist, not mono) and the comma formatting', () => {
        const html = renderToStaticMarkup(<StatCard label="Total financed" value="1250000.00" format="money" />);

        expect(html).toContain('tabular-nums');
        expect(html).toContain('>MVR<');
        expect(html).toContain('1,250,000.00');
    });

    it('TC-62-Y03 (ACCOUNTS-2) never breaks the figure; it scales to fit, and only "MVR" may go above it', () => {
        const html = renderToStaticMarkup(<StatCard label="Total financed" value="99999999.99" format="money" />);

        expect(html).toMatch(/flex max-w-full flex-wrap gap-x-1 items-baseline tabular-nums whitespace-nowrap/);
        expect(html).toMatch(/text-figure-fit whitespace-nowrap">99,999,999\.99/);
    });

    it('TC-40-J21 measures the space inside the padding: a linked tile’s size container is inside its link, around the figure', () => {
        const html = renderToStaticMarkup(<StatCard compact nested label="Losses" value="99999999.99" format="money" href="/admin/reports" />);

        expect(html.match(/@container(?!\/)/g)).toHaveLength(1);
        expect(html).toMatch(/<a [^>]*p-4.*<div class="@container">.*99,999,999\.99.*<\/a>/s);
    });

    it.each([null, undefined])('TC-62-Y04 shows an em dash, not 0, for %s', (value) => {
        const html = renderToStaticMarkup(<StatCard label="Payments made on time" value={value}>No payments due yet</StatCard>);

        expect(html).toContain('—');
        expect(html).not.toMatch(/>0</);
        expect(html).toContain('No payments due yet');
    });

    it('TC-62-Y05 still shows a real 0 as 0', () => {
        expect(renderToStaticMarkup(<StatCard label="Ready for review" value={0} />)).toMatch(/>0</);
    });
});

describe('StatGrid', () => {
    it('TC-3738-J01 is one per row on a phone, two across from 36rem, four across from 48rem of its own width (REDESIGN-1)', () => {
        const html = renderToStaticMarkup(
            <StatGrid>
                <StatCard label="A" value={1} />
            </StatGrid>,
        );

        expect(html).toContain('@container');
        expect(html).toContain('grid-cols-1');
        expect(html).toContain('@xl:grid-cols-2');
        expect(html).toContain('@3xl:grid-cols-4');
        expect(html).not.toMatch(/(^|\s)grid-cols-2/);
    });
});
