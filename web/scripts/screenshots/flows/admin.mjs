// The administrator: overview, the three review queues, review pages, the credit report panel in
// every state, approving despite a flag, Shariah rules, payments, users, audit log, reports, search.
import { FLOWS, card, open, part, session, settle, sleep, snap, variantReport, waitUploaded } from '../capture.mjs';
import { NEW_SME } from './sme.mjs';

// Failing credit-report variants uploaded through Update KYC by the UAT testers (dummy reports for
// their A99xxxx IDs). The seeded demo already has overdue, name-mismatch and undeclared-debt.
const VARIANTS = [
    ['borrower1@amanah.test', 'id-mismatch', '/individual/kyc/documents', 'the national ID number on the report differs from the one on the account'],
    ['borrower2@amanah.test', 'stale', '/individual/kyc/documents', 'the report was generated more than 30 days before it was uploaded'],
    ['borrower3@amanah.test', 'dob-mismatch', '/individual/kyc/documents', 'the date of birth on the report differs from the one on the account'],
    ['borrower4@amanah.test', 'non-performing', '/individual/kyc/documents', 'the report lists a non-performing facility'],
    ['sme2@amanah.test', 'suit-or-dishonour', '/borrower/kyc/documents', 'the report records a court suit or a dishonoured cheque'],
    ['sme3@amanah.test', 'scanned', '/borrower/kyc/documents', 'the PDF is a scanned image, so no text could be read from it'],
];

/** Wait until a credit report panel on the page has finished checking. */
async function checked(page) {
    for (let i = 0; i < 24; i++) {
        const panel = card(page, 'Credit report', 3);
        const text = (await panel.count()) ? await panel.innerText() : '';
        if (/No manual review needed|Manual review needed|Couldn’t check/.test(text) && !/^\s*Checking/m.test(text)) return;
        await sleep(2500);
        await page.reload({ waitUntil: 'networkidle' });
    }
    throw new Error(`The credit report on ${page.url()} was still being checked after a minute`);
}

async function firstLink(page, path, selector) {
    await open(page, path);
    const href = await page.locator(selector).first().getAttribute('href');
    await open(page, href.replace(/^https?:\/\/[^/]+/, ''));
}

