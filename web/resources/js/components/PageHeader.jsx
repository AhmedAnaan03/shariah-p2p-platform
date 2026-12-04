import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { PLATFORM_NAME } from '../lib/brand';
import cx from '../lib/cx';
import { applyTheme, systemTheme, useDocumentTheme } from '../lib/theme';
import useMediaQuery, { PHONE } from '../lib/useMediaQuery';
import Avatar from './Avatar';
import DropdownMenu from './DropdownMenu';
import EmptyState from './EmptyState';
import Icon from './Icon';
import ModeSwitch from './ModeSwitch';
import Popover from './Popover';
import Sheet from './Sheet';
import StatusBadge from './StatusBadge';
import Wordmark from './Wordmark';

/**
 * The top of every portal page in design system v2 (index.d.ts, PageHeader; README, "Layout"):
 * the page title large on the canvas, the breadcrumbs above it, and on the right the header
 * chips: the investor's Shariah-only switch, the notifications bell (a 56 px round tile) and the
 * profile chip (avatar, name, uppercase role) that opens the account menu.
 *
 *   <PageHeader title="Marketplace" subtitle="..." breadcrumb={<Breadcrumbs .../>} modeSwitch={...} user={user} />
 *
 * The title is the page's h1. Below 768 px the chips move to a row above the title, beside the
 * "a" placeholder mark (the rail with its mark is a bottom bar there), the title drops to 32 px,
 * and the profile chip shows only the avatar (the name stays its accessible name).
 *
 * PB-65: a Settings button (gear) beside the bell, and a cleaner account menu: a header with the
 * name, email, account type and verification status, then Profile & KYC, Settings, Help & FAQ,
 * Terms & Privacy and Sign out. Only on a phone does it also hold what the rail has on a desktop
 * but the bottom bar has no room for: the theme and the overflow navigation (`extraItems`).
 */
export default function PageHeader({ title, subtitle, breadcrumb, modeSwitch, user, unread = 0, extraItems = [] }) {
    return (
        // One set of chips, reordered rather than rendered twice: on a phone the mark and the chips
        // share the first row and the title takes the next; from 768 px the title is on the left and
        // the chips on the right. The DOM order (title, then chips) is the reading order at any width.
        <header className="flex flex-wrap items-center justify-between gap-x-6 gap-y-4 pt-3 pb-6 @bp-md/shell:flex-nowrap @bp-md/shell:pb-8">
            <Link href="/" aria-label={`${PLATFORM_NAME}, home`} className="order-1 grid size-12 place-items-center rounded-lg @bp-md/shell:hidden">
                <Wordmark mark />
            </Link>

            <div className="order-3 min-w-0 basis-full @bp-md/shell:order-1 @bp-md/shell:basis-auto">
                {breadcrumb && <div className="mb-2 min-w-0">{breadcrumb}</div>}
                <h1 className="text-page-title-compact text-ink @bp-md/shell:text-page-title">{title}</h1>
                {subtitle && <p className="mt-1.5 max-w-prose text-body text-ink-muted">{subtitle}</p>}
            </div>

            <div className="order-2 flex shrink-0 items-center gap-3">
                {modeSwitch && <ModeSwitch mode={modeSwitch.mode} onChange={modeSwitch.change} disabledReason={modeSwitch.disabledReason} />}
                <NotificationsBell unread={unread} />
                {user && <SettingsButton href={`/${user.portal}/settings`} />}
                {user && <ProfileChip user={user} extraItems={extraItems} />}
            </div>
        </header>
    );
}

/** The bell: a round tile. Notifications arrive with PB-39; until then it opens an empty state. */
function NotificationsBell({ unread }) {
    const label = unread === 0 ? 'Notifications, none unread' : `Notifications, ${unread} unread`;

    return (
        <Popover
            label="Notifications"
            trigger={
                <button
                    type="button"
                    aria-label={label}
                    className="relative grid size-14 place-items-center rounded-full bg-surface text-ink shadow-card transition-colors duration-(--duration-fast) ease-out hover:bg-surface-hover"
                >
                    <Icon name="bell" />
                    {unread > 0 && <span aria-hidden="true" className="absolute top-3.5 right-4 size-2.5 rounded-full bg-danger ring-2 ring-surface" />}
                </button>
            }
        >
            <p className="border-b border-line px-4 py-3 text-caption text-ink-muted uppercase">Notifications</p>
            <EmptyState kind="notifications" title="No notifications yet" compact>
                We'll tell you here when something needs your attention.
            </EmptyState>
        </Popover>
    );
}

/** PB-65: the Settings page, a round tile beside the bell. */
function SettingsButton({ href }) {
    return (
        <Link
            href={href}
            aria-label="Settings"
            className="grid size-14 place-items-center rounded-full bg-surface text-ink shadow-card transition-colors duration-(--duration-fast) ease-out hover:bg-surface-hover"
        >
            <Icon name="gear" />
        </Link>
    );
}

