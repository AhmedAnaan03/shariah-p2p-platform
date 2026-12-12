// Interface design (4.4): the same page in both modes and both themes, and the rail expanded.
import { FLOWS, open, part, session, setMode, sleep, snap } from '../capture.mjs';

FLOWS.design = async () => {
    if (!part('modes')) return;
    let page = await session('investor@example.com');
    await open(page, '/individual');
    await snap(page, {
        file: '4.4/01-individual-dashboard-conventional',
        role: 'Individual (investing)',
        viewportOnly: true,
        fr: 'FR9',
        caption:
            'The Individual overview in conventional mode and the light theme, as first seen on a laptop screen. The collapsed side rail on the left holds the portal’s destinations as icons with tooltips; the top bar holds the Shariah mode switch, search, notifications, settings and the account menu.',
    });
    await page.keyboard.press('BracketLeft');
    await sleep(600);
    await snap(page, {
        file: '4.4/02-individual-rail-expanded',
        role: 'Individual (investing)',
        viewportOnly: true,
        fr: 'NFR2',
        caption:
            'The same page with the side rail expanded (with the "[" key or the button at its foot), showing each destination’s name under its group. The choice is saved on the account, so the rail stays as the user left it on every device.',
    });
    await page.keyboard.press('BracketLeft');
    await sleep(600);
    await setMode(page, 'shariah');
    await open(page, '/individual');
    await snap(page, {
        file: '4.4/03-individual-dashboard-shariah',
        role: 'Individual (investing)',
        viewportOnly: true,
        fr: 'FR8, FR9',
        caption:
            'The same overview after switching Shariah mode on. Every colour token is re-pointed from the conventional blue palette to the Shariah green one, with a 320 ms cross-fade. The figures do not change: existing investments, including conventional ones, keep their own terms, while the marketplace and new requests offer only Murabahah and Mudarabah.',
    });
    await setMode(page, 'conventional');
    await page.context().close();

    page = await session('investor@example.com', { theme: 'dark' });
    await open(page, '/individual');
    await snap(page, {
        file: '4.4/04-individual-dashboard-dark',
        role: 'Individual (investing)',
        viewportOnly: true,
        fr: 'NFR2',
        caption:
            'The overview in the dark theme. The theme follows the device’s setting until the user picks one with the switch on the rail; every colour pair in all four combinations of mode and theme was checked for WCAG AA contrast by an automated script.',
    });
    await page.context().close();
};
