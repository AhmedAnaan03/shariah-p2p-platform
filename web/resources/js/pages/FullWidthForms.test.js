import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const root = fileURLToPath(new URL('.', import.meta.url));

function pages(dir) {
    return readdirSync(dir).flatMap((name) => {
        const path = join(dir, name);
        if (statSync(path).isDirectory()) return pages(path);
        return name.endsWith('.jsx') && !name.includes('.test.') ? [path] : [];
    });
}

// The design preview page is a developer tool, not a portal page.
const PORTAL_PAGES = pages(root).filter((path) => !relative(root, path).startsWith('Dev/'));

// A width cap on a whole card, form or page (max-w-sm … max-w-7xl). max-w-prose on a paragraph
// keeps lines readable and max-w-xs sizes one short input, so both are allowed.
const NARROW = /max-w-(sm|md|lg|xl|[2-7]xl)\b/;

/**
 * ACCOUNTS-2: forms and the "side is off" screens use the full content width, like other pages,
 * with fields in two columns on desktop and one on phones. No portal page caps a card or form to
 * a narrow column on the left.
 */
describe('full-width forms', () => {
    it.each(PORTAL_PAGES.map((path) => [relative(root, path), path]))('TC-A2-F01 %s caps no card or form to a narrow width', (_, path) => {
        expect(readFileSync(path, 'utf8')).not.toMatch(NARROW);
    });

    it.each([
        ['Individual/StartInvesting.jsx', '@bp-lg/shell:grid-cols-[2fr_1fr]'],
        ['Individual/ApplyForFinancing.jsx', '@bp-lg/shell:grid-cols-2'],
    ])('TC-A2-F02 %s lays its fields or panels in two columns on desktop and one on phones', (page, grid) => {
        const source = readFileSync(join(root, page), 'utf8');
        expect(source).toContain(grid);
        expect(source).toContain('grid ');
    });

    it('TC-65-F03 Settings lays its fields out with the shared FormGrid (two columns on desktop, one on phones)', () => {
        const settings = readFileSync(join(root, 'Account/Settings.jsx'), 'utf8');
        const formGrid = readFileSync(join(root, '../components/FormGrid.jsx'), 'utf8');
        expect(settings).toContain('<FormGrid>');
        expect(formGrid).toContain("'grid gap-5 @bp-sm/shell:grid-cols-2'");
    });
});
