import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { arrowNudge, nudgeProps, spring } from '../lib/motion';
import TextLink, { LINK_VARIANTS, linkClasses } from './TextLink';

const html = (element) => renderToStaticMarkup(element);
const classesOf = (markup) => markup.match(/<a[^>]*class="([^"]*)"/)[1].split(' ');

/** REDESIGN-4: the three link variants (action, inline, back). */
describe('TextLink variants', () => {
    it('TC-R4-L01 no variant (blank): inline, ink with a 35 % underline 4 px below, solid on hover and focus', () => {
        const classes = classesOf(html(<TextLink href="/register">Create an account</TextLink>));
        expect(classes).toEqual(
            expect.arrayContaining(['text-ink', 'underline', 'decoration-1', 'decoration-ink/35', 'underline-offset-4', 'hover:decoration-ink', 'focus-visible:decoration-ink']),
        );
    });

    it('TC-R4-L02 an unknown variant (invalid) falls back to inline', () => {
        const markup = html(
            <TextLink href="/x" variant="fancy">
                Link
            </TextLink>,
        );
        expect(markup).toContain('data-variant="inline"');
        expect(classesOf(markup)).toContain('underline');
    });

    it('TC-R4-L03 action: ink, weight 500, no underline, a trailing arrow', () => {
        const markup = html(
            <TextLink variant="action" href="/investor/investments">
                View all investments
            </TextLink>,
        );
        const classes = classesOf(markup);
        expect(classes).toEqual(expect.arrayContaining(['text-ink', 'font-medium']));
        expect(classes).not.toContain('underline');
        // The words come before the arrow, and the arrow is hidden from screen readers.
        expect(markup.indexOf('View all investments')).toBeLessThan(markup.indexOf('<svg'));
        expect(markup).toMatch(/<svg[^>]*aria-hidden="true"/);
    });

    it('TC-R4-L04 back: ink-muted with a leading chevron, ink on hover and focus', () => {
        const markup = html(
            <TextLink variant="back" href="/admin/campaigns">
                Campaign review
            </TextLink>,
        );
        const classes = classesOf(markup);
        expect(classes).toEqual(expect.arrayContaining(['text-ink-muted', 'hover:text-ink', 'focus-visible:text-ink']));
        expect(classes).not.toContain('underline');
        expect(markup.indexOf('<svg')).toBeLessThan(markup.indexOf('Campaign review'));
    });

    it('TC-R4-L05 no variant removes the focus outline or uses the accent colour', () => {
        for (const variant of Object.keys(LINK_VARIANTS)) {
            expect(linkClasses(variant)).not.toMatch(/outline-none|focus:outline-0|focus-visible:outline-none/);
            expect(linkClasses(variant)).not.toMatch(/accent/);
        }
    });

    it('TC-R4-L06 external renders a plain <a> with the same look', () => {
        const markup = html(
            <TextLink external variant="action" href="/files/1">
                Open the file
            </TextLink>,
        );
        expect(markup).toMatch(/^<a[^>]*href="\/files\/1"/);
        expect(markup).toContain('data-variant="action"');
    });
});

describe('action arrow nudge', () => {
    it('TC-R4-L07 hovering slides the arrow 2 px right on spring.snappy, and back', () => {
        expect(nudgeProps(false)).toEqual({ initial: 'rest', animate: 'rest', whileHover: 'hover' });
        expect(arrowNudge.hover).toEqual({ x: 2, transition: spring.snappy });
        expect(arrowNudge.rest).toEqual({ x: 0, transition: spring.snappy });
    });

    it('TC-R4-L08 reduced motion: no hover animation at all', () => {
        expect(nudgeProps(true)).toEqual({});
    });
});
