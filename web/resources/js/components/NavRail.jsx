import { Link } from '@inertiajs/react';
import { PLATFORM_NAME } from '../lib/brand';
import cx from '../lib/cx';
import Icon from './Icon';
import Tooltip from './Tooltip';
import Wordmark from './Wordmark';

/**
 * The portal navigation in design system v2 (index.d.ts, NavRail; README, "Layout"): a floating
 * 88 px rail of icons on the left, and below 768 px a floating bottom bar with an icon and a
 * short label per item. Both come from the same `groups` (navigationFor() in navigation.js), so
 * each role sees exactly its own links and the active one is marked aria-current="page".
 *
 *   <NavRail portal="Investor" groups={navigation.groups} footer={<ThemeToggle vertical />} />
 *   <NavRail ... layout="rail" />   only the rail; layout="bar" only the bar, in the page flow
 *                                   rather than fixed to the screen (the design preview)
 *
 * PortalLayout renders it once inside the persistent layout, so it never remounts between pages
 * (REDESIGN-3 slides the accent pill between items). The rail and the bar are two separate lists:
 * the shell's container queries show one and hide the other with `display`, so the hidden one is
 * out of the accessibility tree too.
 *
 * In the rail, labels are tooltips (and each link's accessible name). The bar shows the first
 * group only, with `short` labels where a full one doesn't fit 390 px; the accessible name stays
 * the full label, and the short one is always part of it (WCAG 2.5.3, label in name). Other groups
 * (the admin's local-only Demo controls) are in the profile menu on phones.
 */
export default function NavRail({ portal, groups = [], footer, layout = 'auto' }) {
    const primary = groups[0]?.items ?? [];
    const auto = layout === 'auto';

    return (
        <>
            {/* The rail: 768 px and up. */}
            {layout !== 'bar' && (
                <nav
                    aria-label={`${portal} portal`}
                    className={cx(
                        'h-full w-(--rail) flex-col items-center gap-6 rounded-xl bg-surface px-3 py-6 shadow-card',
                        auto ? 'hidden @bp-md/shell:flex' : 'flex',
                    )}
                >
                    <Link href="/" aria-label={`${PLATFORM_NAME}, home`} className="grid size-12 place-items-center rounded-lg">
                        <Wordmark mark />
                    </Link>

                    <ul className="flex flex-col gap-2">
                        {groups
                            .flatMap((group) => group.items)
                            .map((item) => (
                                <li key={item.href}>
                                    <Tooltip content={item.label} side="right">
                                        <Link
                                            href={item.href}
                                            aria-label={item.label}
                                            aria-current={item.active ? 'page' : undefined}
                                            className={cx(
                                                'grid h-(--rail-item) w-16 place-items-center rounded-lg transition-colors duration-(--duration-fast) ease-out',
                                                item.active ? 'bg-accent text-on-accent' : 'text-ink-muted hover:bg-surface-hover hover:text-ink',
                                            )}
                                        >
                                            <Icon name={item.icon} size={22} />
                                        </Link>
                                    </Tooltip>
                                </li>
                            ))}
                    </ul>

                    {footer && <div className="mt-auto flex flex-col items-center gap-2">{footer}</div>}
                </nav>
            )}

            {/* The bottom bar: below 768 px. */}
            {layout !== 'rail' && (
                <nav
                    aria-label={`${portal} portal`}
                    className={cx(
                        'flex justify-between gap-0.5 rounded-2xl bg-surface/80 p-2 shadow-card backdrop-blur-nav',
                        auto && 'fixed inset-x-3 bottom-3 z-(--z-nav) @bp-md/shell:hidden',
                    )}
                >
                    {primary.map((item) => (
                        <Link
                            key={item.href}
                            href={item.href}
                            aria-label={item.label}
                            aria-current={item.active ? 'page' : undefined}
                            className={cx(
                                'flex h-(--rail-item) min-w-14 flex-1 flex-col items-center justify-center gap-0.5 rounded-lg px-1 transition-colors duration-(--duration-fast) ease-out',
                                item.active ? 'bg-accent text-on-accent' : 'text-ink-muted hover:text-ink',
                            )}
                        >
                            <Icon name={item.icon} size={22} />
                            <span aria-hidden="true" className="text-caption tracking-normal whitespace-nowrap normal-case">
                                {item.short ?? item.label}
                            </span>
                        </Link>
                    ))}
                </nav>
            )}
        </>
    );
}
