/**
 * PB-69: a toast shown to one user is never seen by the next (npm run check:toasts).
 *
 * Runs in a real browser against the same server as the accessibility check (SCREENSHOT_URL,
 * default http://127.0.0.1:8010, seeded with ScreenshotSeeder), through the app itself, so the
 * React state that outlives a page change is what is tested:
 *
 *   1. A signs in and switches Shariah mode: a toast says so. Nothing about it is in
 *      localStorage or sessionStorage.
 *   2. While the toast is still on screen, A signs out from the account menu: no toast on the
 *      page A lands on, nor on the sign-in page.
 *   3. B signs in in the same tab: no toast of A's.
 *   4. A signs in again and gets a toast; the session then ends without a sign-out (its cookies
 *      are gone, as when it expires or is ended on the server): the next page is the sign-in
 *      page, with no toast.
 *
 * A switches Shariah mode twice, so it ends as it started. Exits 1 on any failure.
 */
import puppeteer from 'puppeteer-core';

const BASE = process.env.SCREENSHOT_URL ?? 'http://127.0.0.1:8010';
const CHROME = process.env.CHROME_PATH ?? '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const PASSWORD = 'Demo#2026';
const A = 'investor@example.com';
const B = 'verified-investor@example.com';

const failures = [];
const check = (ok, message) => {
    console.log(`${ok ? 'ok  ' : 'FAIL'} ${message}`);
    if (!ok) failures.push(message);
};

/** The text of every toast on screen. */
const toasts = (page) => page.$$eval('[role="region"][aria-label^="Notifications"] li', (items) => items.map((item) => item.textContent.trim()));

/** Waits for an Inertia visit to finish on a new URL. */
async function arrive(page, path) {
    await page.waitForFunction((p) => location.pathname === p, { timeout: 15000 }, path);
    await page.waitForNetworkIdle({ idleTime: 300 });
}

/** Signs in through the sign-in form, without a full page load if the app is already open. */
async function signIn(page, email) {
    await page.waitForSelector('#email');
    await page.$eval('#email', (input) => (input.value = ''));
    await page.type('#email', email);
    await page.type('#password', PASSWORD);
    await page.click('button[type="submit"]');
    await page.waitForFunction(() => location.pathname !== '/login', { timeout: 15000 });
    await page.waitForNetworkIdle({ idleTime: 300 });
}

/** Switches Shariah mode and waits for its toast; returns the toast's text. */
async function toastForA(page) {
    // The header's Shariah mode switch (the first switch on the page is the dark theme's).
    const toggle = await page.evaluateHandle(() => [...document.querySelectorAll('[role="switch"]')].find((button) => [...(button.labels ?? [])].some((label) => /Shariah/.test(label.textContent))));
    await toggle.click();
    await page.waitForFunction(() => [...document.querySelectorAll('[role="region"] li')].some((li) => /Shariah mode is (on|off)/.test(li.textContent)), { timeout: 10000 });
    return (await toasts(page)).find((text) => /Shariah mode is/.test(text));
}

const browser = await puppeteer.launch({ executablePath: CHROME, headless: true });
try {
    const context = await browser.createBrowserContext();
    const page = await context.newPage();
    await page.setViewport({ width: 1440, height: 900 });

    // 1. A's toast.
    await page.goto(`${BASE}/login`, { waitUntil: 'networkidle0' });
    await signIn(page, A);
    const message = await toastForA(page);
    check(Boolean(message), `A sees a toast ("${message}")`);
    const stored = await page.evaluate(() => JSON.stringify([{ ...localStorage }, { ...sessionStorage }]));
    check(!stored.includes('Shariah mode is'), 'nothing about the toast is in localStorage or sessionStorage');

    // 2. A signs out while the toast is still showing.
    check((await toasts(page)).length > 0, 'the toast is still on screen when A signs out');
    await page.click('button ::-p-text(account menu)');
    await page.click('[role="menuitem"] ::-p-text(Sign out)');
    await arrive(page, '/');
    check((await toasts(page)).length === 0, 'no toast on the page after signing out');
    // The landing page's Sign in link: a visit inside the app, so its state is kept.
    await page.click('a[href$="/login"]');
    await arrive(page, '/login');
    check((await toasts(page)).length === 0, 'no toast on the sign-in page');

    // 3. B signs in in the same tab.
    await signIn(page, B);
    const forB = await toasts(page);
    check(!forB.some((text) => text.includes('Shariah mode is')), `B sees no toast of A's (${forB.length ? forB.join(' | ') : 'none'})`);
    await page.click('button ::-p-text(account menu)');
    await page.click('[role="menuitem"] ::-p-text(Sign out)');
    await arrive(page, '/');

    // 4. A again; the session ends without a sign-out.
    await page.click('a[href$="/login"]');
    await arrive(page, '/login');
    await signIn(page, A);
    check(Boolean(await toastForA(page)), 'A sees a toast again');
    // Every response of the switch has arrived (the last one sets the session cookie again).
    await page.waitForNetworkIdle({ idleTime: 500 });
    const client = await page.createCDPSession();
    await client.send('Network.clearBrowserCookies');
    // The next visit inside the app (the Wallet link in the navigation) finds no session.
    await page.click('nav a[href$="/wallet"]');
    await arrive(page, '/login');
    check((await toasts(page)).length === 0, 'after the session ends, the sign-in page shows no toast');
} finally {
    await browser.close();
}

if (failures.length) {
    console.error(`\n${failures.length} check(s) failed.`);
    process.exit(1);
}
console.log('\nToasts stay with their user.');
