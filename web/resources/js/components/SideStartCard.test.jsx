import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import RadioCards from './RadioCards';
import SectionHeading from './SectionHeading';
import SideStartCard from './SideStartCard';
import WalletCard from './WalletCard';

const invest = {
    side: 'invest',
    title: 'Start investing',
    description: 'Fund Maldivian businesses and people from your wallet.',
    actionLabel: 'Start investing',
    actionUrl: '/individual/start-investing',
    notice: null,
};

/** ACCOUNTS-1: the pieces of the Individual portal. */
describe('SideStartCard', () => {
    it('TC-A1-J01 offers the action when the side can be started', () => {
        const html = renderToStaticMarkup(<SideStartCard start={invest} />);

        expect(html).toContain('<h2 class="text-title text-ink">Start investing</h2>');
        expect(html).toContain('href="/individual/start-investing"');
        expect(html).toContain('Fund Maldivian businesses');
    });

    it('TC-A2-S01 lays out by its own width: a row only when the card itself is wide', () => {
        const html = renderToStaticMarkup(<SideStartCard start={invest} />);

        // Its own size container wraps the flex box, so a quarter-width dashboard tile stacks
        // even inside a wide row (the a11y run caught the text squeezed to 0 px otherwise).
        expect(html).toMatch(/<div class="@container"><div class="flex flex-col gap-4 @2xl:flex-row/);
    });

    it('TC-A1-J02 says why instead, with a link, when it cannot be started yet', () => {
        const start = {
            ...invest,
            side: 'borrow',
            title: 'Apply for financing',
            actionUrl: null,
            notice: { tone: 'info', message: 'Your financing application is with an administrator.', linkLabel: 'Go to Update KYC', linkUrl: '/individual/kyc' },
        };
        const html = renderToStaticMarkup(<SideStartCard start={start} titleAs="h3" />);

        expect(html).toContain('<h3 class="text-title text-ink">Apply for financing</h3>');
        expect(html).toContain('Your financing application is with an administrator.');
        expect(html).toContain('href="/individual/kyc"');
        expect(html).not.toContain('href="/individual/start-investing"');
    });

    it('TC-A1-J03 is the page heading on the full-page screen', () => {
        expect(renderToStaticMarkup(<SideStartCard start={invest} titleAs="h1" />)).toContain('<h1 class="text-title-lg text-ink">Start investing</h1>');
    });

    it('TC-A1-J04 never says "interest" or "guaranteed"', () => {
        const html = renderToStaticMarkup(<SideStartCard start={invest} />).toLowerCase();
        expect(html).not.toMatch(/interest|guaranteed/);
    });
});

describe('SectionHeading', () => {
    it('TC-A1-J05 is the section heading at the level asked for, with its actions', () => {
        const html = renderToStaticMarkup(<SectionHeading as="h2" id="investing-heading" title="Investing" actions={<a href="/investor/investments">View</a>} />);

        expect(html).toContain('<h2 id="investing-heading" class="text-title-lg text-ink">Investing</h2>');
        expect(html).toContain('href="/investor/investments"');
    });
});

describe('RadioCards helper line', () => {
    it('TC-A1-J06 shows the line under the legend and announces it with the group', () => {
        const html = renderToStaticMarkup(
            <RadioCards
                name="account_type"
                legend="I am registering as"
                helper="Individuals can also invest; SMEs can only borrow."
                options={[
                    { value: 'individual', label: 'Individual' },
                    { value: 'sme', label: 'SME' },
                ]}
                value=""
                onChange={() => {}}
            />,
        );

        expect(html).toContain('<p id="account_type-hint" class="mb-3 text-small text-ink-muted">Individuals can also invest; SMEs can only borrow.</p>');
        expect(html).toContain('aria-describedby="account_type-hint"');
    });
});

describe('WalletCard held line', () => {
    it('TC-A1-J07 leaves out "held in pledges" for an account that does not invest', () => {
        expect(renderToStaticMarkup(<WalletCard available="700.00" held={null} />)).not.toContain('Held in pledges');
        expect(renderToStaticMarkup(<WalletCard available="700.00" held="0.00" />)).toContain('Held in pledges');
    });
});
