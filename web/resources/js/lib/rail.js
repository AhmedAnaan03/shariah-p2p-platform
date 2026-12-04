import { router, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import useMediaQuery from './useMediaQuery';

/** The shell width from which the saved choice applies (bp-xl). Below it the rail starts collapsed. */
export const DESKTOP = '(min-width: 1280px)';

/** Whether a key press is the rail shortcut: "[" on its own, not while typing in a field. */
export function isRailShortcut(event) {
    if (event.key !== '[' || event.metaKey || event.ctrlKey || event.altKey) return false;
    const target = event.target;
    const tag = target?.tagName;
    return !(tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || target?.isContentEditable);
}

/**
 * What a toggle does (pure, so it is unit-tested): on a desktop it flips the saved choice and
 * saves it; on a tablet it flips the rail opened for this view, saving nothing.
 *
 * @returns {{ choice: string, open: boolean, save: string|null }}
 */
export function nextRailState({ desktop, choice, open }) {
    if (desktop) {
        const next = choice === 'expanded' ? 'collapsed' : 'expanded';
        return { choice: next, open, save: next };
    }
    return { choice, open: !open, save: null };
}

/** Whether the rail shows expanded: the saved choice on a desktop, the view's own state on a tablet. */
export function isExpanded({ desktop, choice, open }) {
    return desktop ? choice === 'expanded' : open;
}

/**
 * PB-65: the nav rail expanded (about 240 px, icons and labels) or collapsed (88 px, icons).
 *
 * On a desktop shell (1280 px and up) it follows the saved choice (users.sidebar, the same
 * setting as Settings, Appearance): toggling it changes <html data-rail> at once and saves it. On
 * a tablet (768 to 1279 px) it starts collapsed whatever is saved, and toggling opens it for this
 * view only (<html data-rail-open>), never saved. CSS reads both attributes for the width, so the
 * server's first paint and React agree. "[" toggles it, except while typing in a field.
 *
 * @returns {{ expanded: boolean, toggle: () => void }}
 */
export function useRail(doc = globalThis.document) {
    const saved = usePage().props.preferences?.sidebar ?? 'collapsed';
    const desktop = useMediaQuery(DESKTOP);
    const [choice, setChoice] = useState(saved);
    const [open, setOpen] = useState(false);

    // A saved change from elsewhere (Settings, Appearance) wins.
    useEffect(() => setChoice(saved), [saved]);

    const expanded = isExpanded({ desktop, choice, open });

    const toggle = useCallback(() => {
        const next = nextRailState({ desktop, choice, open });
        setChoice(next.choice);
        setOpen(next.open);
        if (next.save) {
            doc.documentElement.dataset.rail = next.save;
            router.patch('/account/appearance', { sidebar: next.save }, { preserveScroll: true, preserveState: true, only: ['preferences'] });
        } else if (next.open) {
            doc.documentElement.dataset.railOpen = 'true';
        } else {
            delete doc.documentElement.dataset.railOpen;
        }
    }, [desktop, choice, open, doc]);

    // Leaving the tablet width closes a rail opened for the view.
    useEffect(() => {
        if (desktop && open) {
            setOpen(false);
            delete doc.documentElement.dataset.railOpen;
        }
    }, [desktop, open, doc]);

    useEffect(() => {
        const onKey = (event) => {
            if (isRailShortcut(event)) {
                event.preventDefault();
                toggle();
            }
        };
        globalThis.window?.addEventListener('keydown', onKey);
        return () => globalThis.window?.removeEventListener('keydown', onKey);
    }, [toggle]);

    return { expanded, toggle };
}
