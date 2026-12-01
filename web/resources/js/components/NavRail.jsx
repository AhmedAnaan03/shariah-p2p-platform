import { Link } from '@inertiajs/react';
import { LayoutGroup, motion } from 'motion/react';
import { PLATFORM_NAME } from '../lib/brand';
import cx from '../lib/cx';
import { spring } from '../lib/motion';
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
 * PortalLayout renders it once inside the persistent layout, so it never remounts between pages,
 * and the active item's accent pill slides from the old item to the new one on spring.snappy
 * (2-Motion.md, pattern 1: a shared layoutId, one per list). Reduced motion: the pill jumps. The rail and the bar are two separate lists:
 * the shell's container queries show one and hide the other with `display`, so the hidden one is
 * out of the accessibility tree too.
 *
 * In the rail, labels are tooltips (and each link's accessible name). The bar shows the first
 * group only, with `short` labels where a full one doesn't fit 390 px; the accessible name stays
 * the full label, and the short one is always part of it (WCAG 2.5.3, label in name). Other groups
 * (the admin's local-only Demo controls) are in the profile menu on phones.
 */
export default function NavRail({ portal, groups = [], footer, layout = 'auto' }) {
    const primary = (groups[0]?.items ?? []).filter((item) => item.bar !== false);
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

                    <LayoutGroup id="nav-rail">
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
                                                    'relative grid h-(--rail-item) w-16 place-items-center rounded-lg transition-colors duration-(--duration-fast) ease-out',
                                                    item.active ? 'text-on-accent' : 'text-ink-muted hover:bg-surface-hover hover:text-ink',
                                                )}
                                            >
                                                {item.active && <Pill />}
                                                <Icon name={item.icon} size={22} className="relative" />
                                            </Link>
                                        </Tooltip>
                                    </li>
                                ))}
                        </ul>
                    </LayoutGroup>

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
                    <LayoutGroup id="nav-bar">
                        {primary.map((item) => (
                            <Link
                                key={item.href}
                                href={item.href}
                                aria-label={item.label}
                                aria-current={item.active ? 'page' : undefined}
                                className={cx(
                                    'relative flex h-(--rail-item) min-w-14 flex-1 flex-col items-center justify-center gap-0.5 rounded-lg px-1 transition-colors duration-(--duration-fast) ease-out',
                                    item.active ? 'text-on-accent' : 'text-ink-muted hover:text-ink',
                                )}
                            >
                                {item.active && <Pill />}
                                <Icon name={item.icon} size={22} className="relative" />
                                <span aria-hidden="true" className="relative text-caption tracking-normal whitespace-nowrap normal-case">
                                    {item.short ?? item.label}
                                </span>
                            </Link>
                        ))}
                    </LayoutGroup>
                </nav>
            )}
        </>
    );
}

/** The active item's accent pill. Shared by layoutId within its LayoutGroup, so Motion slides it to the new item. */
function Pill() {
    return <motion.span aria-hidden="true" layoutId="nav-pill" transition={spring.snappy} className="absolute inset-0 rounded-lg bg-accent" />;
}
