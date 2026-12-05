import { Link } from '@inertiajs/react';
import { LayoutGroup, motion } from 'motion/react';
import { useEffect, useRef } from 'react';
import { PLATFORM_NAME } from '../lib/brand';
import cx from '../lib/cx';
import { duration, settle, spring, useReducedMotion } from '../lib/motion';
import { useScrollEdges } from '../lib/scrollEdges';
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
 * In the collapsed rail, labels are tooltips (v2 rail tooltips; and each link's accessible name);
 * PB-65: expanded (`expanded`, toggled by `onToggle` and "["; see lib/rail.js), each item shows
 * its label and the tooltips are off, since the labels are already visible. The bar shows the first
 * group only, with `short` labels where a full one doesn't fit 390 px; the accessible name stays
 * the full label, and the short one is always part of it (WCAG 2.5.3, label in name). Items with
 * `bar: false` are in the profile menu on phones.
 *
 * PB-40: the rail never hides its controls. It is a three-part column: the logo at the top, the
 * items in the middle, and the footer (theme switch, collapse toggle) pinned at the bottom. When
 * the items don't fit (a short window, an expanded rail with section headings), only the middle
 * scrolls, with no visible scrollbar and a soft fade at an edge while there is more that way
 * (`scroll-fade`, useScrollEdges). The current page's item is scrolled into view on load.
 */
export default function NavRail({ portal, groups = [], footer, layout = 'auto', expanded = false, onToggle }) {
    const primary = (groups[0]?.items ?? []).filter((item) => item.bar !== false);
    const auto = layout === 'auto';
    const reduced = useReducedMotion();
    // Labels fade in after the width settles, but not on the first paint of an expanded rail.
    const mounted = useRef(false);
    useEffect(() => {
        mounted.current = true;
    }, []);
    const labelMotion = {
        initial: mounted.current ? { opacity: 0 } : false,
        animate: { opacity: 1 },
        transition: reduced ? { duration: 0 } : { delay: settle.smooth / 1000, duration: duration.fast },
    };
    const items = groups.flatMap((group) => group.items);
    const footerContent = typeof footer === 'function' ? footer(expanded) : footer;
    const scroller = useScrollEdges();
    // The rail stays mounted between pages, so this runs once: the current page's item in view.
    useEffect(() => {
        scroller.ref.current?.querySelector('[aria-current="page"]')?.scrollIntoView?.({ block: 'nearest' });
    }, [scroller.ref]);

    return (
        <>
            {/* The rail: 768 px and up. PB-65: collapsed (88 px, icon tooltips) or expanded
                (about 240 px, icon and label, with caption headings between sections). */}
            {layout !== 'bar' && (
                <nav
                    aria-label={`${portal} portal`}
                    data-expanded={expanded || undefined}
                    className={cx('nav-rail-width h-full flex-col gap-4 overflow-hidden rounded-xl bg-surface px-3 py-6 shadow-card', auto ? 'hidden @bp-md/shell:flex' : 'flex')}
                >
                    <Link
                        href="/"
                        aria-label={`${PLATFORM_NAME}, home`}
                        className={cx('grid size-12 shrink-0 place-items-center rounded-lg', expanded ? 'ms-2 self-start' : 'self-center')}
                    >
                        <Wordmark mark />
                    </Link>

                    <LayoutGroup id="nav-rail">
                        {/* layoutScroll: Motion measures the sliding pill inside a scrolled region correctly. */}
                        <motion.div layoutScroll className="scroll-fade -mx-3 -my-1 min-h-0 flex-1 px-3 py-1" {...scroller}>
                            <ul className="flex w-full flex-col gap-1">
                                {items.map((item, index) => {
                                    const heading = expanded && item.section && item.section !== items[index - 1]?.section;
                                    return (
                                        <li key={item.href}>
                                            {heading && (
                                                <motion.p {...labelMotion} className="px-5 pt-3 pb-1 text-caption whitespace-nowrap text-ink-muted uppercase">
                                                    {item.section}
                                                </motion.p>
                                            )}
                                            <Tooltip content={item.label} side="right" variant="rail" disabled={expanded}>
                                                <Link
                                                    href={item.href}
                                                    aria-label={item.label}
                                                    aria-current={item.active ? 'page' : undefined}
                                                    className={cx(
                                                        'relative flex h-(--rail-item) w-full items-center gap-3 rounded-lg px-5 transition-colors duration-(--duration-fast) ease-out',
                                                        item.active ? 'text-on-accent' : 'text-ink-muted hover:bg-surface-hover hover:text-ink',
                                                    )}
                                                >
                                                    {item.active && <Pill />}
                                                    <Icon name={item.icon} size={22} className="relative shrink-0" />
                                                    {expanded && (
                                                        <motion.span {...labelMotion} aria-hidden="true" className="relative text-body-strong whitespace-nowrap">
                                                            {item.label}
                                                        </motion.span>
                                                    )}
                                                </Link>
                                            </Tooltip>
                                        </li>
                                    );
                                })}
                            </ul>
                        </motion.div>
                    </LayoutGroup>

                    <div className={cx('flex shrink-0 flex-col gap-2', expanded ? 'items-stretch' : 'items-center')}>
                        {footerContent}
                        {onToggle && (
                            <Tooltip content={expanded ? 'Collapse' : 'Expand'} side="right" variant="rail" disabled={expanded}>
                                <button
                                    type="button"
                                    onClick={onToggle}
                                    aria-expanded={expanded}
                                    aria-keyshortcuts="["
                                    aria-label={expanded ? 'Collapse sidebar' : 'Expand sidebar'}
                                    className="flex h-12 w-full items-center gap-3 rounded-lg px-5 text-ink-muted transition-colors duration-(--duration-fast) ease-out hover:bg-surface-hover hover:text-ink"
                                >
                                    <Icon name="sidebar" size={22} className="shrink-0" />
                                    {expanded && (
                                        <motion.span {...labelMotion} aria-hidden="true" className="text-body whitespace-nowrap">
                                            Collapse
                                        </motion.span>
                                    )}
                                </button>
                            </Tooltip>
                        )}
                    </div>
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