/** The menu's header: who is signed in, the account type and the verification status. */
function MenuHeader({ user }) {
    return (
        <span className="block space-y-1.5">
            <span className="block text-body-strong text-ink">{user.name}</span>
            <span className="block text-small break-all text-ink-muted">{user.email}</span>
            <span className="flex flex-wrap items-center gap-2">
                <span className="text-caption text-ink-muted uppercase">{user.account_label}</span>
                {user.status && <StatusBadge status={user.status} size="sm" />}
            </span>
        </span>
    );
}

/**
 * The account menu's items for this user (PB-65). On a phone (`phone`), the theme and the
 * overflow navigation the bottom bar can't hold come after the account items.
 */
export function accountMenuItems(user, { phone = false, dark = false, extraItems = [], toggleTheme = () => {} } = {}) {
    return [
        ...(user.account_type !== 'admin' ? [{ icon: 'identification-card', label: 'Profile & KYC', href: `/${user.portal}/kyc` }] : []),
        { icon: 'gear', label: 'Settings', href: `/${user.portal}/settings` },
        { icon: 'question', label: 'Help & FAQ', href: '/#faq', external: true },
        { icon: 'scales', label: 'Terms & Privacy', href: '/terms' },
        ...(phone
            ? [
                  { icon: dark ? 'sun' : 'moon', label: dark ? 'Use light theme' : 'Use dark theme', onSelect: toggleTheme },
                  ...extraItems.map((item) => ({ icon: item.icon, label: item.label, href: item.href })),
              ]
            : []),
    ];
}

/**
 * The profile chip and its account menu: a dropdown from 768 px, and on a phone a bottom sheet
 * (v2 Sheet) with the same actions as full-width rows, easier to hit with a thumb.
 */
function ProfileChip({ user, extraItems }) {
    const dark = useDocumentTheme() === 'dark';
    const phone = useMediaQuery(PHONE);
    const [sheetOpen, setSheetOpen] = useState(false);

    function toggleTheme() {
        const next = dark ? 'light' : 'dark';
        applyTheme(next);
        router.patch('/account/theme', { theme: next, system: systemTheme() }, { preserveState: true, preserveScroll: true, only: ['theme'] });
    }

    const go = (item) => () => (item.external ? window.location.assign(item.href) : router.visit(item.href));
    const actions = accountMenuItems(user, { phone, dark, extraItems, toggleTheme }).map((item) => ({ ...item, onSelect: item.onSelect ?? go(item) }));
    // Sign-out is a POST (with the CSRF token), never a plain link.
    const signOut = { icon: 'sign-out', label: 'Sign out', onSelect: () => router.post('/logout') };

    const trigger = (
        // The accessible name is the visible name and role plus "account menu", so what a
        // voice-control user sees is what they can say (WCAG 2.5.3).
        <button
            type="button"
            onClick={phone ? () => setSheetOpen(true) : undefined}
            className={cx(
                'flex h-14 items-center gap-3 rounded-pill bg-surface px-2 text-left text-ink shadow-card transition-colors duration-(--duration-fast) ease-out hover:bg-surface-hover',
                '@bp-md/shell:pr-5',
            )}
        >
            <Avatar name={user.name} size={40} />
            <span className="sr-only min-w-0 @bp-md/shell:not-sr-only @bp-md/shell:grid">
                <span className="block max-w-40 truncate text-body-strong font-semibold">{user.name}</span>
                <span className="block text-caption text-ink-muted uppercase">{user.account_label}</span>
            </span>
            <span className="sr-only">, account menu</span>
        </button>
    );

    if (phone) {
        return (
            <>
                {trigger}
                <Sheet open={sheetOpen} onClose={() => setSheetOpen(false)} side="bottom" title="Account" description={`Signed in as ${user.email}`}>
                    <div className="mb-4">
                        <MenuHeader user={user} />
                    </div>
                    <ul className="-mx-3 space-y-1">
                        {[...actions, signOut].map((item) => (
                            <li key={item.label}>
                                <button
                                    type="button"
                                    onClick={() => {
                                        setSheetOpen(false);
                                        item.onSelect();
                                    }}
                                    className="flex h-12 w-full items-center gap-3 rounded-lg px-3 text-left text-body text-ink hover:bg-surface-sunken"
                                >
                                    <Icon name={item.icon} className="text-ink-muted" />
                                    {item.label}
                                </button>
                            </li>
                        ))}
                    </ul>
                </Sheet>
            </>
        );
    }

    return <DropdownMenu trigger={trigger} items={[{ heading: <MenuHeader user={user} /> }, '-', ...actions, '-', signOut]} />;
}
