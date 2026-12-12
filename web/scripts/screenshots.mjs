// Rendered-page checks and report screenshots (PB-51; four themes since PB-55; axe-only mode
// for the testing and evidence policy, see CLAUDE.md and web/README.md).
//
//   1. DB_DATABASE=shariah_p2p_screenshots php artisan migrate:fresh --seed --seeder=ScreenshotSeeder --force
//   2. DB_DATABASE=shariah_p2p_screenshots php artisan serve --port=8010
//   3. npm run build, then one of (from web/):
//
//      npm run check:a11y -- onboarding-borrower-profile admin-queue
//          Axe-only, for an item that changed pages or styling: only the named pages, light
//          conventional, no screenshots saved. Quick.
//
//      npm run screenshots -- --out=/path/outside/the/repo
//          Full mode, once in Sprint 5 (PB-56): every page at 1440, 820 and 390 px in all four
//          themes, with full-page screenshots, the mode-switch and theme-toggle round trips and
//          the focus-ring shots.
//
// Options (both modes):
//   <page names>      limit the run to these pages (required with --axe-only; see PAGES below)
//   --theme=<list>    comma-separated: conventional, shariah, conventional-dark, shariah-dark
//                     (default: conventional with --axe-only, all four otherwise)
//   --out=<dir>       where screenshots go (default docs/report-notes/screenshots/design-system/,
//                     git-ignored); Sprint 5 report screenshots are saved outside the repo
//   --all             with --axe-only: every page instead of named ones (REDESIGN-1)
//   --widths=<list>   comma-separated viewport widths (default 1440,820,390)
//   --axe-widths=<list> the widths axe runs at, of those checked (default 1440,390: during
//                     development 820 gets the layout checks only); PB-56's full run uses
//                     --axe-widths=1440,820,390
//   --axe-json=<file> also write every axe run and its violations (with their impact) to this
//                     JSON file, for the PB-56 evidence (docs/report/context/testing/axe-full/)
//   --motion=full     run with motion on, waiting for animations to settle before each check
//                     (REDESIGN-3). Without it every page is loaded with prefers-reduced-motion:
//                     reduce, so charts, rings and counters render at their final values and
//                     axe never sees a half-drawn chart.
//
// For every page and width it fails on a console error, an uncaught exception, a horizontal
// scrollbar (at 390 px, anything on the page that scrolls sideways: checkPhoneScroll), text
// squeezed to one letter per line or the funding ring overlapping its figures (checkLayout), a
// value running out of its place in a description list (checkDescriptionLists), on the
// dashboards and other StatCard pages text in a card overlapping other text or a figure running
// out of its column (checkStatText; the <page>-large-amounts pages repeat it with every amount at
// MVR 99,999,999.99), and at 1440 and 390 px runs axe-core's WCAG 2.2 A/AA rules (contrast of the
// real rendered text included). Exits with code 1 if any check fails.
import { mkdirSync, readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer-core';

const require = createRequire(import.meta.url);
const BASE = process.env.SCREENSHOT_URL ?? 'http://127.0.0.1:8010';
const CHROME = process.env.CHROME_PATH ?? '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const PASSWORD = 'Demo#2026';
const DEFAULT_WIDTHS = [1440, 820, 390];

// Every palette the design system defines: name → [data-mode, data-theme].
const ALL_THEMES = {
    conventional: ['conventional', 'light'],
    shariah: ['shariah', 'light'],
    'conventional-dark': ['conventional', 'dark'],
    'shariah-dark': ['shariah', 'dark'],
};

const args = process.argv.slice(2);
const option = (name) =>
    args
        .find((arg) => arg.startsWith(`--${name}=`))
        ?.split('=')
        .slice(1)
        .join('=');
const AXE_ONLY = args.includes('--axe-only');
const ALL = args.includes('--all');
const ONLY = args.filter((arg) => !arg.startsWith('--')); // page names to limit the run
const WIDTHS = option('widths') ? option('widths').split(',').map(Number) : DEFAULT_WIDTHS;
const AXE_WIDTHS = option('axe-widths') ? option('axe-widths').split(',').map(Number) : [1440, 390].filter((width) => WIDTHS.includes(width));
const FULL_MOTION = option('motion') === 'full';
const AXE_JSON = option('axe-json');
/** Every axe run, for --axe-json: { where, violations: [{ id, impact, help, nodes, targets }] }. */
const axeRuns = [];
// PB-65: --rail=expanded checks every portal page with the rail expanded (each account's saved
// choice is set to expanded after signing in); --rail=collapsed saves collapsed. Without it, each
// account keeps its saved choice (collapsed in a fresh database).
const RAIL = ['expanded', 'collapsed'].includes(option('rail')) ? option('rail') : null;
// Every page is emulated with this preference (and the colour scheme the check needs).
const motion = { name: 'prefers-reduced-motion', value: FULL_MOTION ? 'no-preference' : 'reduce' };
const colourScheme = (value) => [motion, { name: 'prefers-color-scheme', value }];
if (WIDTHS.some((width) => !Number.isInteger(width) || width < 320)) {
    console.error('--widths takes whole pixel widths of 320 or more, e.g. --widths=1440,390.');
    process.exit(2);
}
if (AXE_WIDTHS.some((width) => !WIDTHS.includes(width))) {
    console.error('--axe-widths must be among the --widths checked, e.g. --widths=1440,820,390 --axe-widths=1440,820,390.');
    process.exit(2);
}
const OUT = option('out') ? `${resolve(option('out'))}/` : fileURLToPath(new URL('../../docs/report-notes/screenshots/design-system/', import.meta.url));

const themeNames = (option('theme') ?? (AXE_ONLY ? 'conventional' : Object.keys(ALL_THEMES).join(','))).split(',').map((name) => name.trim());
for (const name of themeNames) {
    if (!ALL_THEMES[name]) {
        console.error(`Unknown theme "${name}". Use: ${Object.keys(ALL_THEMES).join(', ')}.`);
        process.exit(2);
    }
}
// [data-mode, data-theme, label used in file names and messages]
const THEMES = themeNames.map((name) => [...ALL_THEMES[name], name]);

// PB-46: the screenshot database is the demo platform (ScreenshotSeeder), so most of these are
// the demo's own characters; the onboarding accounts exist only in the screenshot data.
const ACCOUNTS = {
    guest: null,
    borrower: 'onboarding-borrower@example.com', // part-way through onboarding
    investor: 'investor@example.com',
    shariahInvestor: 'shariah-investor@example.com', // a KYC update waiting for review
    newInvestor: 'hassan.nizam@example.com',
    verifiedInvestor: 'verified-investor@example.com',
    onboardingInvestor: 'onboarding-investor@example.com',
    readyBorrower: 'ready-borrower@example.com', // an Individual at the review step
    smeFinances: 'sme-finances@example.com', // ACCOUNTS-1: an SME at the finance step
    smeDocuments: 'sme-documents@example.com', // PB-69: an SME at the documents step, slots empty
    verifiedIndividual: 'verified-individual@example.com', // ACCOUNTS-1: neither side on yet
    verifiedBorrower: 'sme@example.com', // requests in every state, a repaying Murabahah
    twoSided: 'borrower@example.com', // ACCOUNTS-2: an Individual who invests and borrows
    mudarabahBorrower: 'ali.nizar@example.com', // PB-70: an SME with the food truck, a Mudarabah with reports
    reportDue: 'sme1@amanah.test', // PB-70: an SME whose next Mudarabah report is due
    borrowingIndividual: 'abdulla.rasheed@example.com', // ACCOUNTS-2: an Individual who only borrows
    prohibitedSectorBorrower: 'prohibited-sector-borrower@example.com', // PB-32
    noBirthDate: 'no-date-of-birth@example.com', // PB-69: an older account without a date of birth
    liveBorrower: 'ahmed.faisal@example.com', // an SME with a request raising funds (its funding details)
    admin: 'admin@example.com',
};

const PAGES = [
    // The public landing page (PB-64), for a guest and for a signed-in user ("Go to dashboard").
    ['guest', 'landing', '/'],
    ['investor', 'landing-signed-in', '/'],
    ['guest', 'login', '/login'],
    ['guest', 'register', '/register'],
    ['guest', 'register-financing', '/register?intent=financing'], // ACCOUNTS-1: both account types, with the hint
    ['guest', 'forgot-password', '/forgot-password'],
    ['guest', 'reset-password', '/reset-password/sample-token?email=aishath%40example.com'],
    ['borrower', 'borrower-portal', '/borrower'],
    // The onboarding wizard (PB-53), one page per step and state. ACCOUNTS-1: an SME's wizard
    // under /borrower, an Individual's (identity only) under /individual.
    ['borrower', 'onboarding-borrower-profile', '/borrower/onboarding/profile'],
    ['borrower', 'onboarding-borrower-address', '/borrower/onboarding/address'],
    ['smeFinances', 'onboarding-borrower-finances', '/borrower/onboarding/finances'],
    ['readyBorrower', 'onboarding-individual-documents', '/individual/onboarding/documents'],
    ['readyBorrower', 'onboarding-individual-review', '/individual/onboarding/review'],
    ['newInvestor', 'onboarding-individual-profile', '/individual/onboarding/profile'],
    ['onboardingInvestor', 'onboarding-individual-documents-empty', '/individual/onboarding/documents'],
    ['smeDocuments', 'onboarding-sme-documents', '/borrower/onboarding/documents'],
    // PB-65: Settings for each account type (Change password is in its Security section), the
    // legal pages, and the password confirmation before Download my data.
    ['investor', 'settings-individual', '/individual/settings'],
    // PB-69: an older account is asked for its date of birth once (the prompt, and its page).
    ['noBirthDate', 'date-of-birth-prompt', '/individual'],
    ['noBirthDate', 'account-date-of-birth', '/account/date-of-birth'],
    ['verifiedBorrower', 'settings-sme', '/borrower/settings'],
    ['admin', 'settings-admin', '/admin/settings'],
    ['guest', 'legal-terms', '/terms'],
    ['guest', 'legal-privacy', '/privacy'],
    ['guest', 'legal-risk-disclosure', '/risk-disclosure'],
    ['investor', 'confirm-password', '/confirm-password'],
    // PB-37, PB-38: the dashboards and the Investments list. ACCOUNTS-1: an Individual's home has
    // both sides (an investor, a new one, one who borrows), an SME's is the borrower dashboard.
    ['investor', 'individual-dashboard-investing', '/individual'],
    ['verifiedInvestor', 'individual-dashboard-empty', '/individual'],
    ['borrowingIndividual', 'individual-dashboard-borrowing', '/individual'],
    ['twoSided', 'individual-dashboard-both', '/individual'], // ACCOUNTS-2: both sides, charts and history
    ['twoSided', 'individual-history', '/individual/history'], // ACCOUNTS-2: the full activity history
    ['verifiedIndividual', 'individual-dashboard-nothing-on', '/individual'],
    ['investor', 'investor-investments', '/investor/investments'],
    ['verifiedBorrower', 'borrower-dashboard', '/borrower'],
    // PB-63: the cash flow calendar (an investor with distributions, a repaying SME, a Mudarabah).
    ['investor', 'individual-cash-flow', '/individual/cash-flow'],
    ['verifiedBorrower', 'borrower-cash-flow', '/borrower/cash-flow'],
    ['mudarabahBorrower', 'borrower-cash-flow-mudarabah', '/borrower/cash-flow'],
    // ACCOUNTS-1: switching a side on, and the screen a side that is off shows instead.
    ['verifiedIndividual', 'start-investing', '/individual/start-investing'],
    ['verifiedIndividual', 'apply-for-financing', '/individual/apply-for-financing'],
    ['borrowingIndividual', 'side-locked-invest', '/investor/campaigns'],
    ['investor', 'side-locked-borrow', '/borrower/campaigns'],
    ['newInvestor', 'side-locked-unverified', '/individual/start-investing'],
    ['newInvestor', 'individual-portal-setup', '/individual'],
    ['admin', 'admin-portal', '/admin'],
    ['admin', 'admin-queue', '/admin/verifications'],
    ['admin', 'admin-review', null], // the first queue row's review page, found at run time
    ['borrower', 'borrower-campaign-create-unverified', '/borrower/campaigns/create'],
    ['borrower', 'borrower-campaigns-blocked', '/borrower/campaigns'], // fix/financing-gate: the list names the missing step
    ['verifiedBorrower', 'borrower-campaigns', '/borrower/campaigns'],
    ['verifiedBorrower', 'borrower-campaign-create', '/borrower/campaigns/create'],
    ['prohibitedSectorBorrower', 'borrower-campaign-create-prohibited-sector', '/borrower/campaigns/create'], // PB-32: Shariah cards switched off
    ['verifiedBorrower', 'borrower-campaign-show', null],
    ['liveBorrower', 'borrower-campaign-live', null], // the funding ring and its details
    ['verifiedBorrower', 'borrower-schedule', null], // PB-34: a paid-out Murabahah with its chart and timeline; PB-35: its repayment card
    ['mudarabahBorrower', 'borrower-mudarabah', null], // PB-29: a Mudarabah's capital account and business reports
    ['reportDue', 'borrower-report-form', null], // PB-29: the business report form
    ['investor', 'marketplace', '/investor/campaigns'],
    ['investor', 'marketplace-campaign', null], // PB-17: the first card's campaign page (PB-19: with the pledge form)
    ['investor', 'individual-wallet', '/individual/wallet'], // PB-18
    ['investor', 'pledged-campaign', null], // PB-19, PB-20: a campaign the investor funded, from the wallet history's link
    ['verifiedBorrower', 'borrower-wallet', '/borrower/wallet'],
    ['admin', 'admin-campaigns', '/admin/campaigns'],
    ['admin', 'admin-campaigns-live', '/admin/campaigns?tab=live'], // PB-68: another status tab of the dense table
    ['admin', 'admin-search', '/search?q=an'], // PB-68: global search with several matches (PB-71: at /search)
    ['investor', 'individual-search', '/search?q=pl'], // PB-71: a user's search page, their records, marketplace and pages
    ['admin', 'admin-campaign-review', null],
    // PB-67: an SME request on the business-loan model with both "Indicative only" notes and a
    // sector not assessed, for the admin and on the marketplace.
    ['admin', 'admin-campaign-review-sme', null],
    ['investor', 'marketplace-campaign-sme', null],
    ['admin', 'admin-reports', '/admin/reports'], // PB-29
    ['admin', 'admin-report-review', null], // PB-29: a report waiting for a decision
    // PB-62: Update KYC (its hub and section pages) and the admin's KYC update queue.
    ['verifiedBorrower', 'borrower-kyc', '/borrower/kyc'],
    ['verifiedBorrower', 'borrower-kyc-finances', '/borrower/kyc/finances'],
    ['verifiedBorrower', 'borrower-kyc-business', '/borrower/kyc/business'],
    ['verifiedBorrower', 'borrower-kyc-documents', '/borrower/kyc/documents'],
    ['shariahInvestor', 'individual-kyc', '/individual/kyc'], // an update waiting for review
    ['shariahInvestor', 'individual-kyc-documents', '/individual/kyc/documents'],
    ['twoSided', 'individual-kyc-finances', '/individual/kyc/finances'], // ACCOUNTS-1: once borrowing is on
    ['admin', 'admin-kyc-updates', '/admin/kyc-updates'],
    ['admin', 'admin-kyc-update-review', null],
    ['admin', 'admin-shariah-rules', '/admin/shariah-rules'], // PB-32
    ['admin', 'admin-users', '/admin/users'], // PB-43
    ['admin', 'admin-user', null], // PB-43: an investor's account page, with its actions
    ['admin', 'admin-audit-log', '/admin/audit-log'], // PB-41
    ['admin', 'admin-audit-entry', null], // PB-41: the newest entry
    ['admin', 'admin-payments', '/admin/payments'], // PB-40
    ['admin', 'admin-campaign-funding', null], // PB-40: a repaying campaign's funding and pledges
    ['guest', 'design-preview', '/dev/design'],
    // PB-71: each portal's dashboard with the command palette open, empty (its quick links) and
    // with results (PALETTE below has the text typed into it).
    ['admin', 'admin-portal-palette', '/admin'],
    ['admin', 'admin-portal-palette-results', '/admin'],
    ['investor', 'individual-dashboard-palette', '/individual'],
    ['investor', 'individual-dashboard-palette-results', '/individual'],
    ['verifiedBorrower', 'borrower-dashboard-palette', '/borrower'],
    ['verifiedBorrower', 'borrower-dashboard-palette-results', '/borrower'],
    // The error pages (ErrorPages): the public layout for a guest, the portal for someone signed
    // in. 419, 500 and 503 can't be caused on purpose, so /dev/errors raises them (local only).
    ['guest', 'error-404', '/no-such-page'],
    ['investor', 'error-404-signed-in', '/individual/no-such-page'],
    ['investor', 'error-403', '/admin'],
    ['guest', 'error-419', '/dev/errors/419'],
    ['investor', 'error-419-signed-in', '/dev/errors/419'],
    ['guest', 'error-500', '/dev/errors/500'],
    ['admin', 'error-500-signed-in', '/dev/errors/500'],
    ['guest', 'error-503', '/dev/errors/503'],
];

// Who sees each error page, from PAGES.
const ERROR_ACCOUNT = Object.fromEntries(PAGES.filter(([, page]) => page.startsWith('error-')).map(([account, page]) => [page, account]));

// The error pages answer with their status: Chrome logs it as a console error ("Failed to load
// resource"), which is expected there and only there. Any other status fails the check.
const ERROR_STATUS = {
    'error-404': 404,
    'error-404-signed-in': 404,
    'error-403': 403,
    'error-419': 419,
    'error-419-signed-in': 419,
    'error-500': 500,
    'error-500-signed-in': 500,
    'error-503': 503,
};

// PB-71: pages checked with the command palette open (Ctrl K), and the text typed into it ('' for
// the empty palette's quick links). Each must show at least one result.
const PALETTE = {
    'admin-portal-palette': '',
    'admin-portal-palette-results': 'an',
    'individual-dashboard-palette': '',
    'individual-dashboard-palette-results': 'pl',
    'borrower-dashboard-palette': '',
    'borrower-dashboard-palette-results': 'in',
};

// Every page with StatCards or dashboard cards: checkStatText runs on these (elsewhere text is
// sometimes laid over text by design, like the landing page's sample cards). Each is checked a
// second time as <name>-large-amounts with every amount the server sent changed to LARGE_AMOUNT:
// a figure must fit whatever its size.
const LARGE_AMOUNT = '99999999.99';
const STAT_PAGES = [
    'admin-portal',
    'individual-dashboard-investing',
    'individual-dashboard-empty',
    'individual-dashboard-borrowing',
    'individual-dashboard-both',
    'individual-dashboard-nothing-on',
    'borrower-dashboard',
    'individual-cash-flow',
    'borrower-cash-flow',
    'borrower-kyc',
    'individual-kyc',
];
for (const name of STAT_PAGES) {
    const [account, , path] = PAGES.find(([, page]) => page === name);
    PAGES.push([account, `${name}-large-amounts`, path]);
}

// Pages whose URL is the first matching link on another page, found at run time, with an
// optional suffix added to its path.
const FIRST_LINK = {
    'admin-review': ['/admin/verifications', 'a[href*="/admin/verifications/"]'],
    'admin-campaign-review': ['/admin/campaigns', 'a[href*="/admin/campaigns/"]'],
    'admin-campaign-review-sme': ['/admin/campaigns?search=tricycles', 'a[href*="/admin/campaigns/"]'],
    'marketplace-campaign-sme': ['/investor/campaigns?search=Hydroponic', 'a[href*="/investor/campaigns/"]'],
    'borrower-campaign-live': ['/borrower/campaigns?status=live', 'a[href*="/borrower/campaigns/"]:not([href$="/create"])'],
    'borrower-campaign-show': ['/borrower/campaigns?status=rejected', 'a[href*="/borrower/campaigns/"]:not([href$="/create"])'],
    'borrower-schedule': ['/borrower/campaigns?status=repaying', 'a[href*="/borrower/campaigns/"]:not([href$="/create"])'],
    'marketplace-campaign': ['/investor/campaigns', 'a[href*="/investor/campaigns/"]'],
    'pledged-campaign': ['/individual/wallet', 'a[href*="/investor/campaigns/"]'],
    'borrower-mudarabah': ['/borrower/campaigns?status=repaying&search=Food', 'a[href*="/borrower/campaigns/"]:not([href$="/create"])'],
    'borrower-report-form': ['/borrower/campaigns?status=repaying&search=Catering', 'a[href*="/borrower/campaigns/"]:not([href$="/create"])', '/reports/create'],
    'admin-report-review': ['/admin/reports?status=submitted', 'a[href*="/admin/reports/"]'],
    'admin-kyc-update-review': ['/admin/kyc-updates', 'a[href*="/admin/kyc-updates/"]'],
    'admin-user': ['/admin/users?type=individual&status=verified', 'a[href*="/admin/users/"]'],
    'admin-audit-entry': ['/admin/audit-log', 'a[href*="/admin/audit-log/"]'],
    'admin-campaign-funding': ['/admin/campaigns?tab=repaying', 'a[href*="/admin/campaigns/"]'],
};

const failures = [];
const fail = (where, message) => {
    failures.push(`${where}: ${message}`);
    console.log(`  FAIL ${where}: ${message}`);
};

async function signIn(browser, email) {
    const context = await browser.createBrowserContext();
    if (!email) return context;

    const page = await context.newPage();
    await page.goto(`${BASE}/login`, { waitUntil: 'networkidle0' });
    await page.type('#email', email);
    // PB-70: the UAT testers have their own password (Testers::PASSWORD).
    await page.type('#password', email.endsWith('@amanah.test') ? 'Uat#2026' : PASSWORD);
    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }), page.click('button[type="submit"]')]);
    if (page.url().endsWith('/login')) throw new Error(`Could not sign in as ${email}`);
    if (RAIL) await saveRail(page, RAIL);
    await page.close();
    return context;
}

