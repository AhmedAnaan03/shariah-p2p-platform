// Errors and safety: Shariah compliance blocks (5.4) and refusals, access control and errors (5.5).
import { FLOWS, artisan, card, clearToasts, open, part, session, settle, sleep, snap } from '../capture.mjs';
import { fillRequest } from './individual.mjs';

FLOWS.safety = async () => {
    let page;

    if (part('shariah')) {
        // 5.4: a request in a prohibited sector can't use a Shariah contract.
        page = await session('prohibited-sector-borrower@example.com');
        await open(page, '/borrower/campaigns/create');
        await snap(page, {
            file: '5.4/01-sme-request-prohibited-sector',
            role: 'SME',
            el: card(page, 'Contract'),
            fr: 'FR8',
            caption:
                'The contract choice for a business in a sector the Shariah rules prohibit (alcohol and tobacco). Murabahah and Mudarabah are shown but switched off with the reason, "Not available under the platform’s Shariah rules", so only a conventional request can be made. The same rule is enforced again on the server when the form is sent.',
        });
        await page.context().close();

        // 5.4: a Shariah request has no rate field at all.
        page = await session('borrower3@amanah.test', { mode: 'shariah' });
        await open(page, '/borrower/campaigns/create');
        await fillRequest(page, 'Fridge and cooker for the flat', 'Personal');
        await page.getByRole('radio', { name: /^Murabahah/ }).click();
        await page.fill('#asset_description', 'Fridge-freezer and gas cooker');
        await page.fill('#markup_amount', '900');
        await snap(page, {
            file: '5.4/02-individual-request-no-rate-field',
            role: 'Individual (borrowing)',
            el: card(page, 'Contract'),
            fr: 'FR8',
            caption:
                'The contract section of a request in Shariah mode with Murabahah chosen. The interface offers no rate field, and the server rejects any request that sends a rate with a Murabahah or Mudarabah (rule "rate sent with a Shariah contract"), so a Shariah request cannot carry an interest-bearing structure. The return is a fixed markup on the asset’s cost.',
        });
        await page.context().close();

        // 5.4: a rule change prohibits a sector; a live Shariah campaign in it stops taking pledges.
        page = await session('admin@example.com');
        await open(page, '/admin/shariah-rules');
        await page.locator('#sector-fisheries').click();
        await page.fill('#reason', 'Fisheries paused for Shariah contracts while the screening of fish-processing suppliers is reviewed.');
        await sleep(300);
        await snap(page, {
            file: '5.4/03-admin-shariah-rules-change',
            role: 'Administrator',
            fr: 'FR8, NFR4',
            caption:
                'An administrator switching off the fisheries sector in the Shariah rules. Every change needs a reason of 10 to 500 characters, which is kept with the version and in the audit log, and saving asks for confirmation because the change takes effect at once for new requests and pledges. Each save becomes a new numbered version, listed in the version history below.',
        });
        await page.locator('form button[type="submit"]').click();
        const dialog = page.locator('[role="dialog"], [role="alertdialog"]').first();
        await dialog.waitFor();
        await dialog.getByRole('button').last().click();
        await dialog.waitFor({ state: 'detached' });
        await settle(page);
        await snap(page, {
            file: '5.4/04-admin-shariah-rules-saved',
            toasts: true,
            role: 'Administrator',
            fr: 'FR8, NFR4',
            caption:
                'The Shariah rules after the change is saved as a new version. The page states which sector the version newly prohibits and lists the live campaigns affected, for the administrator’s review. Pledges already made to those campaigns are left unchanged; only new pledges are refused.',
        });
        await open(page, '/admin/campaigns/41');
        await snap(page, {
            file: '5.4/05-admin-campaign-not-taking-pledges',
            role: 'Administrator',
            fr: 'FR8',
            caption:
                'A live Murabahah campaign in the fisheries sector after the rule change, from the administrator’s side. A warning, "Not taking new pledges", explains that the current Shariah rules no longer allow this sector under a Shariah contract, while the campaign and its existing pledges stay as they were.',
        });
        await page.context().close();

        page = await session('investor1@amanah.test');
        await open(page, '/investor/campaigns/41');
        await snap(page, {
            file: '5.4/06-individual-pledge-refused-shariah',
            role: 'Individual (investing)',
            el: card(page, 'Funding'),
            fr: 'FR6, FR8',
            caption:
                'The same campaign from an investor’s side. In place of the pledge form, the Funding panel explains that under the platform’s Shariah rules businesses in fisheries can no longer raise money through a Murabahah or Mudarabah, so the campaign is not taking new pledges. An attempt to pledge anyway is refused by the server and written to the audit log as a Shariah violation.',
        });
        await page.context().close();

        // Put the rule back, so the demo data is as it was.
        page = await session('admin@example.com');
        await open(page, '/admin/shariah-rules');
        await page.locator('#sector-fisheries').click();
        await page.fill('#reason', 'Fisheries allowed again: the review of fish-processing suppliers is finished.');
        await page.locator('form button[type="submit"]').click();
        await page.locator('[role="dialog"], [role="alertdialog"]').first().waitFor();
        await page.locator('[role="dialog"], [role="alertdialog"]').first().getByRole('button').last().click();
        await settle(page);
        await page.context().close();
    }

    if (part('refusals')) {
        // 5.5: registration refused for someone under 18.
        page = await session(null);
        await open(page, '/register');
        await page.getByRole('radio', { name: /^Individual/ }).click();
        await page.fill('#name', 'Ibrahim Shamil');
        await page.fill('#date_of_birth', '2010-04-02');
        await page.fill('#email', 'ibrahim.shamil@example.com');
        await page.fill('#password', 'Demo#2026');
        await page.fill('#password_confirmation', 'Demo#2026');
        await page.locator('#terms').click();
        await Promise.all([page.waitForLoadState('networkidle'), page.getByRole('button', { name: 'Create account' }).click()]);
        await page.getByText('You must be 18 or over').first().waitFor();
        await snap(page, {
            file: '5.5/01-guest-register-under-18',
            role: 'Guest',
            fr: 'FR1, NFR1',
            caption:
                'Registration refused for a person under 18. The date of birth is checked on the server against the date in Malé, and the form returns with "You must be 18 or over to use Amanah P2P." under the field. No account is created, and the rest of what was typed is kept so it can be corrected.',
        });
        await open(page, '/a-page-that-does-not-exist');
        await snap(page, {
            file: '5.5/02-guest-not-found',
            expectedStatus: 404,
            role: 'Guest',
            fr: 'NFR1',
            caption:
                'The page shown for an address that does not exist, to someone not signed in. It uses the sign-in pages’ frame, with a plain title, one sentence on what may have happened and a link to the home page, and it answers with status 404 and the same security headers as every other page. It reveals no stack trace, file path or software version.',
        });
        await page.context().close();

        // 5.5: an Individual can't open the admin portal.
        page = await session('investor@example.com');
        await open(page, '/admin');
        await snap(page, {
            file: '5.5/03-individual-admin-forbidden',
            expectedStatus: 403,
            role: 'Individual (investing)',
            fr: 'NFR1',
            caption:
                'An Individual who types the admin portal’s address is refused with status 403. The page stays inside their own portal, with their navigation, and offers a way back to their overview. Access is decided on the server for every request by the account type and its capabilities (an administrator, an investor, a borrower), not by hiding links, and the same check protects every admin action.',
        });
        await page.context().close();

        // 5.5: a pledge blocked by the investor's own overdue payment.
        artisan('demo:advance-schedule', 'CMP-KT2WVX', '--overdue');
        page = await session('borrower2@amanah.test');
        await open(page, '/investor/campaigns/33');
        await snap(page, {
            file: '5.5/04-individual-pledge-blocked-overdue',
            role: 'Individual (investing and borrowing)',
            el: card(page, 'Funding'),
            fr: 'FR6, FR11',
            caption:
                'A pledge blocked because the investor has an overdue payment on their own financing. In place of the pledge form, the panel says why and what to do: "You can’t make a new investment until it is paid. Paying it is never blocked." The same rule is checked on the server when a pledge is sent.',
        });
        await page.context().close();

        // 5.5: a new request blocked while the KYC review is overdue.
        page = await session('borrower@example.com');
        await open(page, '/borrower/campaigns/create');
        await snap(page, {
            file: '5.5/05-individual-request-blocked-kyc-overdue',
            role: 'Individual (investing and borrowing)',
            fr: 'FR1, FR10',
            caption:
                'A new financing request blocked because the borrower’s periodic KYC review is overdue. The page explains that existing financing carries on as usual and links to Update KYC, where the details can be confirmed or changed. The server applies the same rule when a request is sent.',
        });
        await clearToasts(page);
        await page.context().close();
    }
};
