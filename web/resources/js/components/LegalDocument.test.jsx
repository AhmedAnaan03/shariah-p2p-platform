import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import LegalDocument, { activeSectionFor } from './LegalDocument';

const documents = [
    { slug: 'terms', title: 'Terms of Use', url: '/terms', description: 'How the platform works, and what you agree to' },
    { slug: 'privacy', title: 'Privacy Policy', url: '/privacy', description: 'What we collect, who sees it and how long we keep it' },
    { slug: 'risk_disclosure', title: 'Risk Disclosure', url: '/risk-disclosure', description: 'What could go wrong when you invest' },
];
const privacy = {
    slug: 'privacy',
    title: 'Privacy Policy',
    notice: { title: 'Amanah P2P is an academic prototype.', body: 'It has not been reviewed by a lawyer.' },
    glance: ['We do not sell your data.', 'Investors never see your personal details.', 'Your documents are encrypted.', 'An administrator makes every decision.'],
    sections: [
        { id: 'what-we-collect', title: 'What we collect', html: '<p>Your name.</p><ul><li>One</li><li>Two</li></ul>' },
        { id: 'cookies', title: 'Cookies', html: '<table><thead><tr><th>Cookie</th></tr></thead><tbody><tr><td><code>landing_mode</code></td></tr></tbody></table>' },
    ],
    contents: [
        { id: 'what-we-collect', title: 'What we collect' },
        { id: 'cookies', title: 'Cookies' },
    ],
};
const render = (document = privacy) => renderToStaticMarkup(<LegalDocument document={document} documents={documents} />);

describe('LegalDocument (PB-65 review, item 4)', () => {
    it('TC-65-JS-L01 the prototype notice is an info Alert at the top, before the summary and the text', () => {
        const html = render();
        expect(html).toContain('Amanah P2P is an academic prototype.');
        expect(html.indexOf('academic prototype')).toBeLessThan(html.indexOf('At a glance'));
        expect(html.indexOf('At a glance')).toBeLessThan(html.indexOf('id="what-we-collect"'));
    });

    it('TC-65-JS-L02 "At a glance" lists every summary point, and is left out when a document has none', () => {
        const html = render();
        for (const point of privacy.glance) expect(html).toContain(point);
        expect(render({ ...privacy, glance: [] })).not.toContain('At a glance');
    });

    it('TC-65-JS-L03 each section heading has an anchor link, with a divider between sections', () => {
        const html = render();
        expect(html).toContain('href="#what-we-collect" aria-label="Link to this section: What we collect"');
        expect(html).toContain('href="#cookies" aria-label="Link to this section: Cookies"');
        expect(html).toMatch(/<section[^>]*aria-labelledby="cookies"[^>]*class="[^"]*border-t border-line pt-12/);
        expect(html).toMatch(/<h2 id="what-we-collect" class="[^"]*mb-3[^"]*text-title/);
    });

    it('TC-65-JS-L04 the text is body-lg at a reading width, with 16 px between paragraphs and 8 px between list items', () => {
        const html = render();
        expect(html).toContain('max-w-prose text-body-lg text-ink');
        expect(html).toContain('[&amp;_p+*]:mt-4');
        expect(html).toContain('[&amp;_li+li]:mt-2');
    });

    it('TC-65-JS-L05 the table of contents is plain muted links with no underline, the section being read marked', () => {
        const html = render();
        const link = html.match(/<a href="#what-we-collect" aria-current="location" class="([^"]+)"/);
        expect(link).not.toBeNull();
        expect(link[1]).toContain('border-accent text-ink');
        expect(link[1]).not.toContain('underline');
        const other = html.match(/<a href="#cookies" class="([^"]+)"/)[1];
        expect(other).toContain('border-transparent text-ink-muted');
        expect(other).toContain('hover:text-ink');
    });

    it('TC-65-JS-L06 a sticky contents card on desktop, a collapsible "On this page" on phones', () => {
        const html = render();
        expect(html).toContain('@bp-lg/shell:sticky');
        expect(html).toMatch(/<nav aria-label="On this page" class="print:hidden @bp-lg\/shell:hidden">/);
        expect(html).toContain('aria-expanded="false"');
    });

    it('TC-65-JS-L07 other documents are rows with a description and an arrow; the current one says "You’re reading this" and is not a link', () => {
        const html = render();
        expect(html).toContain('Other documents');
        expect(html).toContain('href="/terms"');
        expect(html).toContain('How the platform works, and what you agree to');
        expect(html).toContain('href="/risk-disclosure"');
        expect(html).not.toContain('href="/privacy"');
        expect(html).toContain('You’re reading this');
        expect(html).toContain('aria-current="page"');
    });

    it('TC-65-JS-L08 "Back to top" at the end, and the navigation is hidden when printed', () => {
        const html = render();
        expect(html).toContain('href="#top"');
        expect(html).toContain('Back to top');
        expect(html).toMatch(/<aside class="hidden print:hidden/);
    });

    it.each([
        ['TC-65-JS-L09 nothing scrolled past yet: the first section', [['a', 500], ['b', 900]], 'a'],
        ['TC-65-JS-L10 the second heading passed the top third', [['a', -400], ['b', 120], ['c', 900]], 'b'],
        ['TC-65-JS-L11 scrolled to the end: the last section', [['a', -1400], ['b', -600], ['c', 10]], 'c'],
    ])('%s', (_, tops, expected) => {
        expect(activeSectionFor(tops, 300)).toBe(expected);
    });
});
