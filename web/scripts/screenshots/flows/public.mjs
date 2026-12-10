// Public pages: landing page, sign-up, sign-in, password reset, legal pages, re-acceptance.
import { FLOWS, open, session, snap } from '../capture.mjs';

FLOWS.public = async () => {
    const page = await session(null);

    await open(page, '/');
    await page.locator('#faq').waitFor();
    await snap(page, {
        file: '4.6.1/01-guest-landing-full',
        role: 'Guest',
        fr: 'FR8, FR9, NFR2',
        caption:
            'The public landing page introduces Amanah P2P to visitors before they register. It explains how financing and investing work, the two platform modes, the contracts on offer, how risk is graded and the main questions people ask. Every section states that the platform is an academic prototype with simulated money.',
    });
    await snap(page, {
        file: '4.6.1/02-guest-landing-hero',
        role: 'Guest',
        viewportOnly: true,
        fr: '',
        caption:
            'The hero section of the landing page states the platform’s purpose in one line and offers two starting points: starting to invest or applying for financing. Both lead to the same registration form, which then asks whether the account is for a person or a business.',
    });
    await snap(page, {
        file: '4.6.1/03-guest-landing-modes-conventional',
        role: 'Guest',
        el: '#modes',
        hideFixed: true,
        fr: 'FR8, FR9',
        caption:
            'The "Two modes" section of the landing page lets a visitor preview the platform in conventional mode. In this mode the marketplace shows every contract, including conventional financing with a fixed yearly rate, and the interface uses the conventional colour palette.',
    });
    await page.evaluate(() => window.scrollTo(0, 0));
    await page
        .locator('#modes [role="radio"], #modes button')
        .filter({ hasText: /^Shariah/ })
        .first()
        .click();
    await snap(page, {
        file: '4.6.1/04-guest-landing-modes-shariah',
        role: 'Guest',
        el: '#modes',
        hideFixed: true,
        fr: 'FR8, FR9',
        caption:
            'The same "Two modes" section switched to Shariah mode. The preview changes palette and wording at once: only Murabahah and Mudarabah contracts appear, profit replaces rate, and the rule-based Shariah screening is labelled as not being a formal Shariah certification.',
    });
    await page
        .locator('#modes [role="radio"], #modes button')
        .filter({ hasText: /^Conventional/ })
        .first()
        .click();
    await snap(page, {
        file: '4.6.1/05-guest-landing-risk',
        role: 'Guest',
        el: '#risk',
        hideFixed: true,
        fr: 'FR4, FR5',
        caption:
            'The risk section of the landing page explains the A to E risk grades before a visitor signs up. It describes how a machine-learning model grades each request, how the main factors behind a grade are shown in plain language, and that a grade is an estimate rather than a promise.',
    });
    const faq = page.locator('#faq');
    const question = faq.getByRole('button', { name: /What happens to my money/ });
    await question.scrollIntoViewIfNeeded();
    for (let i = 0; i < 3 && (await question.getAttribute('aria-expanded')) !== 'true'; i++) {
        await question.click();
        await page.waitForTimeout(800);
    }
    await faq.locator('[data-state="open"]').first().waitFor();
    await snap(page, {
        file: '4.6.1/06-guest-landing-faq',
        role: 'Guest',
        el: '#faq',
        hideFixed: true,
        fr: 'FR12',
        caption:
            'The frequently asked questions at the end of the landing page, with the first answer open. The questions cover what happens to money before a campaign is funded, how risk grades are decided, what changes in the Shariah view, whether money can be lost, who can apply for financing and whether Amanah is a licensed platform.',
    });

    await open(page, '/register');
    await snap(page, {
        file: '4.6.1/07-guest-register-individual',
        role: 'Guest',
        fr: 'FR1',
        caption:
            'The registration form asks first whether the account is for a person (Individual) or a business (SME). It collects the full name, date of birth, email address and a password that meets the platform’s strength rules, and requires agreement to the Terms of Use and Privacy Policy before an account is created.',
    });
    await page
        .getByRole('radio', { name: /SME/ })
        .first()
        .click()
        .catch(async () => page.locator('button').filter({ hasText: /^SME/ }).first().click());
    await snap(page, {
        file: '4.6.1/08-guest-register-sme',
        role: 'Guest',
        fr: 'FR1',
        caption:
            'The registration form with the SME account type chosen. An SME account belongs to a registered business and can only raise financing; investing is reserved for Individual accounts. The business details and documents are collected later, in the account set-up wizard.',
    });

    await open(page, '/login');
    await snap(page, {
        file: '4.6.1/09-guest-login',
        role: 'Guest',
        fr: 'FR1, NFR1',
        caption:
            'The sign-in page. Users of every account type sign in here with their email address and password, and are taken to their own portal: an Individual to the individual portal, an SME to the business portal and an administrator to the admin portal. Repeated failed attempts are throttled.',
    });
    await open(page, '/forgot-password');
    await snap(page, {
        file: '4.6.1/10-guest-forgot-password',
        role: 'Guest',
        fr: 'FR1, NFR1',
        caption:
            'The forgotten-password page asks only for the email address. The platform always gives the same answer whether or not an account exists, so the form cannot be used to discover who is registered; when it does, a single-use reset link is sent by email.',
    });
    await open(page, '/reset-password/sample-token?email=new1%40amanah.test');
    await snap(page, {
        file: '4.6.1/11-guest-reset-password',
        role: 'Guest',
        fr: 'FR1, NFR1',
        url: '/reset-password/{token}?email=…',
        caption:
            'The reset-password page that the emailed link opens. The user sets a new password, which must meet the same strength rules as at registration. The link expires after a set time and can be used once; a used or expired token is refused with a message.',
    });
    for (const [n, path, title] of [
        ['12', '/terms', 'Terms of Use'],
        ['13', '/privacy', 'Privacy Policy'],
        ['14', '/risk-disclosure', 'Risk Disclosure'],
    ]) {
        await open(page, path);
        await snap(page, {
            file: `4.6.1/${n}-guest-legal-${path.slice(1)}`,
            role: 'Guest',
            fr: 'NFR1',
            caption: `The ${title}, one of the three versioned legal documents of the platform. Each document carries a version number and an effective date, and the platform records which version every user has accepted, so a user is asked to accept again when a document changes.`,
        });
    }
    await page.context().close();

    // A returning user who accepted earlier versions of two documents is asked to accept the new ones.
    const returning = await session('returning@amanah.test');
    await snap(returning, {
        file: '4.6.1/15-individual-legal-reacceptance',
        role: 'Individual',
        fr: 'NFR1',
        caption:
            'The re-acceptance screen shown after sign-in to a user who accepted an earlier version of the Privacy Policy and Risk Disclosure. It names each changed document with its new version number and the date it came into force, links to the full text, and keeps the portal closed until the user accepts or signs out. The acceptance is recorded with the version.',
    });
    await returning.context().close();
};
