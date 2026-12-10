// The Individual's side: onboarding, dashboards, investing, financing, KYC, settings, repayment, palette.
import {
    FLOWS,
    clearToasts,
    part,
    card,
    open,
    openPalette,
    sample,
    session,
    setMode,
    settle,
    sleep,
    snap,
    throttleUploads,
    variantReport,
    waitUploaded,
} from '../capture.mjs';

/** A Radix select: open it by its id and pick the option whose name matches. */
export async function choose(page, id, name) {
    await page.locator(`#${id}`).click();
    const option = name ? page.getByRole('option', { name }) : page.getByRole('option');
    await option.first().click();
    await sleep(200);
}

export async function next(page, name = /^Continue/, { keepToasts = false } = {}) {
    await Promise.all([page.waitForLoadState('networkidle'), page.getByRole('button', { name }).first().click()]);
    await settle(page);
    if (!keepToasts) await clearToasts(page);
}

FLOWS.individual = async () => {
    let page;
    if (part('onboarding')) {
        // --- Onboarding: a newly registered person sets up their account (UAT tester 1) -------------
        page = await session('new1@amanah.test');
        await open(page, '/individual/onboarding/profile');
        await page.fill('#phone', '7771234');
        await page.fill('#national_id_no', 'A990101');
        await snap(page, {
            file: '4.6.1/16-individual-onboarding-profile',
            role: 'Individual',
            fr: 'FR1',
            caption:
                'The first step of the account set-up wizard for an Individual. The stepper across the top shows every step and the current one. The person gives a phone number and national ID card number; the date of birth was given at registration and is shown read-only, because a correction goes through Update KYC.',
        });
        await next(page);
        await page.fill('#address_house', 'H. Coral Villa');
        await page.fill('#address_road', 'Majeedhee Magu');
        await choose(page, 'atoll_id', /Malé|Kaafu/);
        await choose(page, 'island_id', null);
        await page.fill('#postcode', '20026');
        await snap(page, {
            file: '4.6.1/17-individual-onboarding-address',
            role: 'Individual',
            fr: 'FR1',
            caption:
                'The address step of the set-up wizard. The address is collected as structured fields: house or building name, road, atoll, island and postcode. The island list depends on the chosen atoll, which keeps addresses consistent for the administrator who checks them against the proof of address.',
        });
        await next(page);
        await page.locator('#file-national_id').setInputFiles(sample('SAMPLE-national-id-card.pdf'));
        await waitUploaded(page);
        await page.locator('#file-proof_of_address').setInputFiles(sample('SAMPLE-proof-of-address.pdf'));
        await waitUploaded(page);
        await snap(page, {
            file: '4.6.1/18-individual-onboarding-documents',
            role: 'Individual',
            fr: 'FR1, NFR1',
            caption:
                'The documents step with both identity documents uploaded. Each required document has its own slot with a description of what is accepted. Files are checked by content as well as by name, stored privately, and can be viewed, replaced or removed before the account is sent for verification.',
        });
        await next(page);
        await snap(page, {
            file: '4.6.1/19-individual-onboarding-review',
            role: 'Individual',
            fr: 'FR1',
            caption:
                'The review step summarises everything the person entered and uploaded, with a link back to each step. Sending it for review locks the details and places the account in the administrator’s verification queue; nothing can be invested or borrowed until an administrator approves it.',
        });
        await next(page, /Submit|Send/);
        await open(page, '/individual');
        await snap(page, {
            file: '4.6.1/20-individual-portal-awaiting-verification',
            role: 'Individual',
            fr: 'FR1',
            caption:
                'The Individual portal straight after the set-up is sent for review. The overview explains that the account is waiting for verification and what happens next. Investing and financing stay locked until an administrator has checked the identity documents and approved the account.',
        });
        await page.context().close();
    }

    // --- Dashboards --------------------------------------------------------------------------------
    if (part('investor')) {
        page = await session('investor@example.com');
        await open(page, '/individual');
        await snap(page, {
            file: '4.6.1/21-individual-dashboard-investing',
            role: 'Individual (investing)',
            fr: 'FR7',
            caption:
                'The overview of an Individual who invests. It shows the wallet balance, the amount invested, the portfolio split by contract type and by risk grade, upcoming cash flow and the date of the next KYC review. Each chart has a "View as table" alternative for screen-reader users and for exact figures.',
        });
        await open(page, '/investor/investments');
        await snap(page, {
            file: '4.6.1/30-individual-investments',
            role: 'Individual (investing)',
            fr: 'FR7, FR11',
            caption:
                'The Investments list shows every campaign the investor has funded, with the amount pledged, the campaign’s status, the risk grade and the payouts received so far. It uses the shared search and filter bar, so the list can be narrowed by status, contract type or grade with the filters kept in the URL.',
        });
        await open(page, '/individual/wallet');
        await snap(page, {
            file: '4.6.1/31-individual-wallet',
            role: 'Individual (investing)',
            fr: 'FR6, NFR1',
            caption:
                'The simulated wallet. It shows the available balance and money held in escrow for pledges, and lists every movement (top-ups, pledges, refunds and payouts) with its reference. Each movement is written as a pair of ledger entries inside a database transaction; no real money moves on the platform.',
        });
        await open(page, '/individual/cash-flow');
        await snap(page, {
            file: '4.6.1/32-individual-cash-flow-calendar',
            role: 'Individual (investing)',
            fr: 'FR7, FR11',
            caption:
                'The cash flow calendar shows, month by month, the payouts the investor has received and the ones expected from the campaigns they funded. Each day lists its items with amounts, so an investor can see when money is due back without opening each campaign.',
        });
        await open(page, '/individual');
        await page.getByRole('button', { name: /^Notifications/ }).click();
        await page.locator('[role="dialog"], [data-radix-popper-content-wrapper]').first().waitFor();
        await snap(page, {
            file: '4.6.1/33-individual-notifications',
            role: 'Individual (investing)',
            fr: 'FR14',
            viewportOnly: true,
            caption:
                'The notifications panel opened from the bell in the top bar. It lists recent events on the account, such as payouts received, campaigns funded or refunded and KYC reminders, with unread ones marked. Each notification links to the record it is about, and which kinds are sent can be chosen in Settings.',
        });
        await page.keyboard.press('Escape');
        await open(page, '/individual/kyc');
        await snap(page, {
            file: '4.6.1/34-individual-update-kyc',
            role: 'Individual (investing)',
            fr: 'FR1',
            caption:
                'The Update KYC hub. It shows when the next periodic review is due and lets the person change their details or documents, or confirm that nothing has changed. Any change is sent to an administrator as a KYC update, who sees the old and new values side by side before approving it.',
        });
        await open(page, '/individual/settings');
        await snap(page, {
            file: '4.6.1/35-individual-settings',
            role: 'Individual (investing)',
            fr: 'FR9, NFR1',
            caption:
                'The Settings page gathers the account’s preferences: Shariah mode, theme, notification choices, the password change form, signing out of other devices, the legal documents accepted, and downloading the account’s data. Changing the password or downloading data asks for the current password first.',
        });

        // The command palette (PB-71): empty, with results, and an exact reference.
        await open(page, '/individual');
        await openPalette(page, '');
        await snap(page, {
            file: '4.6.1/45-individual-palette-empty',
            role: 'Individual (investing)',
            viewportOnly: true,
            fr: 'NFR3',
            caption:
                'The command palette, opened with Ctrl K or the Search button in the top bar. Before anything is typed it offers quick links to the pages the account can use. It works the same way in every portal, and only ever searches records the signed-in account is allowed to see.',
        });
        await openPaletteQuery(page, 'dive');
        await snap(page, {
            file: '4.6.1/46-individual-palette-results',
            role: 'Individual (investing)',
            el: '[role="dialog"]',
            fr: 'NFR3',
            caption:
                'The command palette with results for "dive". Results are grouped by kind (the investor’s own records, marketplace campaigns and pages), each with its status. The search runs on the server and is scoped to the account, so another user’s pledges or wallet movements can never appear.',
        });
        // References are random on each reset: take this investor's own pledge reference from the results.
        const ref = (await page.locator('[role="dialog"]').innerText()).match(/PLG-[A-Z0-9]{6}/)[0];
        await openPaletteQuery(page, ref);
        await snap(page, {
            file: '4.6.1/47-individual-palette-reference',
            role: 'Individual (investing)',
            el: '[role="dialog"]',
            fr: 'NFR3',
            caption:
                'Typing a complete reference, here one of the investor’s pledge references (PLG-…), into the command palette finds that exact record first. Every campaign, instalment, pledge and wallet movement has a short reference like this, which appears on statements and receipts, so a user can jump straight to the record a reference names.',
        });
        await page.keyboard.press('Escape');

        // The marketplace, a campaign with its grade and factors, and the pledge dialog.
        await open(page, '/investor/campaigns');
        await snap(page, {
            file: '4.6.1/24-individual-marketplace-conventional',
            role: 'Individual (investing)',
            fr: 'FR2, FR3, FR4',
            caption:
                'The marketplace in conventional mode lists every live campaign as a card with its contract type, risk grade, amount raised against the target and days left. The shared filter bar searches by title and filters by sector, purpose, tenure, contract and grade, with the choices kept in the URL so a filtered view can be shared or bookmarked.',
        });
        await open(page, '/investor/campaigns/36');
        await snap(page, {
            file: '4.6.1/26-individual-campaign-grade-factors',
            role: 'Individual (investing)',
            fr: 'FR3, FR4, FR5, FR6',
            caption:
                'A campaign page as an investor sees it. Beside the description and terms, it shows the funding progress, the pledge form and the risk assessment: the model’s A to E grade with the main factors that raised or lowered the risk, written in plain language, followed by the borrower’s repayment history on the platform.',
        });
        await snap(page, {
            file: '4.6.1/27-individual-risk-explanation',
            role: 'Individual (investing)',
            el: card(page, 'Risk assessment'),
            fr: 'FR4, FR5',
            caption:
                'The risk explanation panel. The grade comes from the XGBoost model in the separate Flask scoring service; the factors come from SHAP values for this application, ranked by size and translated into plain sentences that say whether each one raised or lowered the risk. A caveat states that the grade is an estimate.',
        });
        await page.fill('#amount', '1,000');
        await page.getByRole('button', { name: /^Pledge/ }).click();
        await page.locator('[role="dialog"], [role="alertdialog"]').first().waitFor();
        await snap(page, {
            file: '4.6.1/28-individual-pledge-dialog',
            role: 'Individual (investing)',
            viewportOnly: true,
            fr: 'FR6',
            caption:
                'The pledge confirmation dialog. Before any money moves, it repeats the amount, the campaign and what happens next: the money is held in escrow, released to the borrower only if the campaign reaches its target, and refunded in full if it does not. The pledge is written inside a database transaction with the campaign row locked.',
        });
        await page.keyboard.press('Escape');
        await page.context().close();
    }

    // The Shariah marketplace, for an investor in Shariah mode.
    if (part('shariah')) {
        page = await session('shariah-investor@example.com', {
            mode: 'shariah',
        });
        await open(page, '/investor/campaigns');
        await snap(page, {
            file: '4.6.1/25-individual-marketplace-shariah',
            role: 'Individual (investing)',
            fr: 'FR8, FR9',
            caption:
                'The marketplace in Shariah mode. Only Murabahah and Mudarabah campaigns are listed, the palette changes to the Shariah theme, and returns are described as markup and profit share. The Shariah disclaimer states that the screening is rule-based and is not a formal Shariah certification.',
        });
        await page.context().close();
    }

    // An Individual who invests and borrows.
    if (part('both')) {
        page = await session('borrower@example.com');
        await open(page, '/individual');
        await snap(page, {
            file: '4.6.1/22-individual-dashboard-both-sides',
            role: 'Individual (investing and borrowing)',
            fr: 'FR7, FR11',
            caption:
                'The overview of an Individual who both invests and borrows, from one account and one wallet. Alongside the investing figures it shows the financing side: requests and their status, the next repayment, and the full activity history. Here the KYC review is overdue, which the page flags with what to do.',
        });
        await open(page, '/individual/history');
        await snap(page, {
            file: '4.6.1/29-individual-activity-history',
            role: 'Individual (investing and borrowing)',
            fr: 'FR7, FR11',
            caption:
                'The full activity history of an Individual who invests and borrows. Every event on both sides (pledges, payouts received, refunds, repayments made, requests submitted and decided) is listed newest first with its amount and reference, and can be searched and filtered by kind and date through the shared filter bar.',
        });
        await page.context().close();
    }

    // Start investing, for a person who so far only borrows.
    if (part('start')) {
        page = await session('yoosuf.rameez@example.com');
        await open(page, '/individual/start-investing');
        await snap(page, {
            file: '4.6.1/23-individual-start-investing',
            role: 'Individual (borrowing)',
            fr: 'FR1, FR6',
            caption:
                'The Start investing page, for a verified Individual who so far only borrows. One account can invest, borrow or both; each side is switched on separately. Switching on investing asks for the investor’s suitability answers and the acknowledgement of the risks before the marketplace opens to pledges.',
        });
        await page.context().close();
    }

    // Apply for financing: an upload in progress, then the file uploaded (Remove and Replace).
    if (part('apply')) {
        page = await session('investor1@amanah.test');
        await open(page, '/individual/apply-for-financing');
        await page.fill('#monthly_income', '18,000');
        await page.fill('#monthly_debt_repayments', '1,500');
        await choose(page, 'employment_years', /^3 years/);
        await page.getByText('Rent', { exact: true }).click();
        await page.fill('#open_credit_lines', '1');
        await page.fill('#late_payments_2y', '0');
        await page.fill('#public_records', '0');
        await page.locator('#salary_slip').setInputFiles(sample('SAMPLE-salary-slip.pdf'));
        await waitUploaded(page);
        const report = variantReport('investor1@amanah.test', 'clean');
        const unthrottle = await throttleUploads(page, 24 * 1024);
        await page.locator('#credit_report').setInputFiles(report);
        await page.locator('[role="progressbar"]').first().waitFor();
        await sleep(1800);
        await snap(page, {
            file: '4.6.1/36-individual-apply-financing-uploading',
            role: 'Individual (investing)',
            loading: true,
            fr: 'FR10, NFR1',
            caption:
                'The Apply for financing form while the MMA credit report is uploading. A file starts uploading as soon as it is chosen, with a progress bar and its percentage announced to screen readers, so a slow connection does not lose the rest of the form. The salary slip above has already finished uploading.',
        });
        await unthrottle();
        await waitUploaded(page);
        await snap(page, {
            file: '4.6.1/37-individual-apply-financing-uploaded',
            role: 'Individual (investing)',
            fr: 'FR10, NFR1',
            caption:
                'The same form with both files uploaded. Each upload shows its name, type and size with Remove and Replace buttons; Remove can be undone for a few seconds. The credit report must be the PDF from the MMA Credit Information System; once the form is sent, it is checked automatically against the application.',
        });
        await page.context().close();
    }

    // A new financing request: conventional, Murabahah and Mudarabah.
    if (part('request')) {
        page = await session('borrower1@amanah.test');
        await open(page, '/borrower/campaigns/create');
        await fillRequest(page, 'Bicycle and gear for deliveries', 'Growth');
        await page.getByRole('radio', { name: /^Conventional/ }).click();
        await snap(page, {
            file: '4.6.1/38-individual-request-conventional',
            role: 'Individual (borrowing)',
            fr: 'FR10',
            caption:
                'A new financing request with the conventional contract chosen, in conventional mode. The borrower describes the request, chooses the amount and tenure, and sees the fixed yearly rate and the monthly instalment it would mean. Their finances and MMA credit report come from their KYC record rather than being typed again.',
        });
        await setMode(page, 'shariah');
        await open(page, '/borrower/campaigns/create');
        await fillRequest(page, 'Washing machine for the family home', 'Personal');
        await page.getByRole('radio', { name: /^Murabahah/ }).click();
        await page.fill('#asset_description', 'Front-loading washing machine, 9 kg');
        await page.fill('#markup_amount', '1,200');
        await snap(page, {
            file: '4.6.1/39-individual-request-murabahah',
            role: 'Individual (borrowing)',
            fr: 'FR8, FR10',
            caption:
                'The same form in Shariah mode with Murabahah chosen. There is no rate field at all: the amount becomes the asset cost, and the borrower names the asset and a fixed markup agreed up front, from which the total sale price is worked out. A notice explains that conventional financing needs Shariah mode off, and the disclaimer says the check is rule-based.',
        });
        await page.getByRole('radio', { name: /^Mudarabah/ }).click();
        await page.fill('#investor_profit_share_percent', '60');
        await snap(page, {
            file: '4.6.1/40-individual-request-mudarabah',
            role: 'Individual (borrowing)',
            fr: 'FR8, FR10',
            caption:
                'The form with Mudarabah chosen. Investors provide the capital and share the business’s reported profit by an agreed ratio; there is no fixed payment and no rate. The borrower sets the investors’ share of the profit, between 1% and 99%, and the form shows the share the business keeps. The disclaimer states that the check is rule-based, not a formal Shariah certification.',
        });
        await page.getByRole('radio', { name: /^Murabahah/ }).click();
        await next(page, /^Submit request/, { keepToasts: true });
        await snap(page, {
            file: '4.6.1/41-individual-request-submitted',
            toasts: true,
            role: 'Individual (borrowing)',
            fr: 'FR4, FR10',
            caption:
                'The request page straight after the Murabahah request is submitted. The request was scored by the risk service on submission and now waits for an administrator’s review. The page shows the model’s grade (A here) with each factor’s share of the score’s movement and a plain-language reason, the Murabahah terms with the total sale price, and the finances and credit report the request uses.',
        });
        await setMode(page, 'conventional');

        // Repayment and its history on a repaying Murabahah.
        await open(page, '/borrower/campaigns/18');
        await snap(page, {
            file: '4.6.1/42-individual-repayment-schedule',
            role: 'Individual (borrowing)',
            fr: 'FR11',
            caption:
                'A repaying Murabahah from the borrower’s side. The Repayments card offers the next instalment or paying off in full, and the schedule shows capital and markup month by month as a chart and as a table, with every instalment’s status and reference. Paying is never blocked, even when other actions are.',
        });
        await page.getByRole('button', { name: /^Pay instalment/ }).click();
        await page.locator('[role="dialog"], [role="alertdialog"]').first().waitFor();
        await snap(page, {
            file: '4.6.1/43-individual-repayment-dialog',
            role: 'Individual (borrowing)',
            viewportOnly: true,
            fr: 'FR11',
            caption:
                'Paying an instalment. The confirmation shows the instalment number, the amount and the wallet balance it will come from. On confirming, the payment is checked against the agreed schedule by the Shariah compliance service, recorded in the ledger, and shared out to the investors pro rata to their pledges.',
        });
        await page
            .locator('[role="dialog"], [role="alertdialog"]')
            .first()
            .getByRole('button', { name: /^Confirm payment/ })
            .click();
        await page.locator('[role="dialog"], [role="alertdialog"]').first().waitFor({ state: 'detached' });
        await settle(page);
        await sleep(800);
        await snap(page, {
            file: '4.6.1/44-individual-repayment-history',
            role: 'Individual (borrowing)',
            el: card(page, 'Repayment schedule'),
            fr: 'FR11',
            caption:
                'The repayment history after the instalment is paid. Each instalment shows its due date, amount, status (paid on time, paid late, due or overdue) and reference; the paid instalment now carries its payment date. The same record feeds the investors’ payouts and the borrower’s repayment history shown to future investors.',
        });
        await page.context().close();
    }
};

async function openPaletteQuery(page, query) {
    const box = page.locator('[role="dialog"] [role="combobox"]');
    await box.fill('');
    await box.pressSequentially(query, { delay: 40 });
    await page.waitForFunction(
        (typed) => {
            const live = document.querySelector('[role="dialog"] [aria-live="polite"]')?.textContent ?? '';
            return document.querySelector('[role="dialog"] [role="combobox"]').value === typed && /\d+ results?|No results/.test(live);
        },
        query,
        { timeout: 8000 },
    );
    await sleep(500);
}

export async function fillRequest(page, title, purpose) {
    await page.fill('#title', title);
    await page.getByRole('radio', { name: purpose, exact: true }).click();
    await page.fill(
        '#description',
        'The money will buy the equipment named in the title from a local supplier, with a written quotation attached to the application.',
    );
    await page.fill('#amount_requested', '15,000');
    await choose(page, 'tenure_months', /^12 months/);
}
