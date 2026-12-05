import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import ShariahDisclaimer from './ShariahDisclaimer';
import NoteList from './NoteList';
import COPY from '../landing/copy.json';

const read = (path) => readFileSync(fileURLToPath(new URL(path, import.meta.url)), 'utf8');

/** "is rule-based ... not a formal Shariah certification": the words every disclaimer carries. */
const DISCLAIMER = /rule-based[^.]*not a formal Shariah certification/;

describe('PB-33 the Shariah disclaimer', () => {
    it('TC-33-JS01 says the check is rule-based and not a formal certification, as a note', () => {
        const html = renderToStaticMarkup(<ShariahDisclaimer />);
        expect(html).toMatch(DISCLAIMER);
        expect(html).toContain('role="note"');
    });

    // Rendering these whole pages needs every prop they take; reading the source checks the one
    // thing that matters here: each shows the disclaimer whenever the contract is Murabahah or
    // Mudarabah, and uses the shared component rather than its own wording.
    it.each([
        ['the request form', '../pages/Borrower/Campaigns/Create.jsx', /isShariahContract\(contract\) && <ShariahDisclaimer \/>/],
        ['the borrower’s campaign page', '../pages/Borrower/Campaigns/Show.jsx', /isShariahContract\(campaign\.contract_type\) && \([\s\S]{0,80}<ShariahDisclaimer \/>/],
        ['the investor’s campaign page', '../pages/Investor/Campaigns/Show.jsx', /shariah && <ShariahDisclaimer \/>/],
    ])('TC-33-JS02 %s shows it for every Shariah contract', (_, path, pattern) => {
        const source = read(path);
        expect(source).toMatch(pattern);
        expect(source).toContain("import ShariahDisclaimer from '../../../components/ShariahDisclaimer';");
        expect(source).not.toContain('SHARIAH_DISCLAIMER');
    });

    it('TC-33-JS03 Settings, the Shariah rules page and the landing page say it in their own words', () => {
        expect(read('../pages/Account/Settings.jsx')).toMatch(/rule-based and is not a formal Shariah certification/);
        expect(read('../lib/shariahRules.js')).toMatch(DISCLAIMER);
        expect(read('../pages/Admin/ShariahRules.jsx')).toContain('{RULES_COPY.disclaimer}');
        expect(COPY.contracts.disclaimer).toMatch(DISCLAIMER);
    });

    it('TC-33-JS04 the legal documents say it too', () => {
        for (const file of ['terms-1.0.md', 'risk_disclosure-1.0.md']) {
            expect(read(`../../legal/${file}`).replace(/\*\*/g, '')).toMatch(/rule-based[\s\S]{0,40}not a formal Shariah certification/);
        }
    });
});

describe('PB-27 NoteList', () => {
    const notes = [
        { id: 2, author: 'Aishath Admin', created_at: '2026-12-05T11:30:00+05:00', body: 'Second look.\nAfter the call.', tag: 'Grade C · model v1.0.0' },
        { id: 1, author: 'Ibrahim Admin', created_at: '2026-12-04T09:05:00+05:00', body: 'First look.' },
    ];

    it('TC-27-JS01 lists each note with its author, date and time, tag and text, in the order given', () => {
        const html = renderToStaticMarkup(<NoteList notes={notes} label="Reviewer notes" />);
        expect(html).toMatch(/^<ol aria-label="Reviewer notes"/);
        expect(html.match(/<li /g)).toHaveLength(2);
        expect(html.indexOf('Aishath Admin')).toBeLessThan(html.indexOf('Ibrahim Admin'));
        expect(html).toContain('dateTime="2026-12-05T11:30:00+05:00"');
        expect(html).toContain('Grade C · model v1.0.0');
        expect(html).toContain('Second look.\nAfter the call.');
        expect(html).toContain('whitespace-pre-line');
        expect(html).toContain('tabular-nums');
    });

    it('TC-27-JS02 has nothing to edit or delete, and a note without a tag shows none', () => {
        const html = renderToStaticMarkup(<NoteList notes={[notes[1]]} label="Reviewer notes" />);
        expect(html).not.toMatch(/<button|<input|<textarea/);
        expect(html).not.toContain('Grade');
    });
});
