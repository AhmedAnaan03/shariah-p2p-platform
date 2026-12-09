import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import DescriptionList from './DescriptionList';

const items = [
    ['Raised', 'MVR 119,000.00', true],
    ['Target', 'MVR 190,000.00', true],
];
const columnsOf = (html) => html.match(/<dl class="grid gap-x-6 gap-y-4 ([^"]*)">/)[1];

/**
 * Until 9 Dec 2026 columns={1} drew two columns: the list had both grid-cols-2 and grid-cols-1, and
 * grid-cols-2 comes later in the stylesheet. Each column count is now one rule of its own.
 */
describe('DescriptionList columns', () => {
    it('TC-LF-01 columns={1} is one column at every width, with no grid-cols-2 left to win', () => {
        expect(columnsOf(renderToStaticMarkup(<DescriptionList items={items} columns={1} />))).toBe('grid-cols-1');
    });

    it('TC-LF-02 columns={2}, and no columns at all, are two columns at every width', () => {
        expect(columnsOf(renderToStaticMarkup(<DescriptionList items={items} columns={2} />))).toBe('grid-cols-2');
        expect(columnsOf(renderToStaticMarkup(<DescriptionList items={items} />))).toBe('grid-cols-2');
    });

    it('TC-LF-03 columns 3 and 4 are two on a phone and that many from their breakpoint; an unknown count is two', () => {
        expect(columnsOf(renderToStaticMarkup(<DescriptionList items={items} columns={3} />))).toBe('grid-cols-2 @bp-sm:grid-cols-3');
        expect(columnsOf(renderToStaticMarkup(<DescriptionList items={items} columns={4} />))).toBe('grid-cols-2 @bp-md:grid-cols-4');
        expect(columnsOf(renderToStaticMarkup(<DescriptionList items={items} columns={7} />))).toBe('grid-cols-2');
    });

    it('TC-LF-04 a wide item has the whole row until the list is 28rem wide; the others keep their column', () => {
        const html = renderToStaticMarkup(<DescriptionList items={[['Contract', 'Murabahah Shariah', false, true], ['Status', 'Live']]} />);
        expect(html).toMatch(/<div class="min-w-0 col-span-full @md:col-span-1"><dt[^>]*>Contract<\/dt>/);
        expect(html).toMatch(/<div class="min-w-0"><dt[^>]*>Status<\/dt>/);
    });
});
