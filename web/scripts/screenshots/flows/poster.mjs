// Dark-theme hero shots for the poster and the slides.
import { FLOWS, card, open, openPalette, part, session, snap } from '../capture.mjs';

const shot = (n, name, role, caption, extra = {}) => ({ file: `poster/${n}-${name}`, role, caption, fr: '', ...extra });

FLOWS.poster = async () => {
    if (!part('dark')) return;
    let page = await session(null, { theme: 'dark' });
    await open(page, '/');
    await snap(
        page,
        shot(
            '01',
            'guest-landing-hero-dark',
            'Guest',
            'The landing page hero in the dark theme, for the poster’s header: the platform’s one-line purpose, the two starting points and the sample cards of a campaign, its risk assessment and repayments.',
            { viewportOnly: true },
        ),
    );
    await page.context().close();

    page = await session('investor@example.com', { theme: 'dark' });
    await open(page, '/individual');
    await snap(
        page,
        shot(
            '02',
            'individual-dashboard-dark',
            'Individual (investing)',
            'The investor’s overview in the dark theme: wallet, amount invested, the portfolio by contract and by risk grade, and upcoming cash flow.',
            { viewportOnly: true },
        ),
    );
    await open(page, '/investor/campaigns/36');
    await snap(
        page,
        shot(
            '03',
            'individual-risk-explanation-dark',
            'Individual (investing)',
            'The risk explanation in the dark theme: the model’s A to E grade with the factors that raised or lowered the risk, in plain language.',
            { el: card(page, 'Risk assessment') },
        ),
    );
    await open(page, '/individual/cash-flow');
    await snap(
        page,
        shot(
            '04',
            'individual-cash-flow-dark',
            'Individual (investing)',
            'The cash flow calendar in the dark theme, showing payouts received and expected month by month.',
            { viewportOnly: true },
        ),
    );
    await open(page, '/individual');
    await openPalette(page, 'dive');
    await snap(
        page,
        shot('05', 'individual-palette-dark', 'Individual (investing)', 'The command palette in the dark theme with results for "dive", grouped by kind.', {
            viewportOnly: true,
        }),
    );
    await page.context().close();

    page = await session('shariah-investor@example.com', { theme: 'dark', mode: 'shariah' });
    await open(page, '/investor/campaigns');
    await snap(
        page,
        shot(
            '06',
            'individual-marketplace-shariah-dark',
            'Individual (investing)',
            'The marketplace in Shariah mode and the dark theme: only Murabahah and Mudarabah campaigns, each with its risk grade and funding progress.',
            { viewportOnly: true },
        ),
    );
    await page.context().close();

    page = await session('admin@example.com', { theme: 'dark' });
    await open(page, '/admin');
    await snap(
        page,
        shot(
            '07',
            'admin-overview-dark',
            'Administrator',
            'The administrator’s overview in the dark theme: the review queues, the platform’s money and the ledger health check.',
            { viewportOnly: true },
        ),
    );
    await open(page, '/admin/campaigns/44');
    await snap(
        page,
        shot(
            '08',
            'admin-credit-report-dark',
            'Administrator',
            'The automatic credit report checks in the dark theme, flagging a report for manual review with both values of the failing check.',
            { el: card(page, 'Credit report', 3) },
        ),
    );
    await page.context().close();

    page = await session('ali.nizar@example.com', { theme: 'dark', mode: 'shariah' });
    await open(page, '/borrower/campaigns/16');
    await snap(
        page,
        shot('09', 'sme-mudarabah-dark', 'SME', 'A Mudarabah’s capital account and business reports in Shariah mode and the dark theme.', {
            viewportOnly: true,
        }),
    );
    await page.context().close();

    page = await session('investor@example.com', { theme: 'dark', phone: true });
    await open(page, '/investor/campaigns/36');
    await snap(
        page,
        shot(
            '10',
            'individual-campaign-phone-dark',
            'Individual (investing)',
            'A campaign page on a phone in the dark theme, with the funding ring and the pledge form first.',
            { viewportOnly: true },
        ),
    );
    await page.context().close();
};
