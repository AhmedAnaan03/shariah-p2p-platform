// Phone (390 × 844): landing, dashboard, marketplace, campaign page, palette sheet, a form with uploads.
import { FLOWS, open, part, sample, session, snap, waitUploaded } from '../capture.mjs';
import { choose } from './individual.mjs';

FLOWS.mobile = async () => {
    let page;
    if (part('guest')) {
        page = await session(null, { phone: true });
        await open(page, '/');
        await page.locator('#faq').waitFor();
        await snap(page, {
            file: '4.6.1/88-guest-landing-phone',
            role: 'Guest',
            fr: 'NFR2',
            caption:
                'The landing page on a 390-pixel-wide phone. The sections stack into one column, the sample cards in the hero shrink to fit, and the navigation collapses into a menu. Nothing scrolls sideways; the same layout rules are checked automatically for every page at this width.',
        });
        await page.context().close();
    }

    if (part('investor')) {
        page = await session('investor@example.com', { phone: true });
        await open(page, '/individual');
        await snap(page, {
            file: '4.6.1/89-individual-dashboard-phone',
            role: 'Individual (investing)',
            fr: 'FR7, NFR2',
            caption:
                'The Individual overview on a phone. The side rail becomes a bar of five destinations at the bottom of the screen, the cards stack, and the charts keep their "View as table" alternative. Figures use tabular numerals so amounts line up at any width.',
        });
        await open(page, '/investor/campaigns');
        await snap(page, {
            file: '4.6.1/90-individual-marketplace-phone',
            role: 'Individual (investing)',
            fr: 'FR2, NFR2',
            caption:
                'The marketplace on a phone. Campaign cards fill the width one above another, and the search box and filters of the shared filter bar wrap onto their own lines while keeping the same behaviour as on a desktop.',
        });
        await open(page, '/investor/campaigns/36');
        await snap(page, {
            file: '4.6.1/91-individual-campaign-phone',
            role: 'Individual (investing)',
            fr: 'FR3, FR6, NFR2',
            caption:
                'A campaign page on a phone. The two columns of the desktop layout become one, with the funding progress and pledge form first after the title, then the terms, the description and the risk assessment with its factors.',
        });
        await page
            .getByRole('button', { name: /^Search/ })
            .first()
            .click();
        await page.locator('[role="dialog"] [role="combobox"]').waitFor();
        await page.locator('[role="dialog"] [role="combobox"]').pressSequentially('dive', { delay: 40 });
        await page.waitForFunction(() => /\d+ results?/.test(document.querySelector('[role="dialog"] [aria-live="polite"]')?.textContent ?? ''));
        await page.waitForTimeout(500);
        await snap(page, {
            file: '4.6.1/92-individual-palette-phone',
            role: 'Individual (investing)',
            viewportOnly: true,
            fr: 'NFR2, NFR3',
            caption:
                'The command palette on a phone, opened from the Search button. It becomes a full-screen sheet with the search box at the top and the grouped results below, sized for touch, and closes with the button in its corner or the back gesture.',
        });
        await page.context().close();
    }

    if (part('uploads')) {
        page = await session('investor2@amanah.test', { phone: true });
        await open(page, '/individual/apply-for-financing');
        await page.fill('#monthly_income', '14,500');
        await page.fill('#monthly_debt_repayments', '0');
        await choose(page, 'employment_years', /^2 years/);
        await page.getByText('Live in a family home', { exact: true }).click();
        await page.locator('#salary_slip').setInputFiles(sample('SAMPLE-salary-slip.pdf'));
        await waitUploaded(page);
        await snap(page, {
            file: '4.6.1/93-individual-form-uploads-phone',
            role: 'Individual (investing)',
            fr: 'FR10, NFR2',
            caption:
                'The Apply for financing form on a phone, with the salary slip uploaded and the credit report slot still empty. Each upload slot fits the narrow screen, the file row keeps its View, Replace and Remove actions reachable by touch, and the form fields stack in one column.',
        });
        await page.context().close();
    }
};