/** PB-65: save the account's rail choice (Settings, Appearance) through the real endpoint. */
async function saveRail(page, state) {
    const status = await page.evaluate(async (sidebar) => {
        const token = decodeURIComponent(
            document.cookie
                .split('; ')
                .find((c) => c.startsWith('XSRF-TOKEN='))
                ?.split('=')[1] ?? '',
        );
        const response = await fetch('/account/appearance', {
            method: 'PATCH',
            headers: { 'Content-Type': 'application/json', Accept: 'text/html', 'X-XSRF-TOKEN': token },
            body: JSON.stringify({ sidebar }),
            // The save answers with a redirect back; don't follow it (a PATCH stays a PATCH).
            redirect: 'manual',
        });
        return response.status;
    }, state);
    if (status >= 400) throw new Error(`Could not save the rail as ${state} (${status})`);
}

/**
 * PB-65: the rail's v2 tooltip shows on keyboard focus (a surface-raised pill), "[" expands the
 * rail to 240 px with labels and no tooltips, the choice survives a reload, and "[" collapses it.
 */
async function checkRail(context) {
    const page = await context.newPage();
    await page.emulateMediaFeatures([motion]);
    await page.setViewport({ width: 1440, height: 900 });
    await page.goto(`${BASE}/individual`, { waitUntil: 'networkidle0' });
    await saveRail(page, 'collapsed');
    await page.reload({ waitUntil: 'networkidle0' });
    const width = () => page.evaluate(() => Math.round(document.querySelector('nav[aria-label$="portal"]').getBoundingClientRect().width));
    const tooltip = () =>
        page.evaluate(() => {
            const tip = document.querySelector('[data-radix-popper-content-wrapper] [data-side]');
            return tip ? { text: tip.textContent, raised: tip.className.includes('bg-surface-raised') } : null;
        });

    const collapsed = await width();
    // Keyboard focus: from Overview, Tab to Marketplace.
    await page.focus('nav[aria-label$="portal"] a[aria-label="Overview"]');
    await page.keyboard.press('Tab');
    await new Promise((done) => setTimeout(done, 700));
    const tip = await tooltip();

    await page.evaluate(() => document.activeElement.blur());
    await page.keyboard.press('[');
    await new Promise((done) => setTimeout(done, 1200));
    const expanded = await width();
    const labels = await page.evaluate(() => document.querySelector('nav[aria-label$="portal"]').innerText.toLowerCase().includes('investing'));
    await page.focus('nav[aria-label$="portal"] a[aria-label="Marketplace"]');
    await new Promise((done) => setTimeout(done, 700));
    const tipWhenExpanded = await tooltip();
    await page.reload({ waitUntil: 'networkidle0' });
    const afterReload = await width();
    await page.evaluate(() => document.activeElement?.blur());
    await page.keyboard.press('[');
    await new Promise((done) => setTimeout(done, 1200));
    const collapsedAgain = await width();

    const ok =
        collapsed === 88 && tip?.text === 'Marketplace' && tip.raised && expanded === 240 && labels && tipWhenExpanded === null && afterReload === 240 && collapsedAgain === 88;
    console.log(
        `  ${ok ? 'ok  ' : 'FAIL'} rail: ${collapsed} px with tooltip ${JSON.stringify(tip)}, "[" → ${expanded} px (headings ${labels}, tooltip ${JSON.stringify(tipWhenExpanded)}), ${afterReload} px after reload, "[" → ${collapsedAgain} px`,
    );
    if (!ok) fail('rail', 'tooltip, toggle or saved choice did not behave');
    await page.close();
}

