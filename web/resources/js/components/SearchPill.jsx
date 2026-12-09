import { useEffect, useState } from 'react';
import { shortcutHint } from '../lib/commandPalette';
import Icon from './Icon';

/**
 * The search pill in every portal's top bar (PB-71): the magnifying glass, "Search" and the
 * keyboard hint for this device (⌘K on a Mac, iPhone or iPad, Ctrl K elsewhere) in a <kbd>. It
 * opens the command palette, as the shortcut does from anywhere on the page.
 *
 *   <SearchPill ref={pill} onClick={() => setOpen(true)} expanded={open} />
 *
 * Below 768 px it is a round tile like the bell beside it, the icon alone: the word and the hint
 * hide (a phone has no keyboard to press them on). "Search", its visible word, is its accessible
 * name at every width (visually hidden on a phone), and aria-keyshortcuts names the shortcut.
 *
 * The hint is worked out after the first render: the server can't know the device, so the first
 * paint says Ctrl K and a Mac corrects it at once, rather than the two renders disagreeing.
 */
export default function SearchPill({ ref, onClick, expanded = false }) {
    const [hint, setHint] = useState(() => shortcutHint({ platform: '' }));
    useEffect(() => setHint(shortcutHint()), []);

    return (
        <button
            ref={ref}
            type="button"
            onClick={onClick}
            aria-haspopup="dialog"
            aria-expanded={expanded}
            aria-keyshortcuts={hint.aria}
            className="flex h-14 min-w-14 items-center justify-center gap-3 rounded-pill bg-surface text-ink shadow-card transition-colors duration-(--duration-fast) ease-out hover:bg-surface-hover @bp-md/shell:justify-start @bp-md/shell:pr-3 @bp-md/shell:pl-5"
        >
            <Icon name="magnifying-glass" />
            {/* Its accessible name, read on a phone too, where it is visually hidden. */}
            <span className="sr-only text-body text-ink-muted @bp-md/shell:not-sr-only">Search</span>
            {/* The shortcut is read from aria-keyshortcuts, so the hint isn't read twice. */}
            <kbd aria-hidden="true" className="hidden rounded-xs bg-surface-sunken px-2 py-0.5 font-sans text-small text-ink-muted tabular-nums @bp-md/shell:inline">{hint.label}</kbd>
        </button>
    );
}