FLOWS.admin = async () => {
    let page;
    const names = {};
    if (part('variants')) {
        for (const [email, variant, path] of VARIANTS) {
            page = await session(email);
            names[email] = await page.evaluate(() => document.querySelector('[id^="radix-"][aria-haspopup]')?.innerText.split('\n')[1]?.trim());
            await open(page, path);
            await page.locator('#file-credit_report').setInputFiles(variantReport(email, variant));
            await waitUploaded(page);
            await sleep(1500);
            await page.context().close();
        }
    }

    page = await session('admin@example.com');

    if (part('overview')) {
        await open(page, '/admin');
        await snap(page, {
            file: '4.6.1/59-admin-overview',
            role: 'Administrator',
            fr: 'FR13',
            caption:
                'The administrator’s overview. It counts the work waiting in each review queue, summarises the platform’s money (wallets, escrow, amounts raised and repaid) with charts, shows the ledger health check and lists overdue repayments. Every figure links to the list it summarises, and the overview can be exported as CSV.',
        });
        await open(page, '/admin/verifications');
        await snap(page, {
            file: '4.6.1/60-admin-verification-queue',
            role: 'Administrator',
            fr: 'FR1',
            caption:
                'The verification queue lists accounts that have finished set-up and wait for an administrator. Each row shows the account type, when it was submitted and the status of its credit report check. The shared filter bar searches by name and filters by account type and by credit report status.',
        });
        await open(page, '/admin/kyc-updates');
        await snap(page, {
            file: '4.6.1/61-admin-kyc-update-queue',
            role: 'Administrator',
            fr: 'FR1',
            caption:
                'The KYC update queue lists changes users have made to their verified details or documents, including replaced credit reports. The Credit report column shows at a glance which updates need manual review, and can be sorted and filtered so those are dealt with first.',
        });
        await open(page, '/admin/campaigns');
        await snap(page, {
            file: '4.6.1/62-admin-campaign-queue',
            role: 'Administrator',
            fr: 'FR4, FR13',
            caption:
                'The campaign queue, on its "Awaiting review" tab. Each request shows the borrower, contract, amount, risk grade and the credit report status, so a reviewer can see at once which requests have a report needing manual review. Further tabs list live, funded, repaying, completed and closed campaigns.',
        });
    }

    if (part('verification')) {
        await firstLink(page, `/admin/verifications?search=${encodeURIComponent(NEW_SME.name)}`, 'a[href*="/admin/verifications/"]');
        await checked(page);
        await snap(page, {
            file: '4.6.1/63-admin-verification-review',
            role: 'Administrator',
            fr: 'FR1, NFR1',
            caption:
                'The verification review of a new SME, in full. The administrator compares the declared details with each uploaded document, ticks that the date of birth matches the ID, and sees the result of the automatic credit report checks. The decision (approve, or reject with a reason the user sees) is recorded in the audit log.',
        });
        await snap(page, {
            file: '4.6.1/64-admin-credit-report-clear',
            role: 'Administrator',
            el: card(page, 'Credit report', 3),
            fr: 'FR1, NFR1',
            caption:
                'The credit report panel when every check passes: "No manual review needed". Each of the eight checks (readable, fresh, unique report number, name, date of birth, national ID, credit findings and declared commitments) is marked Pass with its values in words, followed by the report number, its date, open facilities, monthly instalments and a 24-month days-past-due strip. A note says the checks compare the report with the application and cannot prove that MMA issued it.',
        });
    }

    if (part('campaign')) {
        await open(page, '/admin/campaigns/56');
        await checked(page);
        await snap(page, {
            file: '4.6.1/65-admin-campaign-review',
            role: 'Administrator',
            fr: 'FR4, FR5, FR10, FR13',
            caption:
                'The campaign review page in full, for an SME request. The evidence comes first: the credit report checks, the finances, the business figures and the borrower’s credit-history answers to check against the report. Then the assessment (the business-loan model’s grade and the rule-based business health checks), the reviewer notes, and the decision.',
        });
        await snap(page, {
            file: '4.6.1/66-admin-credit-report-undeclared-debt',
            role: 'Administrator',
            el: card(page, 'Credit report', 3),
            fr: 'FR1, NFR1',
            caption:
                'The credit report panel showing "Manual review needed" because the report lists repayments the borrower did not declare: the monthly instalments on the report are above the larger of MVR 500 or 10% over what the application declared. The failing check states both figures, so the reviewer knows what to look for.',
        });
        await snap(page, {
            file: '4.6.1/67-admin-assessment-business-model',
            role: 'Administrator',
            el: page.locator('#assessment-heading').locator('xpath=ancestor::section[1]'),
            fr: 'FR4, FR5',
            caption:
                'The assessment of an SME request on the admin review page. It shows "Business risk (model)" from the business-loan model with its factors, the "Indicative only" notes that explain why the grade should be read with care, and the rule-based business health checks with each check’s result in a sentence.',
        });
        await page.getByRole('radio', { name: /^Approve/ }).click();
        await page.locator('#credit_report_note').waitFor();
        await page.fill(
            '#credit_report_note',
            'The undeclared facility is the delivery van financing shown in the business bank statements for September and October.',
        );
        await snap(page, {
            file: '4.6.1/68-admin-approve-despite-flag',
            role: 'Administrator',
            el: card(page, 'Decision'),
            fr: 'FR13, NFR4',
            caption:
                'Approving a request whose credit report needs manual review. Approval is allowed, because nothing is approved or refused automatically, but the administrator must first write a note of 10 to 500 characters on what was checked. The note is stored with the decision and in the audit log.',
        });
        await page
            .getByRole('button', { name: /^Approve/ })
            .last()
            .click();
        const dialog = page.locator('[role="dialog"], [role="alertdialog"]').first();
        await dialog.waitFor();
        await snap(page, {
            file: '4.6.1/69-admin-approve-confirm',
            role: 'Administrator',
            viewportOnly: true,
            fr: 'FR13',
            caption:
                'The confirmation before an approval takes effect. It names the request and the funding deadline the campaign will get, because approving opens it to investors at once. The administrator can still go back; on confirming, the decision and the credit report note are recorded.',
        });
        await dialog.getByRole('button', { name: /^Approve/ }).click();
        await dialog.waitFor({ state: 'detached' });
        await settle(page);

        for (const [n, id, variant, why] of [
            ['70', 44, 'overdue', 'the report shows a facility with payments overdue'],
            ['71', 60, 'name-mismatch', 'the name on the report differs from the name on the account'],
        ]) {
            await open(page, `/admin/campaigns/${id}`);
            await checked(page);
            await snap(page, {
                file: `4.6.1/${n}-admin-credit-report-${variant}`,
                role: 'Administrator',
                el: card(page, 'Credit report', 3),
                fr: 'FR1, NFR1',
                caption: `The credit report panel showing "Manual review needed" because ${why}. The check that needs attention is marked Check, with the value from the report and the value from the application side by side, while the checks that passed stay visible underneath. The administrator can open the PDF or re-run the checks.`,
            });
        }
    }

    if (part('kyc')) {
        let n = 72;
        for (const [email, variant, , why] of VARIANTS) {
            const name = names[email] ?? (await nameOf(page, email));
            await firstLink(page, `/admin/kyc-updates?search=${encodeURIComponent(name)}`, 'a[href*="/admin/kyc-updates/"]');
            await checked(page);
            if (n === 72) {
                await snap(page, {
                    file: '4.6.1/72-admin-kyc-update-review',
                    role: 'Administrator',
                    fr: 'FR1',
                    caption:
                        'A KYC update waiting for review, after a borrower replaced their credit report. The page shows what changed against the verified record, with the new document and its automatic credit report checks. Until the update is decided, the verified details stay in force, and the borrower’s review is on hold.',
                });
                n++;
            }
            await snap(page, {
                file: `4.6.1/${n}-admin-credit-report-${variant}`,
                role: 'Administrator',
                el: card(page, 'Credit report', 3),
                fr: 'FR1, NFR1',
                caption: `The credit report panel on a KYC update, showing "Manual review needed" because ${why}. Every check is marked Pass or Check, with both values written out, and nothing is approved or refused automatically: the panel tells the administrator where to look, and the decision stays with them.`,
            });
            n++;
        }
    }

    if (part('governance')) {
        await open(page, '/admin/shariah-rules');
        await snap(page, {
            file: '4.6.1/79-admin-shariah-rules',
            role: 'Administrator',
            fr: 'FR8, NFR4',
            caption:
                'The Shariah rules settings. The administrator switches Murabahah and Mudarabah on or off and chooses which sectors may raise money under a Shariah contract. Each save creates a new numbered version of the rules, with its history kept, and the platform checks requests, pledges and repayments against the version in force.',
        });
        await open(page, '/admin/payments');
        await snap(page, {
            file: '4.6.1/80-admin-payments',
            role: 'Administrator',
            fr: 'FR11, FR13',
            caption:
                'The payments overview lists every instalment across the platform with its campaign, due date, amount and status, with overdue ones highlighted. It can be filtered by status and contract and exported as CSV, so the administrator can follow up late payments without opening each campaign.',
        });
        await open(page, '/admin/users');
        await snap(page, {
            file: '4.6.1/81-admin-users',
            role: 'Administrator',
            fr: 'FR1, NFR1',
            caption:
                'The user list shows every account with its type, verification status and what it can do (invest, borrow, or both for an Individual). It is searchable and filterable through the shared filter bar, and each row opens the account’s page.',
        });
        await firstLink(page, '/admin/users?type=individual&status=verified', 'a[href*="/admin/users/"]');
        await snap(page, {
            file: '4.6.1/82-admin-user-detail',
            role: 'Administrator',
            fr: 'FR1, NFR1, NFR4',
            caption:
                'An account’s page for the administrator: identity and verification, KYC review dates, the investing and borrowing sides, wallet summary and recent activity. From here an administrator can suspend or reinstate the account with a reason; suspending ends its sessions and blocks sign-in, and both actions are audited.',
        });
        await open(page, '/admin/audit-log');
        await snap(page, {
            file: '4.6.1/83-admin-audit-log',
            role: 'Administrator',
            fr: 'NFR4',
            caption:
                'The audit log, a read-only record of every critical action: sign-ins and failed attempts, verification and campaign decisions, Shariah rule changes, payments, credit report checks and overrides. Entries can be filtered by action, actor and date. Nothing in the interface can edit or delete an entry.',
        });
        await firstLink(page, '/admin/audit-log', 'a[href*="/admin/audit-log/"]');
        await snap(page, {
            file: '4.6.1/84-admin-audit-entry',
            role: 'Administrator',
            fr: 'NFR4',
            caption:
                'One audit log entry in full: the action, who did it and when, the record it concerns and the details recorded with it, such as the values before and after. Personal values in the details are kept out of the log or encrypted.',
        });
    }

    if (part('reports')) {
        await open(page, '/admin/reports');
        await snap(page, {
            file: '4.6.1/85-admin-business-reports',
            role: 'Administrator',
            fr: 'FR8, FR11',
            caption:
                'The business reports list shows every Mudarabah period report, with the reports waiting for a decision first. Each row gives the campaign, the period, the declared profit or loss and the status, and the list uses the shared search and filter bar.',
        });
        await firstLink(page, '/admin/reports?status=submitted', 'a[href*="/admin/reports/"]');
        await snap(page, {
            file: '4.6.1/86-admin-business-report-review',
            role: 'Administrator',
            fr: 'FR8, FR11',
            caption:
                'Reviewing a Mudarabah period report. The administrator sees the declared revenue and costs, the supporting document and what approval would do: the investors’ share of the profit at the agreed ratio, the business’s share and any change to the capital account. Rejecting needs a reason the business sees.',
        });
    }

    if (part('search')) {
        await open(page, '/search?q=dive');
        await snap(page, {
            file: '4.6.1/87-admin-global-search',
            role: 'Administrator',
            fr: 'FR13',
            caption:
                'The administrator’s search results for "dive", which find records of more than one kind (here a campaign and an account). An administrator’s search covers the whole platform (users, campaigns, instalments, pledges and wallet movements) grouped by kind, while a user’s search covers only their own records, the marketplace and the pages they can use.',
        });
    }
    await page.context().close();
};

async function nameOf(page, email) {
    await open(page, `/admin/users?search=${encodeURIComponent(email)}`);
    return (await page.locator('a[href*="/admin/users/"]').first().innerText()).trim();
}
