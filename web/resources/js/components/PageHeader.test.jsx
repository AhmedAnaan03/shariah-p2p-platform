import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import PageHeader from './PageHeader';
import { TooltipProvider } from './Tooltip';

const user = { name: 'Aishath Rasheed', email: 'aishath@example.com', account_label: 'Individual' };
const render = (props) =>
    renderToStaticMarkup(
        <TooltipProvider>
            <PageHeader title="Marketplace" user={user} {...props} />
        </TooltipProvider>,
    );

/** REDESIGN-1: the v2 page header. */
describe('PageHeader', () => {
    it('TC-R1-H01 sets the title as the page h1 at page-title size, 32 px below 768 px', () => {
        const html = render();

        expect(html).toMatch(/<h1 class="text-page-title-compact text-ink @bp-md\/shell:text-page-title">Marketplace<\/h1>/);
    });

    it('TC-R1-H02 shows the subtitle under the title only when there is one', () => {
        expect(render({ subtitle: 'Campaigns open for pledges.' })).toContain('Campaigns open for pledges.');
        expect(render()).not.toContain('mt-1.5 max-w-prose');
    });

    it('TC-R1-H03 shows the Shariah mode switch only when it is given (investors)', () => {
        const withSwitch = render({ modeSwitch: { mode: 'conventional', change: () => {} } });

        expect(withSwitch).toContain('role="switch"');
        expect(withSwitch).toContain('Shariah mode');
        expect(render()).not.toContain('Shariah mode');
    });

    it('TC-R1-H04 shows the profile chip with the name and the uppercase account type, named as the account menu', () => {
        const html = render();

        expect(html).toContain('Aishath Rasheed');
        expect(html).toContain('Individual');
        expect(html).toContain(', account menu');
        expect(html).toContain('uppercase');
    });

    it('TC-R1-H05 keeps the notifications bell, saying when nothing is unread', () => {
        expect(render()).toContain('aria-label="Notifications, none unread"');
        expect(render({ notifications: { unread: 2, items: [] } })).toContain('aria-label="Notifications, 2 unread"');
    });

    it('TC-R1-H06 renders each chip once, reordered for phones rather than duplicated', () => {
        const html = render({ modeSwitch: { mode: 'conventional', change: () => {} } });

        expect(html.match(/role="switch"/g)).toHaveLength(1);
        expect(html.match(/Notifications, none unread/g)).toHaveLength(1);
        expect(html).toContain('order-3 min-w-0 basis-full @bp-xl/shell:order-1');
    });

    it('TC-R1-H07 keeps the title on its own row until 1280 px, where it fits beside the chips (found by the 820 px check)', () => {
        const html = render({ modeSwitch: { mode: 'conventional', change: () => {} } });

        // One row only from bp-xl: from 768 px it squeezed the title to nothing and the page
        // scrolled sideways. Between 768 and 1279 px the chips sit on the right of their own row,
        // with the avatar alone in the account chip until 1024 px.
        expect(html).toContain('@bp-xl/shell:flex-nowrap');
        expect(html).not.toContain('@bp-md/shell:flex-nowrap');
        expect(html).toContain('@bp-md/shell:ml-auto');
        expect(html).toContain('sr-only min-w-0 @bp-lg/shell:not-sr-only');
    });

    it('TC-R1-H07 has no user chip for a guest', () => {
        expect(render({ user: undefined })).not.toContain('account menu');
    });

    it('TC-R1-H08 shows the breadcrumb above the title', () => {
        const html = render({ breadcrumb: <nav aria-label="Breadcrumb">Back</nav> });

        expect(html.indexOf('Breadcrumb')).toBeLessThan(html.indexOf('<h1'));
    });
});
