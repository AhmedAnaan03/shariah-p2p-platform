import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import Accordion from './Accordion';

const html = (element) => renderToStaticMarkup(element);
const count = (markup, text) => markup.split(text).length - 1;

const ITEMS = [
    { value: 'escrow', title: 'What happens to my money?', content: 'It waits in escrow.' },
    { value: 'grades', title: 'How are grades decided?', content: 'A model proposes a grade.' },
    { value: 'loss', title: 'Can I lose money?', content: 'Yes.' },
];

/** PB-64: Accordion, the landing page's FAQ. */
describe('Accordion', () => {
    it('TC-64-AC01 each question is a button inside an h3, with aria-expanded', () => {
        const markup = html(<Accordion items={ITEMS} />);
        expect(count(markup, '<h3')).toBe(3);
        expect(count(markup, '<button')).toBe(3);
        expect(count(markup, 'aria-expanded="false"')).toBe(3);
        // Nothing is open, so no question points at an answer that isn't on the page.
        expect(count(markup, 'aria-controls="')).toBe(0);
    });

    it('TC-64-AC02 the default answer is open and the others are closed', () => {
        const markup = html(<Accordion items={ITEMS} defaultValue="grades" />);
        expect(count(markup, 'aria-expanded="true"')).toBe(1);
        expect(count(markup, 'aria-expanded="false"')).toBe(2);
        expect(markup).toContain('A model proposes a grade.');
        // A closed answer is not rendered.
        expect(markup).not.toContain('It waits in escrow.');
        expect(markup).not.toContain('>Yes.<');
    });

    it('TC-64-AC03 the open question controls its answer, a region labelled by the question', () => {
        const markup = html(<Accordion items={ITEMS} defaultValue="escrow" />);
        const controls = markup.match(/aria-controls="([^"]+)"/);
        expect(controls).not.toBeNull();
        expect(markup).toContain(`id="${controls[1]}"`);
        const region = markup.match(/role="region"[^>]*aria-labelledby="([^"]+)"/) ?? markup.match(/aria-labelledby="([^"]+)"[^>]*role="region"/);
        expect(region).not.toBeNull();
        expect(markup).toContain(`id="${region[1]}"`);
    });

    it('TC-64-AC04 an unknown default (invalid) opens nothing', () => {
        const markup = html(<Accordion items={ITEMS} defaultValue="missing" />);
        expect(count(markup, 'aria-expanded="true"')).toBe(0);
    });

    it('TC-64-AC05 no items (blank) renders an empty group, not an error', () => {
        const markup = html(<Accordion items={[]} />);
        expect(markup).not.toContain('<button');
    });

    it('TC-64-AC06 headingLevel changes the heading, and the plus is hidden from screen readers', () => {
        const markup = html(<Accordion items={ITEMS.slice(0, 1)} headingLevel={2} />);
        expect(markup).toContain('<h2');
        expect(markup).not.toContain('<h3');
        expect(markup).toMatch(/aria-hidden="true"[^>]*>.*?<svg/);
    });

    it('TC-64-AC07 "multiple" can open several answers at once', () => {
        const markup = html(<Accordion type="multiple" items={ITEMS} defaultValue={['escrow', 'loss']} />);
        expect(count(markup, 'aria-expanded="true"')).toBe(2);
    });

    it('TC-64-AC08 every question keeps a visible focus ring', () => {
        expect(count(html(<Accordion items={ITEMS} />), 'focus-visible:outline-focus-ring')).toBe(3);
    });

    it('TC-64-AC09 the rows variant has no tile per item, just hairline rows, and can sit in two columns', () => {
        const markup = html(<Accordion items={ITEMS} variant="rows" columns={2} />);
        expect(markup).not.toContain('shadow-card');
        expect(count(markup, 'border-b border-line')).toBe(3);
        expect(markup).toContain('md:grid-cols-2');
        // Still one accordion with the same semantics.
        expect(count(markup, '<button')).toBe(3);
        expect(count(markup, 'aria-expanded="false"')).toBe(3);
    });

    it('TC-64-AC10 an unknown variant (invalid) falls back to tiles, one column', () => {
        const markup = html(<Accordion items={ITEMS} variant="cards" />);
        expect(count(markup, 'shadow-card')).toBe(3);
        expect(markup).not.toContain('md:grid-cols-2');
    });

    it('TC-64-AC11 the open question shows a minus and the closed ones a plus', () => {
        const markup = html(<Accordion items={ITEMS} defaultValue="grades" />);
        expect(count(markup, 'data-open-icon="minus"')).toBe(1);
        expect(count(markup, 'data-open-icon="plus"')).toBe(2);
        expect(markup).toMatch(/aria-expanded="true"[\s\S]*?data-open-icon="minus"/);
    });

    it('TC-64-AC12 an answer expands on spring.smooth and collapses with the exit timing; none under reduced motion', () => {
        const markup = html(<Accordion items={ITEMS} defaultValue="escrow" />);
        expect(markup).toContain('data-[state=open]:animate-[accordion-open_var(--duration-spring-smooth)_var(--easing-spring-smooth)]');
        expect(markup).toContain('data-[state=closed]:animate-[accordion-close_var(--duration-fast)_var(--easing-in)]');
        expect(markup).toContain('reduce-motion:animate-none');
        expect(markup).toContain('overflow-hidden');
    });
});
