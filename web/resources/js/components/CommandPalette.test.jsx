import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', async (original) => ({ ...(await original()), router: { visit: () => {} } }));

const { default: SearchPill } = await import('./SearchPill');
const { Option } = await import('./CommandPalette');

// PB-71: the search pill and a palette result, as rendered.

describe('the search pill', () => {
    it('TC-71-J19 holds the icon, “Search” and the keyboard hint in a <kbd>, and is named “Search”', () => {
        const html = renderToStaticMarkup(<SearchPill onClick={() => {}} />);
        expect(html).toMatch(/^<button type="button" aria-haspopup="dialog" aria-expanded="false" aria-keyshortcuts="Control\+K"/);
        expect(html).not.toContain('aria-label'); // its name is its visible word, never a different label
        expect(html).toMatch(/<kbd aria-hidden="true"[^>]*>Ctrl K<\/kbd>/);
        expect(html).toContain('>Search</span>');
    });

    it('TC-71-J20 below 768 px it is the icon alone: the word and the hint only show from the md width', () => {
        const html = renderToStaticMarkup(<SearchPill onClick={() => {}} />);
        expect(html).toMatch(/<span class="sr-only [^"]*@bp-md\/shell:not-sr-only">Search<\/span>/);
        expect(html).toMatch(/<kbd aria-hidden="true" class="hidden [^"]*@bp-md\/shell:inline">/);
        expect(html).toContain('min-w-14'); // still a 56 px tile, like the bell
    });
});

describe('a palette result', () => {
    const option = { id: 'palette-records-0', kind: 'result', ref: 'PLG-4M8N2P', type: 'Pledge', title: 'Pledge to Reef Fresh', detail: '2026-12-01', status: 'held', status_label: null, amount: '1500.00', url: '/investor/campaigns/4' };

    it('TC-71-J21 is an option with its reference, label, status and amount, selected or not', () => {
        const html = renderToStaticMarkup(<Option option={option} selected onChoose={() => {}} onHover={() => {}} />);
        expect(html).toMatch(/^<div id="palette-records-0" role="option" aria-selected="true"/);
        expect(html).toContain('PLG-4M8N2P');
        expect(html).toContain('Pledge to Reef Fresh');
        expect(html).toContain('Held in escrow');
        expect(html).toContain('1,500.00');
        expect(renderToStaticMarkup(<Option option={option} selected={false} onChoose={() => {}} onHover={() => {}} />)).toContain('aria-selected="false"');
    });

    it('TC-71-J22 a schedule row uses its schedule’s own words for its status', () => {
        const row = { ...option, ref: 'INS-4M8N2P', type: 'Schedule row', title: 'Planned capital return 1 of Reef boat repairs', status: 'pending', status_label: 'Planned date passed, awaiting business report' };
        const html = renderToStaticMarkup(<Option option={row} selected={false} onChoose={() => {}} onHover={() => {}} />);
        expect(html).toContain('Planned date passed, awaiting business report');
        expect(html).not.toMatch(/instalment|late|owed/i);
    });
});