// PB-44: axe-core goes in through DevTools (page.evaluate), not as a <script> tag: the app's CSP
// rightly refuses an inline script without the page's nonce, and the CSP stays on for the check.
const AXE_SOURCE = readFileSync(require.resolve('axe-core'), 'utf8');

async function runAxe(page, where) {
    await page.evaluate(AXE_SOURCE);
    const result = await page.evaluate(async () => {
        // eslint-disable-next-line no-undef
        const r = await axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'] } });
        return r.violations.map((v) => ({
            id: v.id,
            impact: v.impact,
            help: v.help,
            count: v.nodes.length,
            nodes: v.nodes.slice(0, 3).map((n) => `${n.target.join(' ')} ${n.any[0]?.message ?? ''}`),
        }));
    });
    axeRuns.push({ where, violations: result });
    for (const violation of result) {
        fail(where, `axe ${violation.id}: ${violation.help}\n      ${violation.nodes.join('\n      ')}`);
    }
}

/**
 * Layout checks the eye would catch (PB-17 fix): text squeezed into a column so narrow it runs
 * one letter per line, and the funding ring overlapping the figures beside it. Run on every
 * page at every width and theme.
 */
async function checkLayout(page, where) {
    const problems = await page.evaluate(() => {
        const found = [];
        for (const el of document.querySelectorAll('body *')) {
            const text = [...el.childNodes]
                .filter((n) => n.nodeType === Node.TEXT_NODE)
                .map((n) => n.textContent)
                .join('')
                .trim();
            if (text.length < 4) continue;
            const box = el.getBoundingClientRect();
            if (box.height < 4) continue; // not displayed, or screen-reader-only text (1 × 1 px)
            // Faded out on purpose (the collapsed sidebar's labels): nothing to see, nothing to overlap.
            if (!el.checkVisibility({ opacityProperty: true, visibilityProperty: true })) continue;
            const style = getComputedStyle(el);
            const size = parseFloat(style.fontSize);
            const line = parseFloat(style.lineHeight) || size * 1.4;
            if (box.width < 1) {
                // A column squeezed to nothing: its text spills over whatever is beside it.
                found.push(`text "${text.slice(0, 30)}" is in a box 0 px wide`);
            } else if (box.width < size * 1.5 && box.height > line * 2.5) {
                found.push(`vertical text "${text.slice(0, 30)}" (${Math.round(box.width)}×${Math.round(box.height)}px)`);
            }
        }
        // PB-69: nothing in a table cell runs past the cell's edge into its neighbour. Text cut
        // off by an ellipsis is clipped by its own element, so it doesn't count; text that spills
        // is not clipped by anything inside the cell (a title squeezed below its minimum width).
        for (const cell of document.querySelectorAll('td, th')) {
            if (cell.offsetParent === null) continue;
            const edge = cell.getBoundingClientRect();
            if (edge.width < 1) continue;
            for (const el of cell.querySelectorAll('*')) {
                if (el.offsetParent === null || !el.textContent.trim()) continue;
                const box = el.getBoundingClientRect();
                if (box.width < 1 || (box.right <= edge.right + 1 && box.left >= edge.left - 1)) continue;
                let clipped = false;
                for (let parent = el.parentElement; parent && parent !== cell; parent = parent.parentElement) {
                    if (getComputedStyle(parent).overflowX === 'visible') continue;
                    const clip = parent.getBoundingClientRect();
                    if (box.right > clip.right + 1 || box.left < clip.left - 1) clipped = true;
                }
                if (!clipped) {
                    const overrun = Math.round(Math.max(box.right - edge.right, edge.left - box.left));
                    found.push(`"${el.textContent.trim().slice(0, 30)}" runs ${overrun}px out of its table cell into the next one`);
                    break;
                }
            }
        }
        for (const ring of document.querySelectorAll('[role="progressbar"][aria-label^="Funding:"]')) {
            const details = ring.parentElement.querySelector(':scope > [data-funding-details]');
            if (!details) continue; // a ring on its own
            const a = ring.getBoundingClientRect();
            const b = details.getBoundingClientRect();
            const overlap = Math.max(0, Math.min(a.right, b.right) - Math.max(a.left, b.left)) * Math.max(0, Math.min(a.bottom, b.bottom) - Math.max(a.top, b.top));
            if (overlap > 0) found.push(`the funding ring overlaps its details by ${Math.round(overlap)}px²`);
            if (b.width < 120) found.push(`the funding details are only ${Math.round(b.width)}px wide`);
        }
        return found;
    });
    for (const problem of problems) fail(where, problem);
}

