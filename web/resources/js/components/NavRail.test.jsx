import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import NavRail from './NavRail';
import { navigationFor } from './navigation';
import { TooltipProvider } from './Tooltip';

const render = (role, url, options = {}, props = {}) => {
    const navigation = navigationFor(role, url, options);
    return renderToStaticMarkup(
        <TooltipProvider>
            <NavRail portal={navigation.portal} groups={navigation.groups} {...props} />
        </TooltipProvider>,
    );
};
const hrefs = (html) => [...html.matchAll(/href="([^"]+)"/g)].map((m) => m[1]).filter((href) => href !== '/');

/** REDESIGN-1: the v2 nav rail and phone bottom bar. */
describe('NavRail', () => {
    // ACCOUNTS-1: each portal's rail links only to what that account type can use. An
    // Individual's has both sides' pages (/investor/... and /borrower/campaigns) and its own.
    it.each([
        ['borrower', '/borrower', ['/borrower', '/borrower/campaigns', '/borrower/wallet', '/borrower/cash-flow', '/borrower/onboarding'], ['/borrower']],
        [
            'individual',
            '/individual',
            ['/individual', '/investor/campaigns', '/investor/investments', '/borrower/campaigns', '/individual/wallet', '/individual/cash-flow', '/individual/onboarding'],
            ['/individual', '/investor', '/borrower/campaigns'],
        ],
        [
            'admin',
            '/admin',
            [
                '/admin',
                '/admin/verifications',
                '/admin/kyc-updates',
                '/admin/campaigns',
                '/admin/reports',
                '/admin/payments',
                '/admin/shariah-rules',
                '/admin/users',
                '/admin/audit-log',
            ],
            ['/admin'],
        ],
    ])('TC-R1-N01 gives the %s portal only its own links', (portal, url, expected, prefixes) => {
        const links = [...new Set(hrefs(render(portal, url)))];

        expect(links.sort()).toEqual([...expected].sort());
        expect(links.every((href) => prefixes.some((prefix) => href.startsWith(prefix)))).toBe(true);
    });

    it('TC-R1-N02 marks only the current page aria-current, in the rail and in the bar', () => {
        const html = render('individual', '/individual/wallet');

        expect(html.match(/aria-current="page"/g)).toHaveLength(2);
        const wallet = [...html.matchAll(/<a [^>]*>/g)].map((m) => m[0]).filter((tag) => tag.includes('href="/individual/wallet"'));
        expect(wallet).toHaveLength(2);
        expect(wallet.every((tag) => tag.includes('aria-current="page"') && tag.includes('aria-label="Wallet"'))).toBe(true);
    });

    it('TC-R1-N03 renders the rail from 768 px and the bar below it (auto layout)', () => {
        const html = render('borrower', '/borrower');

        expect(html).toContain('nav-rail-width'); // PB-65: 88 px collapsed, 240 px expanded (app.css)
        expect(html).toContain('hidden @bp-md/shell:flex');
        expect(html).toContain('fixed inset-x-3 bottom-3');
        expect(html).toContain('@bp-md/shell:hidden');
    });

    it('TC-R1-N04 gives each link the full label as its name, and a short visible label in the bar', () => {
        const html = render('borrower', '/borrower');

        expect(html).toContain('aria-label="Financing requests"');
        expect(html).toContain('>Financing</span>');
        expect(html).not.toContain('>Financing requests</span>');
    });

    it('TC-R1-N05 (PB-40) keeps the admin bar to Overview and the four review queues; the rest are rail-only', () => {
        const bar = render('admin', '/admin', {}, { layout: 'bar' });

        expect(hrefs(bar)).toEqual(['/admin', '/admin/verifications', '/admin/kyc-updates', '/admin/campaigns', '/admin/reports']);
        expect(bar).not.toContain('/admin/demo');
    });

    it('TC-40-N01 groups the expanded admin rail under Review, Oversight and Platform, with Overview on top', () => {
        const html = render('admin', '/admin', {}, { layout: 'rail', expanded: true });
        const order = [...html.matchAll(/<p [^>]*>(Review|Oversight|Platform)<\/p>|aria-label="([^"]+)" (?:aria-current|class)/g)]
            .map((m) => m[1] ?? m[2])
            .filter((name) => !name.endsWith(' home') && !name.endsWith('sidebar'));

        expect(order).toEqual([
            'Overview',
            'Review',
            'Verifications',
            'KYC updates',
            'Campaigns',
            'Business reports',
            'Oversight',
            'Payments',
            'Users',
            'Audit log',
            'Platform',
            'Shariah rules',
        ]);
    });

    it('TC-40-N02 collapsed, the admin rail shows icons only: no headings or visible labels', () => {
        const html = render('admin', '/admin', {}, { layout: 'rail' });

        expect(html).not.toMatch(/>(Review|Oversight|Platform)</);
        expect(html).not.toContain('>Verifications</span>');
        expect(html).toContain('aria-label="Verifications"');
    });

    it('TC-40-N03 is a three-part column: logo, a scrolling middle with the items, and a pinned footer', () => {
        const html = render('admin', '/admin', {}, { layout: 'rail', footer: <button type="button">Theme</button>, onToggle: () => {} });
        const logo = html.indexOf(' home"');
        const middle = html.indexOf('scroll-fade');
        const footer = html.indexOf('>Theme</button>');

        expect(logo).toBeGreaterThan(-1);
        expect(middle).toBeGreaterThan(logo);
        expect(html.slice(middle, footer)).toContain('href="/admin/shariah-rules"');
        expect(html).toMatch(/class="scroll-fade [^"]*min-h-0 flex-1/);
        expect(html).toMatch(/class="flex shrink-0 flex-col[^"]*"><button type="button">Theme<\/button>/);
        expect(html.indexOf('aria-label="Expand sidebar"')).toBeGreaterThan(footer);
    });

    it('TC-63-N01 keeps an Individual’s Cash flow and Investments in the rail but out of the bottom bar, which has room for five', () => {
        const rail = render('individual', '/individual', {}, { layout: 'rail' });
        const bar = render('individual', '/individual', {}, { layout: 'bar' });

        expect(hrefs(rail)).toContain('/individual/cash-flow');
        expect(hrefs(rail)).toContain('/investor/investments');
        expect(hrefs(bar)).not.toContain('/individual/cash-flow');
        expect(hrefs(bar)).not.toContain('/investor/investments');
        expect(hrefs(bar)).toEqual(['/individual', '/investor/campaigns', '/borrower/campaigns', '/individual/wallet', '/individual/onboarding']);
    });

    it('TC-63-N02 keeps the borrower Cash flow link in both, since the bar has room for it', () => {
        expect(hrefs(render('borrower', '/borrower', {}, { layout: 'bar' }))).toContain('/borrower/cash-flow');
    });

    it('TC-R1-N06 shows the "a." logo linking home, collapsed and expanded', () => {
        for (const expanded of [false, true]) {
            const html = render('individual', '/individual', {}, { layout: 'rail', expanded });

            expect(html).toMatch(/<a aria-label="Amanah P2P home" [^>]*href="\/"><svg aria-hidden="true"/);
            expect(html).toContain('class="fill-accent-strong"');
        }
    });

    it('TC-R1-N07 shows Update KYC (short "KYC") to a verified borrower instead of Account setup', () => {
        const html = render('borrower', '/borrower/kyc', { verified: true });

        expect(html).toContain('aria-label="Update KYC"');
        expect(html).toContain('>KYC</span>');
        expect(html).not.toContain('Account setup');
    });

    it('TC-R1-N08 renders nothing but the mark for a missing role', () => {
        expect(hrefs(render(undefined, '/'))).toEqual([]);
    });
});
