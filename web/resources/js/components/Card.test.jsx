import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import Card from './Card';
import StatCard from './StatCard';

/** REDESIGN-1: v2 tiles. */
describe('Card and StatCard as v2 tiles', () => {
    it.each([
        ['Card', <Card title="Your password">Body</Card>],
        ['StatCard', <StatCard label="Ready for review" value={3} />],
    ])('TC-R1-C01 %s is a borderless surface tile with shadow-card and radius-xl', (name, element) => {
        const html = renderToStaticMarkup(element);

        expect(html).toContain('rounded-xl bg-surface');
        expect(html).toContain('shadow-card');
        expect(html).not.toMatch(/class="[^"]*\bborder\b/);
    });

    it('TC-R1-C02 Card pads 20 px on phones and 28 px from 640 px', () => {
        const html = renderToStaticMarkup(<Card title="Decision" />);

        expect(html).toContain('p-5');
        expect(html).toContain('@bp-sm/shell:p-7');
    });

    it('TC-R1-C03 Card titles use the v2 title style; an h1 card (auth pages) uses title-lg', () => {
        expect(renderToStaticMarkup(<Card title="Decision" />)).toContain('<h2 class="text-title text-ink">Decision</h2>');
        expect(renderToStaticMarkup(<Card title="Sign in" titleAs="h1" />)).toContain('<h1 class="text-title-lg text-ink">Sign in</h1>');
    });

    it('TC-R1-C04 StatCard figures are tabular numerals, never monospace', () => {
        const html = renderToStaticMarkup(<StatCard label="Investors" value={1250} />);

        expect(html).toContain('tabular-nums');
        expect(html).not.toContain('font-mono');
        expect(html).toContain('1,250');
    });

    it('TC-R1-C05 StatCard puts its icon in a round sunken ground', () => {
        expect(renderToStaticMarkup(<StatCard label="Queue" value={2} icon="user-list" />)).toContain('size-8 shrink-0 place-items-center rounded-full bg-surface-sunken');
    });
});
