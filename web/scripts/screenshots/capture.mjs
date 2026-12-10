// Report screenshots (final report, Sprint 5): one repeatable Playwright run of the current system.
//
// Setup (see web/README.md, "Report screenshots"):
//   1. Back up the database, then `php artisan demo:reset` and `php artisan demo:make-credit-report --uat`.
//   2. `npm run build`, USE_BUILT_ASSETS=true in web/.env (the CSP on), `composer run dev`.
//   3. From web/: `node scripts/screenshots/capture.mjs` (everything), or
//      `node scripts/screenshots/capture.mjs --only=public,admin` (some flows), `--list` (the flows).
//
// The run changes the demo data (it registers, onboards, uploads, pays and decides as the testers
// and demo characters would), so run `demo:reset` again before UAT or the video.
//
// Format: desktop 1440 × 900 at device scale 2, phone 390 × 844 at scale 2, light theme with
// reduced motion (no half-finished animations), conventional mode unless a shot needs Shariah mode.
// Files: docs/report/screenshots/<section>/<NN>-<role>-<page>-<variant>.png, listed with the
// account, URL, mode, viewport, requirement IDs and a draft caption in MANIFEST.csv.
//
// Every shot is checked while it is taken: no console error, uncaught exception or CSP violation
// since the page was opened, no spinner or skeleton still showing, no toast cut off by the edge
// of the viewport, and no tunnel URL or local file path in the page's text. A failed check is
// printed and the run exits with code 1; the shot is still saved so it can be looked at.
import { execFileSync } from 'node:child_process';
import { existsSync, mkdirSync, mkdtempSync, readFileSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright';

const HERE = dirname(fileURLToPath(import.meta.url));
const WEB = resolve(HERE, '../..');
const ROOT = resolve(WEB, '..');
const OUT = join(ROOT, 'docs/report/screenshots');
const SAMPLES = join(ROOT, 'docs/uat/sample-documents');
const BASE = process.env.CAPTURE_URL ?? 'http://localhost:8000';
const RISK = process.env.CAPTURE_RISK_URL ?? 'http://127.0.0.1:5001';
const TMP = mkdtempSync(join(tmpdir(), 'amanah-capture-'));

const DESKTOP = { width: 1440, height: 900 };
const PHONE = { width: 390, height: 844 };

const args = process.argv.slice(2);
const option = (name) =>
    args
        .find((a) => a.startsWith(`--${name}=`))
        ?.split('=')
        .slice(1)
        .join('=');
const ONLY = option('only')?.split(',');
// --parts=onboarding,palette: only these named parts of the chosen flows (for retaking a few shots).
const PARTS = option('parts')?.split(',');
const part = (name) => !PARTS || PARTS.includes(name);

const password = (email) => (email.endsWith('@amanah.test') ? 'Uat#2026' : 'Demo#2026');
const sleep = (ms) => new Promise((done) => setTimeout(done, ms));
const failures = [];
const manifest = new Map(); // file → row

// ---------------------------------------------------------------------------------------------
// Sessions
// ---------------------------------------------------------------------------------------------

let browser;

/** A fresh browser context (signed in when email is given) and its page, with the run's checks. */
async function session(email, { phone = false, theme = 'light', mode = 'conventional' } = {}) {
    const context = await browser.newContext({
        viewport: phone ? PHONE : DESKTOP,
        deviceScaleFactor: 2,
        isMobile: phone,
        hasTouch: phone,
        reducedMotion: 'reduce',
        colorScheme: theme,
        locale: 'en-GB',
        timezoneId: 'Indian/Maldives',
    });
    // CSP violations are reported to the page as events; keep them where the checks can read them.
    await context.addInitScript(() => {
        window.__cspViolations = [];
        document.addEventListener('securitypolicyviolation', (e) => window.__cspViolations.push(`${e.violatedDirective} ${e.blockedURI}`));
    });
    const page = await context.newPage();
    page.problems = [];
    page.on('console', (m) => {
        if (m.type() === 'error') page.problems.push(`console: ${m.text().slice(0, 200)}`);
    });
    page.on('pageerror', (e) => page.problems.push(`exception: ${e.message.slice(0, 200)}`));
    page.account = email ?? 'guest';
    page.phone = phone;
    page.theme = theme;
    page.mode = mode;
    if (email) {
        await page.goto(`${BASE}/login`, { waitUntil: 'networkidle' });
        await page.fill('#email', email);
        await page.fill('#password', password(email));
        await Promise.all([page.waitForURL((u) => !u.pathname.endsWith('/login'), { timeout: 15000 }), page.click('button[type="submit"]')]);
        if (mode === 'shariah') await setMode(page, 'shariah');
    }
    return page;
}

async function xsrf(page, method, url, body) {
    return page.evaluate(
        async ([method, url, body]) => {
            const token = decodeURIComponent(
                document.cookie
                    .split('; ')
                    .find((c) => c.startsWith('XSRF-TOKEN='))
                    ?.split('=')[1] ?? '',
            );
            const r = await fetch(url, {
                method,
                headers: { 'Content-Type': 'application/json', Accept: 'text/html', 'X-XSRF-TOKEN': token },
                body: JSON.stringify(body),
                redirect: 'manual',
            });
            return r.status;
        },
        [method, url, body],
    );
}

/** Switch the account's Shariah mode through the real endpoint (the header switch does the same). */
async function setMode(page, mode) {
    if (!page.url().startsWith(BASE)) await page.goto(`${BASE}/`, { waitUntil: 'networkidle' });
    const status = await xsrf(page, 'PATCH', '/account/shariah-mode', { shariah_mode: mode === 'shariah' });
    if (status >= 400) throw new Error(`Could not set ${mode} mode for ${page.account} (${status})`);
    page.mode = mode;
    // The switch flashes "Shariah mode is on/off." on the next page: show it here and close it.
    await page.reload({ waitUntil: 'networkidle' });
    await clearToasts(page);
}

/** Close any toast on the page, so one action's message doesn't appear in the next shot. */
async function clearToasts(page) {
    // Toasts can arrive late (an upload finishing): close them until none has shown for a second.
    // A toast is a list item with a Dismiss button (an Alert's Dismiss button sits in a div).
    const dismiss = page.locator('li button[aria-label="Dismiss"]');
    for (let quiet = 0, round = 0; quiet < 2 && round < 12; round++) {
        await sleep(500);
        const close = await dismiss.all();
        if (!close.length) {
            quiet++;
            continue;
        }
        quiet = 0;
        for (const button of close) await button.click().catch(() => {});
    }
    await dismiss.first().waitFor({ state: 'detached', timeout: 5000 }).catch(() => {});
}

async function open(page, path) {
    await page.goto(`${BASE}${path}`, { waitUntil: 'networkidle' });
    await settle(page);
}

/** Fonts loaded, network quiet, nothing still loading. */
async function settle(page) {
    await page.waitForLoadState('networkidle');
    await page.evaluate(() => document.fonts.ready);
    await page
        .waitForFunction(() => ![...document.querySelectorAll('.animate-spin, [data-skeleton], [aria-busy="true"]')].some((el) => el.checkVisibility()), null, {
            timeout: 15000,
        })
        .catch(() => {});
    await sleep(350); // the 320 ms colour cross-fade, which runs with reduced motion too
}

// ---------------------------------------------------------------------------------------------
// Shots
// ---------------------------------------------------------------------------------------------

/**
 * Save one screenshot and its manifest row.
 *   file: '4.6.1/07-guest-register-individual' (no extension)
 *   el:   a selector or locator for an element-level crop (otherwise the full page)
 *   loading: true when an in-progress state is the point of the shot (skips the spinner check)
 */
async function snap(page, { file, role, el, fr = '', caption, loading = false, viewportOnly = false, url, expectedStatus, toasts = false, hideFixed = false }) {
    // A toast left over from an earlier step covers content; only shots about the message keep it.
    if (!toasts) await clearToasts(page);
    if (!loading) await settle(page);
    const where = file;
    // An error page's own status (404, 403) is logged by Chrome as a console error: expected there.
    const problems = page.problems.filter((p) => !(expectedStatus && p.includes(`status of ${expectedStatus}`)));
    page.problems = [];
    const found = await page.evaluate(
        ([loading]) => {
            const out = [...(window.__cspViolations ?? [])].map((v) => `CSP violation: ${v}`);
            window.__cspViolations = [];
            if (!loading && [...document.querySelectorAll('.animate-spin, [data-skeleton]')].some((el) => el.checkVisibility()))
                out.push('a spinner or skeleton is still showing');
            for (const t of document.querySelectorAll('li:has(button[aria-label="Dismiss"])')) {
                const r = t.getBoundingClientRect();
                if (r.width && (r.left < 0 || r.right > innerWidth || r.top < 0 || r.bottom > innerHeight)) out.push('a toast is cut off by the viewport');
            }
            const text = document.body.innerText;
            if (/trycloudflare|ngrok|\/Users\/|file:\/\//.test(text)) out.push('a tunnel URL or local path is visible');
            return out;
        },
        [loading],
    );
    problems.push(...found);
    const path = join(OUT, `${file}.png`);
    mkdirSync(dirname(path), { recursive: true });
    const options = { path, animations: 'disabled', caret: 'hide' };
    if (el) {
        const locator = typeof el === 'string' ? page.locator(el).first() : el;
        await locator.scrollIntoViewIfNeeded();
        // A floating header (the landing page's nav) would sit over the cropped section.
        if (hideFixed)
            await page.evaluate(() => {
                for (const e of document.querySelectorAll('body *'))
                    if (['fixed', 'sticky'].includes(getComputedStyle(e).position)) {
                        e.dataset.captureHidden = '1';
                        e.style.visibility = 'hidden';
                    }
            });
        await locator.screenshot(options);
        if (hideFixed)
            await page.evaluate(() => {
                for (const e of document.querySelectorAll('[data-capture-hidden]')) {
                    e.style.visibility = '';
                    delete e.dataset.captureHidden;
                }
            });
    } else {
        // The nav rail is sticky: from the top, it sits where a person would see it.
        if (!viewportOnly) await page.evaluate(() => window.scrollTo(0, 0));
        await page.screenshot({ ...options, fullPage: !viewportOnly });
    }
    for (const p of problems) {
        failures.push(`${where}: ${p}`);
        console.log(`  FAIL ${where}: ${p}`);
    }
    if (!problems.length) console.log(`  ok   ${where}`);
    const [section] = file.split('/');
    const shownUrl = url ?? page.url().replace(BASE, '').replace(/^$/, '/');
    manifest.set(`${file}.png`, {
        file: `${file}.png`,
        section,
        role,
        account: page.account,
        url: shownUrl.startsWith('http') ? shownUrl : `${shownUrl || '/'}`,
        mode_theme: `${page.mode}, ${page.theme}`,
        viewport: `${page.phone ? '390x844' : '1440x900'} @2x, ${el ? 'element crop' : viewportOnly ? 'viewport' : 'full page'}`,
        requirements: fr,
        caption,
    });
}

// ---------------------------------------------------------------------------------------------
// Helpers for common interactions
// ---------------------------------------------------------------------------------------------

async function openPalette(page, query = '') {
    await page
        .locator('body')
        .click({ position: { x: 5, y: 300 } })
        .catch(() => {});
    await page.keyboard.press('Control+KeyK');
    const box = page.locator('[role="dialog"] [role="combobox"]');
    await box.waitFor({ timeout: 5000 });
    if (query) await box.pressSequentially(query, { delay: 40 });
    await page.waitForFunction(
        (typed) => {
            const live = document.querySelector('[role="dialog"] [aria-live="polite"]')?.textContent ?? '';
            return document.querySelector('[role="dialog"] [role="combobox"]').value === typed && /\d+ (results?|quick links?)|No results/.test(live);
        },
        query,
        { timeout: 8000 },
    );
    await sleep(400);
}

/** Slow the upload link so a progress bar can be photographed mid-upload. */
async function throttleUploads(page, bytesPerSecond) {
    const cdp = await page.context().newCDPSession(page);
    await cdp.send('Network.enable');
    await cdp.send('Network.emulateNetworkConditions', { offline: false, latency: 20, downloadThroughput: -1, uploadThroughput: bytesPerSecond });
    return async () => cdp.send('Network.emulateNetworkConditions', { offline: false, latency: 0, downloadThroughput: -1, uploadThroughput: -1 });
}

async function waitUploaded(page, inputSelector) {
    // A finished upload replaces the drop zone's progress bar with the file row (Remove, Replace).
    await page.waitForFunction(() => ![...document.querySelectorAll('[role="progressbar"]')].some((el) => el.checkVisibility()), null, { timeout: 30000 });
    await sleep(500);
}

function artisan(...params) {
    return execFileSync('php', ['artisan', ...params], { cwd: WEB, encoding: 'utf8' });
}

/** A SAMPLE credit report variant for a demo account (local-only demo tool, dummy data only). */
function variantReport(email, variant) {
    const out = join(TMP, `SAMPLE-credit-report-${email.split('@')[0]}-${variant}.pdf`);
    artisan('demo:make-credit-report', email, `--variant=${variant}`, `--out=${out}`);
    return out;
}

const sample = (name) => join(SAMPLES, name);

/** The card (a <section>) whose heading is `name`: for an element-level crop of one panel. */
const card = (page, name, level) =>
    page
        .locator('section')
        .filter({ has: page.getByRole('heading', { name, exact: true, ...(level ? { level } : {}) }) })
        .last();

// ---------------------------------------------------------------------------------------------
// Flows. Each runs in its own context(s); the order respects what one flow leaves for the next.
// ---------------------------------------------------------------------------------------------

const FLOWS = {};

export {
    FLOWS,
    clearToasts,
    part,
    card,
    session,
    snap,
    open,
    settle,
    setMode,
    openPalette,
    throttleUploads,
    waitUploaded,
    artisan,
    variantReport,
    sample,
    sleep,
    xsrf,
    BASE,
    RISK,
    OUT,
    ROOT,
    WEB,
    TMP,
};

// The flows live in flows/*.mjs so this file stays readable; each registers itself on FLOWS.
const ORDER = ['public', 'individual', 'sme', 'admin', 'safety', 'mobile', 'design', 'evidence', 'poster'];

async function main() {
    if (args.includes('--list')) {
        console.log(ORDER.join('\n'));
        return;
    }
    for (const name of ORDER) await import(`./flows/${name}.mjs`);

    // Keep the rows of shots this run doesn't retake.
    const csv = join(OUT, 'MANIFEST.csv');
    if (existsSync(csv)) for (const row of parseCsv(readFileSync(csv, 'utf8'))) manifest.set(row.file, row);

    browser = await chromium.launch({ channel: process.env.CAPTURE_CHANNEL ?? 'chrome', args: ['--lang=en-GB'] });
    try {
        for (const name of ORDER) {
            if (ONLY && !ONLY.includes(name)) continue;
            console.log(`\n${name}`);
            try {
                await FLOWS[name]();
            } catch (error) {
                failures.push(`${name}: ${error.message.split('\n')[0]}`);
                console.log(`  FAIL ${name} stopped: ${error.stack}`);
            }
        }
    } finally {
        await browser.close();
        writeCsv(csv);
    }
    console.log(failures.length ? `\n${failures.length} problem(s):\n  ${failures.join('\n  ')}` : '\nEvery shot passed its checks.');
    process.exitCode = failures.length ? 1 : 0;
}

const COLUMNS = ['file', 'section', 'role', 'account', 'url', 'mode_theme', 'viewport', 'requirements', 'caption'];

function writeCsv(path) {
    const quote = (v) => `"${String(v ?? '').replace(/"/g, '""')}"`;
    const sectionKey = (s) =>
        s
            .split('.')
            .map((n) => (Number.isNaN(Number(n)) ? n : n.padStart(3, '0')))
            .join('.');
    const rows = [...manifest.values()].sort((a, b) => sectionKey(a.section).localeCompare(sectionKey(b.section)) || a.file.localeCompare(b.file));
    mkdirSync(dirname(path), { recursive: true });
    writeFileSync(path, [COLUMNS.join(','), ...rows.map((r) => COLUMNS.map((c) => quote(r[c])).join(','))].join('\n') + '\n');
}

function parseCsv(text) {
    const rows = [];
    let field = '';
    let row = [];
    let quoted = false;
    for (let i = 0; i < text.length; i++) {
        const c = text[i];
        if (quoted) {
            if (c === '"' && text[i + 1] === '"') ((field += '"'), i++);
            else if (c === '"') quoted = false;
            else field += c;
        } else if (c === '"') quoted = true;
        else if (c === ',') (row.push(field), (field = ''));
        else if (c === '\n') (row.push(field), rows.push(row), (row = []), (field = ''));
        else field += c;
    }
    const [header, ...body] = rows;
    return body.filter((r) => r.length === header.length).map((r) => Object.fromEntries(header.map((h, i) => [h, r[i]])));
}

// Not awaited: the flows import this module, so it must finish loading before main() imports them.
if (process.argv[1] === fileURLToPath(import.meta.url)) main();