/**
 * On a phone nothing scrolls sideways: not the page (checked at every width) and not any part of
 * it, such as a table in its own scroll box, which on a phone means a column a thumb has to find.
 * Two kinds scroll sideways by design and are let through: a row of tabs (role="tablist", the
 * admin campaign statuses; the arrow keys move along it) and a swipe deck that snaps card by card
 * (scroll-snap, the landing page's contract cards).
 */
async function checkPhoneScroll(page, where) {
    const problems = await page.evaluate(() =>
        [...document.querySelectorAll('body *')]
            .filter((el) => el.getAttribute('role') !== 'tablist' && getComputedStyle(el).scrollSnapType === 'none')
            .filter((el) => /auto|scroll/.test(getComputedStyle(el).overflowX) && el.checkVisibility() && el.scrollWidth - el.clientWidth > 1)
            .map((el) => `<${el.tagName.toLowerCase()} class="${String(el.className).slice(0, 50)}"> scrolls sideways by ${el.scrollWidth - el.clientWidth}px`),
    );
    for (const problem of problems) fail(where, problem);
}

/**
 * Every description list, on every page: each value stays inside its own cell, so a long amount
 * never runs into the value beside it (the funding details' "MVR 119,000.00" did, in a list asked
 * for one column that drew two).
 */
