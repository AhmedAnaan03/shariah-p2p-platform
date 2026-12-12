import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import Logo from './Logo';
import { A_PATH, DOT_PATH } from './logo-paths';

const brand = (file) => readFileSync(resolve(__dirname, '../../brand', file), 'utf8');

describe('Logo', () => {
    it('TC-LOGO-J01 the mark alone is the link home, named "Amanah P2P home", with the drawing hidden', () => {
        const html = renderToStaticMarkup(<Logo className="grid size-12" />);

        expect(html).toMatch(/^<a aria-label="Amanah P2P home" [^>]*href="\/">/);
        expect(html).toContain('class="text-title-lg leading-none grid size-12"');
        expect(html).toMatch(/<svg aria-hidden="true" focusable="false"/);
        expect(html).not.toContain('Amanah P2P</');
    });

    it('TC-LOGO-J02 the "a" takes the text colour and the dot the accent, so both follow the mode and theme', () => {
        const html = renderToStaticMarkup(<Logo />);

        expect(html).toContain(`<path class="fill-ink" d="${A_PATH}"></path>`);
        expect(html).toContain(`<path class="fill-accent-strong" d="${DOT_PATH}"></path>`);
        expect(html).not.toMatch(/#[0-9a-f]{6}/i);
    });

    it('TC-LOGO-J03 the wordmark is the mark then "Amanah P2P", at the title size, larger on the auth pages', () => {
        const md = renderToStaticMarkup(<Logo wordmark />);
        const lg = renderToStaticMarkup(<Logo wordmark size="lg" />);

        expect(md).toMatch(/<\/svg> Amanah P2P<\/a>$/);
        expect(md).toMatch(/\btext-title(?!-)/);
        expect(lg).toContain('text-title-lg');
        expect(lg).toContain('aria-label="Amanah P2P home"');
    });

    it('TC-LOGO-J04 draws the same shapes as the brand files in resources/brand', () => {
        for (const file of ['logo-mark.svg', 'logo-mark-dark.svg', 'logo-mark-shariah.svg', 'logo-mark-shariah-dark.svg', 'logo-wordmark.svg']) {
            expect(brand(file)).toContain(`d="${A_PATH}"`);
            expect(brand(file)).toContain(`d="${DOT_PATH}"`);
        }
        // Outlines, not text: no file depends on Geist being installed.
        expect(brand('logo-wordmark.svg')).not.toContain('<text');
    });
});
