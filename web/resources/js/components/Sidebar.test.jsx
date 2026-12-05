import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it, vi } from 'vitest';
import { MOTION_ATTRIBUTE, MOTION_CONFIG, applyMotion } from '../lib/motion';
import { isExpanded, isRailShortcut, nextRailState } from '../lib/rail';
import NavRail from './NavRail';
import { navigationFor } from './navigation';
import { TooltipProvider, VARIANTS } from './Tooltip';

vi.mock('@inertiajs/react', async (original) => ({ ...(await original()), router: { patch: vi.fn(), visit: vi.fn(), post: vi.fn(), on: () => () => {} } }));
const { accountMenuItems } = await import('./PageHeader');

const css = readFileSync(fileURLToPath(new URL('../../css/app.css', import.meta.url)), 'utf8');
const theme = readFileSync(fileURLToPath(new URL('../../css/theme.css', import.meta.url)), 'utf8');
const rail = (props = {}) => {
    const navigation = navigationFor('individual', '/individual/wallet', { verified: true });
    return renderToStaticMarkup(
        <TooltipProvider>
            <NavRail portal={navigation.portal} groups={navigation.groups} onToggle={() => {}} {...props} />
        </TooltipProvider>,
    );
};
const fakeDoc = () => ({ documentElement: { dataset: {} } });