async function checkDescriptionLists(page, where) {
    const problems = await page.evaluate(() => {
        const found = new Set();
        for (const list of document.querySelectorAll('dl')) {
            if (!list.checkVisibility({ opacityProperty: true, visibilityProperty: true })) continue;
            for (const cell of list.querySelectorAll(':scope > div > dd, :scope > dd')) {
                const edge = cell.getBoundingClientRect();
                if (edge.width < 1) continue;
                const walker = document.createTreeWalker(cell, NodeFilter.SHOW_TEXT);
                for (let node = walker.nextNode(); node; node = walker.nextNode()) {
                    if (!node.textContent.trim() || node.parentElement.closest('.sr-only')) continue;
                    const range = document.createRange();
                    range.selectNodeContents(node);
                    for (const box of range.getClientRects()) {
                        const over = Math.max(box.right - edge.right, edge.left - box.left);
                        if (box.width > 1 && over > 1) found.add(`"${cell.textContent.trim().slice(0, 40)}" runs ${Math.round(over)}px out of its place in the list`);
                    }
                }
            }
        }
        return [...found];
    });
    for (const problem of problems) fail(where, problem);
}

/**
 * Stat text stays readable: inside a card no text overlaps other text, no figure runs out of its
 * column or its card, and a donut's centre stays inside the ring. Found on the admin overview,
 * where a 40 px "MVR 2,160,238.03" ran over the stat beside it: nothing scrolled sideways and axe
 * saw no problem, so only measuring the text itself catches it. Table cells have checkLayout's own check.
 */
async function checkStatText(page, where) {
    const problems = await page.evaluate(() => {
        const found = new Set();
        const quote = (text) => `"${text.slice(0, 40)}"`;
        // The cards that aren't inside another card.
        const cards = [...document.querySelectorAll('[class*="shadow-card"]')].filter((card) => !card.parentElement.closest('[class*="shadow-card"]'));

        for (const card of cards) {
            const runs = []; // every line of visible text: its words, its element and its box
            const walker = document.createTreeWalker(card, NodeFilter.SHOW_TEXT);
            for (let node = walker.nextNode(); node; node = walker.nextNode()) {
                const el = node.parentElement;
                const text = node.textContent.trim();
                if (!text || el.closest('svg, .sr-only, td, th') || !el.checkVisibility({ opacityProperty: true, visibilityProperty: true })) continue;
                const range = document.createRange();
                range.selectNodeContents(node);
                // Words cut short by an ellipsis (a sentence, a title) end there on purpose.
                let end = Infinity;
                for (let box = el; box !== card; box = box.parentElement) {
                    const style = getComputedStyle(box);
                    if (style.textOverflow === 'ellipsis' && style.overflowX !== 'visible') end = Math.min(end, box.getBoundingClientRect().right);
                }
                for (const box of range.getClientRects()) {
                    if (box.width < 2) continue;
                    // A line's box is taller than its letters: trim it, so tight lines don't count.
                    runs.push({ node, el, text, left: box.left, right: Math.min(box.right, end), top: box.top + box.height * 0.25, bottom: box.bottom - box.height * 0.25 });
                }
            }

            // 1. No text over other text.
            for (let i = 0; i < runs.length; i++) {
                for (let j = i + 1; j < runs.length; j++) {
                    const [a, b] = [runs[i], runs[j]];
                    if (a.node === b.node) continue;
                    const x = Math.min(a.right, b.right) - Math.max(a.left, b.left);
                    const y = Math.min(a.bottom, b.bottom) - Math.max(a.top, b.top);
                    if (x > 1 && y > 1) found.add(`${quote(a.text)} overlaps ${quote(b.text)} by ${Math.round(x)}px`);
                }
            }

            // 2. No figure outside its column, its card or its donut.
            for (const run of runs.filter(({ text }) => /\d/.test(text))) {
                const hole = run.el.closest('[data-donut-hole]');
                if (hole && run.right - run.left > Number(hole.dataset.donutHole)) {
                    found.add(`${quote(run.text)} is ${Math.round(run.right - run.left)}px wide, wider than its donut's ${hole.dataset.donutHole}px centre`);
                }
                for (let box = run.el; box; box = box === card ? null : box.parentElement) {
                    const style = getComputedStyle(box);
                    if (/^(inline|contents)$/.test(style.display)) continue;
                    if (/auto|scroll/.test(style.overflowX)) break; // it scrolls: the rest is reachable
                    const edge = box.getBoundingClientRect();
                    const over = Math.max(run.right - (edge.right - parseFloat(style.paddingRight)), edge.left + parseFloat(style.paddingLeft) - run.left);
                    if (over > 1) {
                        found.add(`${quote(run.text)} runs ${Math.round(over)}px out of its ${box === card ? 'card' : 'column'}`);
                        break;
                    }
                }
            }
        }
        return [...found];
    });
    for (const problem of problems) fail(where, problem);
}

/**
 * The <name>-large-amounts pages: every amount in the page's data, whether a value ("2160238.03")
 * or words ("MVR 2,160,238.03"), becomes LARGE_AMOUNT on its way to the browser. The response
 * keeps its headers, so the CSP stays on, and nothing in the database changes. Returns a function
 * that says how many amounts the last load changed.
 */
async function useLargeAmounts(page) {
    let changed = 0;
    const words = Number(LARGE_AMOUNT).toLocaleString('en-US', { minimumFractionDigits: 2 });
    const enlarge = (value) => {
        if (Array.isArray(value)) return value.map(enlarge);
        if (value && typeof value === 'object') return Object.fromEntries(Object.entries(value).map(([key, inner]) => [key, enlarge(inner)]));
        if (typeof value !== 'string') return value;
        const large = value.replace(/^(-?)\d+\.\d{2}$/, `$1${LARGE_AMOUNT}`).replace(/MVR [\d,]+\.\d{2}/g, `MVR ${words}`);
        if (large !== value) changed++;
        return large;
    };

    const session = await page.createCDPSession();
    await session.send('Fetch.enable', { patterns: [{ resourceType: 'Document', requestStage: 'Response' }] });
    session.on('Fetch.requestPaused', async ({ requestId, responseStatusCode, responseHeaders }) => {
        if (responseStatusCode !== 200) {
            await session.send('Fetch.continueRequest', { requestId });
            return;
        }
        const { body, base64Encoded } = await session.send('Fetch.getResponseBody', { requestId });
        const html = Buffer.from(body, base64Encoded ? 'base64' : 'utf8').toString('utf8');
        changed = 0;
        const large = html.replace(/(<script data-page="app" type="application\/json">)(.*?)(<\/script>)/s, (_, open, json, close) => {
            const data = JSON.parse(json);
            // "<" stays escaped, so no string in the data can close the script element.
            return open + JSON.stringify({ ...data, props: enlarge(data.props) }).replaceAll('<', '\\u003c') + close;
        });
        await session.send('Fetch.fulfillRequest', {
            requestId,
            responseCode: 200,
            responseHeaders: responseHeaders.filter(({ name }) => !/^content-(length|encoding)$/i.test(name)),
            body: Buffer.from(large).toString('base64'),
        });
    });
    return () => changed;
}

/**
 * PB-68: a list of thin rows (ExpandableTable) opens its first row before the checks, so axe
 * also checks an open panel. Returns whether a row was opened.
 */
