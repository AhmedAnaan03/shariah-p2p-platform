// The SME's side: registration and onboarding (employees, franchise, credit report), dashboard,
// a Mudarabah and its period report, and a request graded by the business-loan model.
import { FLOWS, card, open, part, sample, session, setMode, settle, sleep, snap, variantReport, waitUploaded } from '../capture.mjs';
import { choose, next } from './individual.mjs';

// An invented business owner registered by this run (A99xxxx: the SAMPLE generator's dummy range).
export const NEW_SME = { name: 'Mariyam Ilham', email: 'mariyam.ilham@example.com', born: '1988-06-14', id: 'A990777' };

/** Fill the fields that exist on this page; skip the rest (the SME and Individual forms differ). */
async function fillIfPresent(page, values) {
    for (const [id, value] of Object.entries(values)) {
        const field = page.locator(`#${id}`);
        if (await field.count()) await field.fill(value);
    }
}

FLOWS.sme = async () => {
    let page;
    if (part('onboarding')) {
        page = await session(null);
        await open(page, '/register');
        await page.getByRole('radio', { name: /^SME/ }).click();
        await page.fill('#name', NEW_SME.name);
        await page.fill('#date_of_birth', NEW_SME.born);
        await page.fill('#email', NEW_SME.email);
        await page.fill('#password', 'Demo#2026');
        await page.fill('#password_confirmation', 'Demo#2026');
        await page.locator('#terms').click();
        await Promise.all([page.waitForURL((u) => !u.pathname.endsWith('/register')), page.getByRole('button', { name: 'Create account' }).click()]);
        page.account = NEW_SME.email;
        await open(page, '/borrower/onboarding/profile');
        await page.fill('#phone', '7779090');
        await page.fill('#national_id_no', NEW_SME.id);
        await page.fill('#business_name', 'Lagoon Rope and Net Works');
        await page.fill('#business_registration_no', 'C-0777/2021');
        await choose(page, 'sector', /^Fisheries/);
        await page.fill('#years_operating', '6');
        await snap(page, {
            file: '4.6.1/48-sme-onboarding-profile',
            role: 'SME',
            fr: 'FR1',
            caption:
                'The first step of an SME’s set-up wizard. Besides the owner’s phone number and national ID, it asks for the business name, its registration number, the sector and the years it has operated. The sector matters twice: the business-loan model uses it, and the Shariah rules can exclude whole sectors.',
        });
        await next(page);
        await page.fill('#address_house', 'Net Shed 4');
        await page.fill('#address_road', 'Harbour Road');
        await choose(page, 'atoll_id', /Malé|Kaafu/);
        await choose(page, 'island_id', null);
        await page.fill('#postcode', '20057');
        await next(page);
        await fillIfPresent(page, {
            monthly_income: '22,000',
            monthly_debt_repayments: '2,000',
            open_credit_lines: '2',
            late_payments_2y: '0',
            public_records: '0',
        });
        if (await page.locator('#employment_years').count()) await choose(page, 'employment_years', /^6 years|^5 years/);
        const housing = page.getByRole('radio', { name: 'Rent', exact: true });
        if (await housing.count()) await housing.click();
        await page.getByRole('radio', { name: 'A profit' }).click();
        await fillIfPresent(page, {
            monthly_profit: '9,500',
            monthly_business_commitments: '1,800',
            revenue_latest_year: '640,000',
            revenue_previous_year: '585,000',
            employees: '7',
        });
        await page.getByRole('radio', { name: 'No', exact: true }).click();
        await snap(page, {
            file: '4.6.1/49-sme-onboarding-finances',
            role: 'SME',
            fr: 'FR1, FR4',
            caption:
                'The finances step for an SME. Next to the owner’s credit-history answers it collects the business figures the business-loan model needs: average monthly profit or loss, other business financing, revenue for the last two years, the number of employees and whether the business runs under a franchise.',
        });
        await next(page);
        const docs = [
            ['national_id', 'SAMPLE-national-id-card.pdf'],
            ['business_registration', 'SAMPLE-business-registration-certificate.pdf'],
            ['proof_of_address', 'SAMPLE-proof-of-address.pdf'],
            ['financial_statement', 'SAMPLE-financial-statement.pdf'],
            ['bank_statement', 'SAMPLE-business-bank-statements.pdf'],
        ];
        for (const [slot, file] of docs) {
            await page.locator(`#file-${slot}`).setInputFiles(sample(file));
            await waitUploaded(page);
        }
        await page.locator('#file-credit_report').setInputFiles(variantReport(NEW_SME.email, 'clean'));
        await waitUploaded(page);
        await snap(page, {
            file: '4.6.1/50-sme-onboarding-documents-credit-report',
            role: 'SME',
            fr: 'FR1, NFR1',
            caption:
                'The documents step for an SME, with all six required documents uploaded, including the owner’s MMA credit report. The borrower only ever sees that the report was received; behind the scenes it is read by the parsing endpoint of the Flask service and checked against the application for an administrator.',
        });
        await next(page);
        await snap(page, {
            file: '4.6.1/51-sme-onboarding-review',
            role: 'SME',
            fr: 'FR1',
            caption:
                'The review step for an SME, showing the business details, address, finances and documents before they are sent for verification. Each section links back to its step for changes. Once submitted, the details are locked and the account joins the administrator’s verification queue.',
        });
        await next(page, /Submit|Send/);
        await page.context().close();
    }

    if (part('dashboard')) {
        page = await session('sme@example.com');
        await open(page, '/borrower');
        await snap(page, {
            file: '4.6.1/52-sme-dashboard',
            role: 'SME',
            fr: 'FR7, FR11',
            caption:
                'The SME dashboard for a guest house with a Murabahah being repaid, a Mudarabah under review and one rejected request. It shows the amounts raised and outstanding, the next payment due, the requests by status and the date of the next KYC review, which here is due soon.',
        });
        await page.context().close();
    }

    if (part('dashboard')) {
        page = await session('ahmed.faisal@example.com');
        await open(page, '/borrower/campaigns/32');
        await snap(page, {
            file: '4.6.1/53-sme-request-funding-progress',
            role: 'SME',
            fr: 'FR6, FR10',
            caption:
                'An SME’s live request from the borrower’s side, while investors are pledging. The funding ring shows the share of the target raised, with the amount raised, the number of investors and the days left. Funding is all-or-nothing: the money reaches the business only if the target is met by the deadline; otherwise every pledge is refunded.',
        });
        await page.context().close();
    }

    if (part('mudarabah')) {
        page = await session('ali.nizar@example.com', { mode: 'shariah' });
        await open(page, '/borrower/campaigns/16');
        await snap(page, {
            file: '4.6.1/54-sme-mudarabah-capital-account',
            role: 'SME',
            fr: 'FR8, FR11',
            caption:
                'A Mudarabah being repaid, from the business’s side. Instead of a fixed schedule it has a capital account and periodic business reports: each report declares revenue and costs, and the investors’ share of any profit is paid out once an administrator approves it. A genuine loss reduces the capital, and a later profit restores it first.',
        });
        await page.context().close();

        page = await session('sme1@amanah.test', { mode: 'shariah' });
        await open(page, '/borrower/campaigns/23/reports/create');
        await page.fill('#revenue', '48,500');
        await page.fill('#costs', '36,200');
        await page.locator('#document').setInputFiles(sample('SAMPLE-business-report-document.pdf'));
        await waitUploaded(page);
        await snap(page, {
            file: '4.6.1/55-sme-mudarabah-period-report',
            role: 'SME',
            fr: 'FR8, FR11',
            caption:
                'The period report form for a Mudarabah. The business enters the period’s revenue and costs and the capital it is returning, and attaches a supporting document, which is required. The form previews what approval would do: the profit, the investors’ share at the agreed ratio, and any change to the capital account.',
        });
        await next(page, /^Submit report/, { keepToasts: true });
        await snap(page, {
            file: '4.6.1/56-sme-mudarabah-report-submitted',
            toasts: true,
            role: 'SME',
            fr: 'FR8, FR11',
            caption:
                'The campaign after the period report is sent. The report waits for an administrator, who checks it against the supporting document; no money moves until it is approved. A Mudarabah is never marked late for a missing fixed payment, because it has none.',
        });
        await page.context().close();
    }

    if (part('model')) {
        // A request graded by the business-loan model (PB-67), as an investor sees it.
        page = await session('investor@example.com');
        await open(page, '/investor/campaigns/32');
        await snap(page, {
            file: '4.6.1/57-individual-campaign-sme-model',
            role: 'Individual (investing)',
            fr: 'FR3, FR4, FR5',
            caption:
                'An SME campaign as an investor sees it. Its grade comes from the second model, trained on US Small Business Administration loans, and is labelled "Business risk (model)", next to "Business health (rules)", the platform’s own six checks on the business’s figures. Its factors are worded for a business rather than a person.',
        });
        await snap(page, {
            file: '4.6.1/58-individual-sme-risk-explanation',
            role: 'Individual (investing)',
            el: card(page, 'Risk assessment'),
            fr: 'FR4, FR5',
            caption:
                'The risk assessment panel of an SME campaign. The business-loan model’s grade and factors sit beside the rule-based business health checks, and an "Indicative only" note gives the specific reason the grade should be read with care: here the sector was not assessed, because the training data had too few comparable loans, so that factor is shown as "Not assessed" rather than as raising or lowering the risk.',
        });
        await page.context().close();
    }
};