/** PB-65: the rail's v2 tooltips. */
describe('rail tooltips', () => {
    it('TC-65-J01 are surface-raised pills with shadow-float, radius-md and small-strong ink, after 300 ms', () => {
        const look = VARIANTS.rail;
        for (const token of ['bg-surface-raised', 'shadow-float', 'rounded-md', 'text-small-strong', 'text-ink', 'animate-rail-tooltip']) expect(look.className).toContain(token);
        expect(look.delay).toBe(300);
        expect(look.offset).toBeGreaterThan(VARIANTS.default.offset);
        expect(look.arrow).toBe(false);
    });

    it('TC-65-J02 slide 4 px from the rail on spring.snappy, and only fade under reduced motion', () => {
        const rule = css.slice(css.indexOf('@utility animate-rail-tooltip'), css.indexOf('/* ACCOUNTS-2: a row of a record list'));
        expect(rule).toContain('--tooltip-from: -4px 0;');
        expect(rule).toContain('var(--duration-spring-snappy) var(--easing-spring-snappy)');
        expect(rule).toMatch(/@variant reduce-motion \{\s*--tooltip-from: 0 0;/);
    });

    it('TC-65-J03 each icon keeps its label as the accessible name', () => {
        expect(rail()).toContain('aria-label="Marketplace"');
        expect(rail({ expanded: true })).toContain('aria-label="Marketplace"');
    });
});

/** PB-65: the expandable rail. */
describe('expandable rail', () => {
    // The rail only: the phone bottom bar (the second <nav>) always shows its short labels.
    const railOnly = (html) => html.slice(0, html.indexOf('<nav', 1));

    it('TC-65-J04 collapsed shows icons only; expanded shows labels and the Individual headings', () => {
        const collapsed = railOnly(rail());
        expect(collapsed).not.toContain('>Wallet</span>');
        expect(collapsed).not.toContain('>Investing</p>');

        const expanded = railOnly(rail({ expanded: true }));
        expect(expanded).toContain('>Wallet</span>');
        for (const heading of ['Investing', 'Borrowing', 'Account']) expect(expanded).toContain(`>${heading}</p>`);
        expect(expanded.indexOf('>Investing</p>')).toBeLessThan(expanded.indexOf('>Borrowing</p>'));
    });

    it('TC-65-J05 the toggle says what it will do, and names the "[" shortcut', () => {
        expect(rail()).toMatch(/aria-expanded="false"[^>]*aria-keyshortcuts="\["[^>]*aria-label="Expand sidebar"/);
        expect(rail({ expanded: true })).toMatch(/aria-expanded="true"[^>]*aria-label="Collapse sidebar"/);
    });

    it('TC-65-J06 on a desktop a toggle flips the saved choice and saves it', () => {
        expect(nextRailState({ desktop: true, choice: 'collapsed', open: false })).toEqual({ choice: 'expanded', open: false, save: 'expanded' });
        expect(nextRailState({ desktop: true, choice: 'expanded', open: false })).toEqual({ choice: 'collapsed', open: false, save: 'collapsed' });
    });

    it('TC-65-J07 on a tablet it starts collapsed whatever is saved, and a toggle opens it for the view without saving', () => {
        expect(isExpanded({ desktop: false, choice: 'expanded', open: false })).toBe(false);
        expect(nextRailState({ desktop: false, choice: 'expanded', open: false })).toEqual({ choice: 'expanded', open: true, save: null });
        expect(isExpanded({ desktop: true, choice: 'expanded', open: false })).toBe(true);
    });

    it.each([
        [{ key: '[', target: { tagName: 'BODY' } }, true],
        [{ key: '[', target: { tagName: 'INPUT' } }, false],
        [{ key: '[', target: { tagName: 'TEXTAREA' } }, false],
        [{ key: '[', target: { tagName: 'DIV', isContentEditable: true } }, false],
        [{ key: '[', metaKey: true, target: { tagName: 'BODY' } }, false],
        [{ key: ']', target: { tagName: 'BODY' } }, false],
    ])('TC-65-J08 the "[" shortcut (%j) toggles: %s', (event, expected) => {
        expect(isRailShortcut(event)).toBe(expected);
    });

    it('TC-65-J09 the width is CSS from <html>: 88 px, 240 px when expanded on a desktop or opened on a tablet, instant under reduced motion', () => {
        const rule = css.slice(css.indexOf('@utility nav-rail-width'), css.indexOf('@utility animate-rail-tooltip'));
        expect(css).toContain('--rail-expanded: 240px;');
        expect(rule).toContain('@container shell (min-width: 1280px)');
        expect(rule).toContain(":root[data-rail='expanded'] &");
        expect(rule).toContain(':root[data-rail-open] &');
        expect(rule).toContain('var(--duration-spring-smooth) var(--easing-spring-smooth)');
        expect(rule).toMatch(/@variant reduce-motion \{\s*transition: none;/);
    });
});

/** PB-65: Reduce motion as a setting that overrides the device. */
describe('reduce motion setting', () => {
    it('TC-65-J10 maps the setting to MotionConfig and to <html data-motion>', () => {
        expect(MOTION_CONFIG).toEqual({ system: 'user', on: 'always', off: 'never' });
        expect(MOTION_ATTRIBUTE).toEqual({ system: null, on: 'reduce', off: 'full' });
    });

    it('TC-65-J11 applyMotion sets or clears the attribute at once', () => {
        const doc = fakeDoc();
        applyMotion('on', doc);
        expect(doc.documentElement.dataset.motion).toBe('reduce');
        applyMotion('off', doc);
        expect(doc.documentElement.dataset.motion).toBe('full');
        applyMotion('system', doc);
        expect(doc.documentElement.dataset.motion).toBeUndefined();
    });

    it('TC-65-J12 the CSS follows the setting: forced on, forced off, or the device', () => {
        expect(css).toMatch(/@custom-variant reduce-motion \{\s*&:where\(\[data-motion='reduce'\], \[data-motion='reduce'\] \*\)/);
        expect(css).toContain("&:where(:not([data-motion='full'], [data-motion='full'] *))");
        expect(theme).toContain(':root:not([data-motion="full"]) *');
        expect(theme).toContain(':root[data-motion="reduce"] *');
        expect(css).not.toMatch(/^\s+@media \(prefers-reduced-motion: reduce\) \{\s*&\[data-state/m);
    });
});

/** PB-65: the account menu's items per account type and screen size. */
describe('account menu', () => {
    const individual = { account_type: 'individual', portal: 'individual' };
    const admin = { account_type: 'admin', portal: 'admin' };
    const extra = [{ href: '/investor/investments', label: 'Investments', icon: 'list' }];
    const labels = (items) => items.map((item) => item.label);

    it('TC-65-J13 on a desktop: Profile & KYC, Settings, Help & FAQ, Terms & Privacy; no navigation or theme', () => {
        expect(labels(accountMenuItems(individual, { extraItems: extra }))).toEqual(['Profile & KYC', 'Settings', 'Help & FAQ', 'Terms & Privacy']);
        expect(accountMenuItems(individual)[0].href).toBe('/individual/kyc');
        expect(accountMenuItems(individual)[1].href).toBe('/individual/settings');
    });

    it('TC-65-J14 an administrator has no Profile & KYC', () => {
        expect(labels(accountMenuItems(admin))).toEqual(['Settings', 'Help & FAQ', 'Terms & Privacy']);
        expect(accountMenuItems(admin)[0].href).toBe('/admin/settings');
    });

    it('TC-65-J15 on a phone the theme and the overflow navigation follow the account items', () => {
        expect(labels(accountMenuItems(individual, { phone: true, extraItems: extra }))).toEqual(['Profile & KYC', 'Settings', 'Help & FAQ', 'Terms & Privacy', 'Use dark theme', 'Investments']);
        expect(labels(accountMenuItems(individual, { phone: true, dark: true }))).toContain('Use light theme');
    });
});