async function openFirstRow(page) {
    return page.evaluate(async () => {
        const button = [...document.querySelectorAll('[data-expandable-table] button[aria-expanded="false"]')].find((b) => b.offsetParent !== null);
        if (!button) return false;
        button.click();
        await new Promise((done) => setTimeout(done, 400));
        return true;
    });
}

/**
 * PB-68: thin rows stay thin and never fall back to stacked cards on a desktop. Every row is at
 * most 64 px tall; from 1024 px no phone-only column shows; at 390 px no wide column does; and
 * the row opened by openFirstRow shows its panel.
 */
async function checkThinRows(page, where, width, opened) {
    const problems = await page.evaluate(
        (w, open) => {
            const found = [];
            const shown = (el) => el.offsetParent !== null && getComputedStyle(el).display !== 'none';
            for (const table of document.querySelectorAll('[data-expandable-table]')) {
                // PB-69: the row fits its space; a list wider than its box has columns cut off
                // even when the page itself doesn't scroll sideways.
                const over = table.getBoundingClientRect().width - table.parentElement.getBoundingClientRect().width;
                if (over > 1) found.push(`the list is ${Math.round(over)}px wider than its space`);
                for (const row of table.querySelectorAll('tr[data-row]')) {
                    const h = row.getBoundingClientRect().height;
                    if (h > 64) found.push(`a thin row is ${Math.round(h)}px tall`);
                    // From 1280 px every row is one line: the 56 px row, nothing wrapped or stacked.
                    else if (w >= 1280 && h > 57) found.push(`a row is ${Math.round(h)}px tall at ${w}px, more than one line`);
                    const shariah = [...row.querySelectorAll('[data-shariah-badge]')].filter(shown).length;
                    if (shariah > 1) found.push(`a row shows ${shariah} Shariah badges`);
                }
                // The contract and Shariah badges stay on one line, at every width.
                for (const pair of table.querySelectorAll('[data-contract-badges]')) {
                    const tops = [...pair.children].filter(shown).map((badge) => Math.round(badge.getBoundingClientRect().top));
                    if (new Set(tops).size > 1) found.push('the contract and Shariah badges wrap onto two lines');
                }
                const heads = [...table.querySelectorAll('thead th[data-show]')].filter(shown).map((th) => th.dataset.show);
                if (w >= 1024 && heads.includes('phone')) found.push('a phone-only column shows on a desktop');
                if (w <= 390 && heads.some((s) => s !== 'always' && s !== 'phone')) found.push('a wide column shows on a phone');
            }
            if (open && !document.querySelector('[data-expandable-table] tr[data-panel]:not([hidden]) dl, [data-expandable-table] tr[data-panel]:not([hidden]) a')) {
                found.push('the opened row shows no panel');
            }
            return found;
        },
        width,
        opened,
    );
    for (const problem of problems) fail(where, problem);
}

/**
 * PB-68: a click on a thin row's own space (not its link or a button) opens the record its title
 * links to, and a click on the chevron only opens the row. Run once per list page, at 1440 px.
 */
async function checkRowClick(page, where, path) {
    const chevron = await page.$('[data-expandable-table] tr[data-row] button[aria-expanded]');
    if (chevron && (await chevron.evaluate((b) => b.offsetParent !== null))) {
        const before = page.url();
        const state = () => chevron.evaluate((b) => b.getAttribute('aria-expanded'));
        const was = await state();
        await chevron.click();
        await new Promise((done) => setTimeout(done, 500));
        if (page.url() !== before) fail(where, 'the chevron opened the record instead of the row');
        else if ((await state()) === was) fail(where, 'the chevron did not open or close the row');
    }
    await new Promise((done) => setTimeout(done, 400)); // let the panel settle before measuring

    const target = await page.evaluate(() => {
        const visible = (el) => el.offsetParent !== null && getComputedStyle(el).display !== 'none';
        const row = [...document.querySelectorAll('[data-expandable-table] tr[data-row].cursor-pointer')].find(visible);
        if (!row) return null;
        const link = [...row.querySelectorAll('a[href]')].find(visible);
        // A cell with nothing to click inside it: the row's own space.
        const cell = [...row.children].find((td) => visible(td) && !td.querySelector('a, button'));
        if (!link || !cell) return null;
        cell.scrollIntoView({ block: 'center' }); // the click lands where the cell is on screen
        const box = cell.getBoundingClientRect();
        return { href: new URL(link.href).pathname, x: box.left + box.width / 2, y: box.top + box.height / 2 };
    });
    if (!target) return;

    await Promise.all([
        page.waitForFunction((from) => location.pathname !== from, { timeout: 5000 }, new URL(page.url()).pathname).catch(() => null),
        page.mouse.click(target.x, target.y),
    ]);
    const landed = await page.evaluate(() => location.pathname);
    if (landed !== target.href) fail(where, `a click on the row went to ${landed}, not ${target.href}`);
    await page.goto(`${BASE}${path}`, { waitUntil: 'networkidle0' });
}

/**
 * ACCOUNTS-2: the canvas gradient is painted and nothing opaque covers the top of the page. The
 * body's background must be the canvas-top → canvas gradient, and the element at the top centre
 * must be the body, or something with no background of its own, or a layer that paints the same
 * gradient (the landing page's fixed background).
 */
async function checkCanvasGradient(page, where) {
    const problem = await page.evaluate(() => {
        const painted = (style) => style.backgroundImage.includes('linear-gradient') || style.backgroundColor !== 'rgba(0, 0, 0, 0)';
        const body = getComputedStyle(document.body);
        if (!body.backgroundImage.includes('linear-gradient')) return `the body has no canvas gradient (${body.backgroundImage})`;
        const top = body.getPropertyValue('--canvas-top').trim();
        for (let el = document.elementFromPoint(window.innerWidth / 2, 2); el && el !== document.body && el !== document.documentElement; el = el.parentElement) {
            const style = getComputedStyle(el);
            if (!painted(style)) continue;
            if (style.backgroundImage.includes('linear-gradient') && style.backgroundImage.includes(top)) return null;
            return `${el.tagName.toLowerCase()}.${String(el.className).split(' ')[0]} paints over the canvas gradient`;
        }
        return null;
    });
    if (problem) fail(where, problem);
}

/**
 * REDESIGN-3 sweep: anything still drawn the design system v1 way, in the mode and theme on
 * screen. v2 has one family (Geist, figures as tabular-nums, never a monospace), borderless tiles
 * on the canvas gradient, and no patterned bands. A v1 class name would produce no CSS at all
 * (no-v1-tokens.test.js catches those in the source); this catches what reaches the screen.
 */
async function checkV1Styling(page, where) {
    const onCanvas = () => page.evaluate(() => [document.documentElement, document.body].some((el) => getComputedStyle(el).backgroundImage.includes('linear-gradient')));
    // Seen once in 400 checks and never on a re-run: the canvas read as missing, as if the page
    // were mid-navigation before its stylesheet applied. Look again after a moment before failing.
    if (!(await onCanvas())) {
        await new Promise((done) => setTimeout(done, 500));
        if (!(await onCanvas())) fail(where, `v1 styling: the page is not on the v2 canvas gradient (${page.url()})`);
    }
    const problems = await page.evaluate(() => {
        const found = new Set();
        for (const el of document.querySelectorAll('body *')) {
            if (el.closest('svg') || !el.checkVisibility()) continue;
            const style = getComputedStyle(el);
            const family = style.fontFamily.split(',')[0].replace(/["']/g, '').trim();
            if (el.childNodes.length && [...el.childNodes].some((n) => n.nodeType === Node.TEXT_NODE && n.textContent.trim()) && !family.startsWith('Geist')) {
                found.add(`text in ${family}, not Geist: <${el.tagName.toLowerCase()} class="${String(el.className).slice(0, 60)}">`);
            }
            if (/\b(mono|monospace)\b/i.test(style.fontFamily)) found.add(`a monospace font on <${el.tagName.toLowerCase()}>`);
            // PB-64: the landing page's dot grid is an approved v2 piece (the brief asks for it), not
            // v1's patterned band, so the two layers that draw it are marked and let through. PB-40:
            // so is the rail's edge fade (data-scroll-fade), a plain gradient mask, not a pattern.
            const approved = el.hasAttribute('data-dot-grid') || el.hasAttribute('data-scroll-fade');
            if (!approved && (/url\(/.test(style.backgroundImage) || (style.maskImage && style.maskImage !== 'none')))
                found.add(`a background pattern on <${el.tagName.toLowerCase()} class="${String(el.className).slice(0, 60)}">`);
            // A v2 tile (shadow-card) has no border.
            if (String(el.className).includes('shadow-card') && parseFloat(style.borderTopWidth) > 0)
                found.add(`a bordered tile: <${el.tagName.toLowerCase()} class="${String(el.className).slice(0, 60)}">`);
        }
        return [...found];
    });
    for (const problem of problems) fail(where, `v1 styling: ${problem}`);
}

/** With motion on: wait until no Web or CSS animation is running (springs settle within ~1.2 s). */
async function settle(page) {
    await new Promise((done) => setTimeout(done, 1200));
    await page.evaluate(() =>
        Promise.all(
            document
                .getAnimations()
                .filter((a) => a.effect?.getTiming().iterations !== Infinity)
                .map((a) => a.finished.catch(() => {})),
        ),
    );
}

async function capture(context, name, path) {
    const page = await context.newPage();
    await page.emulateMediaFeatures([motion]);
    const errors = [];
    page.on('console', (message) => message.type() === 'error' && errors.push(message.text()));
    page.on('pageerror', (error) => errors.push(error.message));
    const amountsChanged = name.endsWith('-large-amounts') ? await useLargeAmounts(page) : null;

    for (const width of WIDTHS) {
        // A navigation in the middle of a check (seen once in a long run, not reproducible) would
        // otherwise end the whole run; the width is retried once and only a second failure counts.
        for (let attempt = 1; ; attempt++) {
            try {
                await checkWidth(page, name, path, width);
                break;
            } catch (error) {
                if (attempt === 2 || !/Execution context was destroyed|detached/i.test(error.message)) {
                    fail(`${name} ${width}`, `the page navigated during the check: ${error.message}`);
                    break;
                }
                console.log(`  retry ${name} ${width}: ${error.message}`);
            }
        }
    }

    // Nothing changed would check the ordinary page again and "pass".
    if (amountsChanged?.() === 0) fail(name, 'no amount on the page was made large');
    const expected = ERROR_STATUS[name];
    for (const error of errors) {
        if (expected && error.includes(`status of ${expected}`)) continue;
        fail(name, `console: ${error}`);
    }
    await page.close();
}

// PB-64: pages whose lower sections are a lazy chunk and animate in as they scroll into view.
// Each check waits for the last section, and with --motion=full scrolls the whole page first so
// every scroll-triggered animation has run and settled before axe looks at it.
const LAZY_SECTIONS = { landing: '#faq', 'landing-signed-in': '#faq' };

/** Scroll to the bottom a screen at a time, then back to the top. */
async function scrollThrough(page) {
    await page.evaluate(async () => {
        const pause = () => new Promise((done) => setTimeout(done, 120));
        for (let y = 0; y < document.documentElement.scrollHeight; y += window.innerHeight * 0.8) {
            window.scrollTo(0, y);
            await pause();
        }
        window.scrollTo(0, document.documentElement.scrollHeight);
        await pause();
        window.scrollTo(0, 0);
        await pause();
    });
}

async function checkWidth(page, name, path, width) {
    await page.setViewport({ width, height: 900, deviceScaleFactor: 1 });
    const response = await page.goto(`${BASE}${path}`, { waitUntil: 'networkidle0' });
    if (ERROR_STATUS[name] && response?.status() !== ERROR_STATUS[name]) {
        fail(`${name} ${width}`, `answered ${response?.status()}, not ${ERROR_STATUS[name]}`);
    }
    // Signed in, the page is in the portal and links to its overview; a guest's links home.
    if (ERROR_STATUS[name]) {
        const expected = ERROR_ACCOUNT[name] === 'guest' ? 'Go to the home page' : 'Go to your overview';
        const links = await page.evaluate(() => [...document.querySelectorAll('a[href]')].map((a) => a.textContent.trim()));
        if (!links.includes(expected)) fail(`${name} ${width}`, `no "${expected}" link (the wrong layout?)`);
    }
    await page.evaluate(() => document.fonts.ready);
    // Chrome restores the scroll position when the same URL is opened again (checkRowClick
    // scrolls, opens a record and comes back): every width starts at the top.
    await page.evaluate(() => window.scrollTo(0, 0));
    if (LAZY_SECTIONS[name]) {
        await page.waitForSelector(LAZY_SECTIONS[name]);
        if (FULL_MOTION) await scrollThrough(page);
    }
    const opened = await openFirstRow(page);
    if (name in PALETTE) await openPalette(page, `${name} ${width}`, PALETTE[name]);

    for (const [mode, theme, label] of THEMES) {
        const where = `${name} ${width} ${label}`;
        await page.evaluate(
            (m, t) => {
                document.documentElement.dataset.mode = m;
                document.documentElement.dataset.theme = t;
            },
            mode,
            theme,
        );
        await new Promise((done) => setTimeout(done, 450)); // let the 320 ms colour cross-fade finish (it runs with reduced motion too)
        if (FULL_MOTION) await settle(page);

        const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
        if (overflow > 0) fail(where, `scrolls sideways by ${overflow}px`);
        if (width <= 390) await checkPhoneScroll(page, where);
        await checkLayout(page, where);
        await checkDescriptionLists(page, where);
        if (STAT_PAGES.includes(name.replace('-large-amounts', ''))) await checkStatText(page, where);
        await checkThinRows(page, where, width, opened);
        await checkV1Styling(page, where);
        // The open palette's scrim (or, on a phone, its full-screen sheet) covers the canvas.
        if (!(name in PALETTE)) await checkCanvasGradient(page, where);

        if (AXE_WIDTHS.includes(width)) await runAxe(page, where);

        if (!AXE_ONLY) await page.screenshot({ path: `${OUT}${name}-${width}-${label}.png`, fullPage: true });
        console.log(`  ok   ${where}`);
    }
    if (width === 1440 && !(name in PALETTE)) await checkRowClick(page, `${name} ${width} row click`, path);
}

/**
 * PB-71: open the command palette the way a person would (Ctrl K, with focus on the page), type
 * the text if any, and wait for the answer: the live region's count of results or quick links.
 */
async function openPalette(page, where, query) {
    await page.keyboard.down('Control');
    await page.keyboard.press('KeyK');
    await page.keyboard.up('Control');
    const box = await page.waitForSelector('[role="dialog"] [role="combobox"]', { timeout: 5000 }).catch(() => null);
    if (!box) return fail(where, 'Ctrl K did not open the command palette');
    if (!(await page.evaluate(() => document.activeElement?.getAttribute('role') === 'combobox'))) fail(where, 'the palette did not open with the cursor in its box');
    if (query) await page.type('[role="dialog"] [role="combobox"]', query);
    const answered = await page
        .waitForFunction(
            (typed) => {
                const live = document.querySelector('[role="dialog"] [aria-live="polite"]')?.textContent ?? '';
                return document.querySelector('[role="dialog"] [role="combobox"]').value === typed && /\d+ (results?|quick links?)|No results|Slow down/.test(live);
            },
            { timeout: 5000 },
            query,
        )
        .then(
            () => true,
            () => false,
        );
    const options = await page.$$eval('[role="dialog"] [role="option"]', (all) => all.length);
    if (!answered || options === 0) fail(where, `the palette showed no results for "${query}"`);
}

/** Flip the real Shariah mode toggle in the page header (PB-65): palette changes at once, the PATCH saves it. */
async function checkModeSwitch(context) {
    const page = await context.newPage();
    await page.emulateMediaFeatures([motion]);
    await page.setViewport({ width: 1440, height: 900 });
    await page.goto(`${BASE}/individual`, { waitUntil: 'networkidle0' });
    const before = await page.evaluate(() => document.documentElement.dataset.mode);
    const patch = page.waitForResponse((r) => r.url().endsWith('/account/shariah-mode') && r.request().method() === 'PATCH');
    await page.click('header [role="switch"]');
    const immediately = await page.evaluate(() => document.documentElement.dataset.mode);
    const response = await patch;
    const toast = await page
        .waitForFunction(() => document.body.innerText.includes('Shariah mode is on.'), { timeout: 3000 })
        .then(
            () => true,
            () => false,
        );
    await page.reload({ waitUntil: 'networkidle0' });
    const afterReload = await page.evaluate(() => document.documentElement.dataset.mode);

    const ok = before === 'conventional' && immediately === 'shariah' && response.status() < 400 && toast && afterReload === 'shariah';
    console.log(`  ${ok ? 'ok  ' : 'FAIL'} mode switch: ${before} → ${immediately} at once, PATCH ${response.status()}, ${afterReload} after reload, toast seen: ${toast}`);
    if (!ok) fail('mode switch', 'did not switch and persist');

    // Put it back so the screenshots start conventional.
    await page.click('header [role="switch"]');
    await page.waitForNetworkIdle();
    await page.close();
}

/**
 * The nav rail's theme switch (PB-55, PB-57; in the rail since REDESIGN-1). The most recent change wins:
 *   1. device light, switch to dark → dark at once, saved, and still dark after a reload
 *      (the choice holds while the device keeps the setting it had);
 *   2. switch back to light (saved with the device on light), then the device turns dark →
 *      the next load is dark before any app code runs (the device changed after the choice).
 */
async function checkThemeToggle(context) {
    const page = await context.newPage();
    await page.setViewport({ width: 1440, height: 900 });
    const theme = () => page.evaluate(() => document.documentElement.dataset.theme);
    const toggle = 'nav [role="switch"][aria-label="Dark theme"]';
    const saved = () => page.waitForResponse((r) => r.url().endsWith('/account/theme') && r.request().method() === 'PATCH');

    await page.emulateMediaFeatures(colourScheme('light'));
    await page.goto(`${BASE}/individual`, { waitUntil: 'networkidle0' });
    const start = await theme();

    let patch = saved();
    await page.click(toggle);
    const immediately = await theme();
    const response = await patch;
    await page.goto(`${BASE}/individual`, { waitUntil: 'domcontentloaded' });
    const kept = await theme();

    const ok1 = start === 'light' && immediately === 'dark' && response.status() < 400 && kept === 'dark';
    console.log(`  ${ok1 ? 'ok  ' : 'FAIL'} theme switch: ${start} → ${immediately} at once, PATCH ${response.status()}, ${kept} after reload on the same device setting`);
    if (!ok1) fail('theme switch', 'did not switch and persist');

    await page.waitForNetworkIdle();
    patch = saved();
    await page.click(toggle);
    await patch;
    await page.emulateMediaFeatures(colourScheme('dark'));
    await page.goto(`${BASE}/individual`, { waitUntil: 'domcontentloaded' });
    const followed = await theme();
    console.log(`  ${followed === 'dark' ? 'ok  ' : 'FAIL'} device changed to dark after the light choice: ${followed} at DOMContentLoaded`);
    if (followed !== 'dark') fail('theme switch', 'a later device change did not win on first paint');

    await page.emulateMediaFeatures(colourScheme('light'));
    await page.close();
}

/** One extra shot of the keyboard focus ring on a field and a button. */
async function captureFocus(context) {
    const page = await context.newPage();
    await page.emulateMediaFeatures([motion]);
    await page.setViewport({ width: 820, height: 900 });
    await page.goto(`${BASE}/login`, { waitUntil: 'networkidle0' });
    await page.keyboard.press('Tab'); // skip to the first control
    await page.focus('#email');
    await page.screenshot({ path: `${OUT}focus-input.png` });
    await page.focus('button[type="submit"]');
    await page.keyboard.press('Shift');
    await page.evaluate(() => document.querySelector('button[type="submit"]').focus({ focusVisible: true }));
    await page.screenshot({ path: `${OUT}focus-button.png` });
    await page.close();
}

// Page names must be real (a typo would otherwise check nothing and "pass").
const NAMES = [...PAGES.map(([, name]) => name), 'mode-switch', 'theme-toggle', 'rail-toggle', 'focus'];
const unknown = ONLY.filter((name) => !NAMES.includes(name));
if (unknown.length || (AXE_ONLY && ONLY.length === 0 && !ALL)) {
    console.error(unknown.length ? `Unknown page name(s): ${unknown.join(', ')}.` : 'Name the pages to check (npm run check:a11y -- <page names>), or pass --all.');
    console.error(`Pages: ${NAMES.join(', ')}`);
    process.exit(2);
}

if (!AXE_ONLY) mkdirSync(OUT, { recursive: true });
console.log(
    `${AXE_ONLY ? 'Axe-only check' : 'Full run'}, ${themeNames.join(', ')}, widths ${WIDTHS.join(', ')}, ${FULL_MOTION ? 'motion on' : 'reduced motion'}, ${AXE_ONLY ? 'no screenshots saved' : `screenshots in ${OUT}`}.`,
);
const browser = await puppeteer.launch({ executablePath: CHROME, headless: true, args: ['--hide-scrollbars'] });
const contexts = {};

// The round trips and focus shots belong to the full run; with --axe-only they run only if named.
const runExtra = (name) => (AXE_ONLY ? ONLY.includes(name) : ONLY.length === 0 || ONLY.includes(name));

try {
    // Sign in only the accounts the chosen pages and checks need.
    const needed = new Set(PAGES.filter(([, name]) => ONLY.length === 0 || ONLY.includes(name)).map(([account]) => account));
    if (runExtra('mode-switch') || runExtra('theme-toggle') || runExtra('rail-toggle')) needed.add('investor');
    if (runExtra('focus')) needed.add('guest');
    for (const account of needed) {
        contexts[account] = await signIn(browser, ACCOUNTS[account]);
    }

    if (runExtra('mode-switch')) await checkModeSwitch(contexts.investor);
    if (runExtra('theme-toggle')) await checkThemeToggle(contexts.investor);
    if (runExtra('rail-toggle')) await checkRail(contexts.investor);
    if (runExtra('focus') && !AXE_ONLY) await captureFocus(contexts.guest);

    for (const [account, name, path] of PAGES) {
        if (ONLY.length && !ONLY.includes(name)) continue;
        let url = path;
        if (!url) {
            const [from, selector, suffix = ''] = FIRST_LINK[name];
            const page = await contexts[account].newPage();
            await page.goto(`${BASE}${from}`, { waitUntil: 'networkidle0' });
            url = new URL(await page.$eval(selector, (a) => a.href)).pathname + suffix;
            await page.close();
        }
        console.log(name);
        await capture(contexts[account], name, url);
    }
} finally {
    await browser.close();
}

if (AXE_JSON) {
    const { writeFileSync } = await import('node:fs');
    writeFileSync(AXE_JSON, JSON.stringify({ finished: new Date().toISOString(), base: BASE, widths: WIDTHS, axeWidths: AXE_WIDTHS, themes: THEMES.map(([, , label]) => label), runs: axeRuns, failures }, null, 2));
}

console.log(failures.length ? `\n${failures.length} problem(s).` : '\nAll pages passed.');
process.exit(failures.length ? 1 : 0);
