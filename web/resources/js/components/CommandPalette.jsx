import * as RadixDialog from '@radix-ui/react-dialog';
import { router } from '@inertiajs/react';
import { AnimatePresence, motion } from 'motion/react';
import { useEffect, useMemo, useRef, useState } from 'react';
import cx from '../lib/cx';
import { announcement, createSearch, focusPill, isSearchable, moveSelection, paletteOptions, postSuggestions, seeAllUrl } from '../lib/commandPalette';
import { exit, fade, spring, useReducedMotion } from '../lib/motion';
import useMediaQuery, { PHONE } from '../lib/useMediaQuery';
import { Scrim } from './Dialog';
import Icon from './Icon';
import Money from './Money';
import Spinner from './Spinner';
import StatusBadge from './StatusBadge';

const LISTBOX = 'palette-listbox';

/**
 * The command palette (PB-71): search every record this user may see, the marketplace and the
 * portal's pages, from any page, without leaving it.
 *
 *   <CommandPalette open={open} onClose={() => setOpen(false)} pill={pillRef} />
 *
 * - A modal dialog (Radix): focus is trapped inside; it opens with the cursor in the box, and
 *   closing it (Esc, the scrim, opening a result) gives focus back to the search pill.
 * - Search as you type through lib/commandPalette.js: 200 ms after the last key press (a
 *   reference straight away), the older request cancelled, the loading spinner only after 150 ms.
 *   The server decides what this user may find; the palette never sends a scope.
 * - The combobox pattern: the box is a combobox that owns the listbox of results; arrow keys move
 *   the selection (aria-activedescendant), Enter opens it, the mouse works too, and a polite live
 *   region says how many results there are.
 * - An empty box lists the portal's main pages. Nothing typed is ever kept: no history.
 *
 * Design system v2: a surface-raised panel with shadow-overlay over the blurred scrim (Modal); on
 * a phone a full-screen sheet. Motion: the panel scales in on spring.smooth, the phone sheet rises
 * from below; under reduced motion both only fade.
 */
export default function CommandPalette({ open, onClose, pill, seeAll = true, fetch = postSuggestions }) {
    const reduced = useReducedMotion();
    const phone = useMediaQuery(PHONE);
    const input = useRef(null);
    const [state, setState] = useState({ query: '', status: 'idle', loading: false, data: null });
    const [active, setActive] = useState(-1);
    const search = useRef(null);

    // A fresh search each time it opens; disposed (and forgotten) when it closes.
    useEffect(() => {
        if (!open) return undefined;
        const runner = createSearch({ fetch, onChange: (next) => setState(next) });
        search.current = runner;
        runner.type('');
        return () => {
            runner.dispose();
            search.current = null;
            setState({ query: '', status: 'idle', loading: false, data: null });
            setActive(-1);
        };
    }, [open, fetch]);

    const { options, groups, exact } = useMemo(() => paletteOptions(state.data, state.query, { seeAll }), [state.data, state.query, seeAll]);

    // A new answer selects its first result, so Enter opens the exact match straight away.
    useEffect(() => setActive(options.length > 0 && state.query.trim() !== '' ? 0 : -1), [options, state.query]);

    const choose = (option) => {
        if (!option) return;
        const url = option.url ?? (option.ref ? seeAllUrl(option.ref) : null);
        onClose();
        if (url) router.visit(url);
    };

    const onKeyDown = (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            if (active >= 0) {
                choose(options[active]);
            } else if (seeAll && isSearchable(state.query)) {
                choose({ url: seeAllUrl(state.query) });
            }
            return;
        }
        const next = moveSelection(active, event.key, options.length);
        if (next !== null && (event.key === 'ArrowDown' || event.key === 'ArrowUp' || !event.target.value)) {
            event.preventDefault();
            setActive(next);
        }
    };

    const activeId = options[active]?.id;
    useEffect(() => {
        if (activeId) document.getElementById(activeId)?.scrollIntoView?.({ block: 'nearest' });
    }, [activeId]);

    const panelMotion = reduced
        ? { initial: { opacity: 0 }, animate: { opacity: 1, transition: fade }, exit: { opacity: 0, transition: exit } }
        : phone
          ? { initial: { y: '100%' }, animate: { y: 0, transition: spring.smooth }, exit: { y: '100%', transition: exit } }
          : { initial: { opacity: 0, scale: 0.97 }, animate: { opacity: 1, scale: 1, transition: spring.smooth }, exit: { opacity: 0, scale: 0.97, transition: exit } };

    return (
        <RadixDialog.Root open={open} onOpenChange={(next) => !next && onClose()}>
            <AnimatePresence>
                {open && (
                    <RadixDialog.Portal forceMount>
                        <Scrim />
                        <RadixDialog.Content
                            forceMount
                            asChild
                            onOpenAutoFocus={(event) => {
                                event.preventDefault();
                                input.current?.focus();
                            }}
                            onCloseAutoFocus={(event) => {
                                event.preventDefault();
                                focusPill(pill?.current);
                            }}
                        >
                            <motion.div
                                {...panelMotion}
                                className={cx(
                                    'fixed z-(--z-overlay) flex flex-col overflow-hidden bg-surface-raised shadow-overlay',
                                    phone ? 'inset-0' : 'top-24 left-1/2 max-h-[calc(100dvh-12rem)] w-[calc(100%-2rem)] max-w-160 -translate-x-1/2 rounded-xl',
                                )}
                            >
                                <RadixDialog.Title className="sr-only">Search</RadixDialog.Title>
                                <RadixDialog.Description className="sr-only">
                                    Type to search. Use the up and down arrow keys to move through the results and Enter to open one.
                                </RadixDialog.Description>

                                <div className="flex items-center gap-3 border-b border-line px-5 py-4">
                                    <Icon name="magnifying-glass" className="shrink-0 text-ink-muted" />
                                    <input
                                        ref={input}
                                        type="text"
                                        role="combobox"
                                        aria-label="Search"
                                        aria-expanded={options.length > 0}
                                        aria-controls={LISTBOX}
                                        aria-autocomplete="list"
                                        aria-activedescendant={activeId}
                                        autoComplete="off"
                                        autoCorrect="off"
                                        autoCapitalize="off"
                                        spellCheck={false}
                                        enterKeyHint="search"
                                        placeholder="Search by reference, name or page"
                                        value={state.query}
                                        onChange={(event) => search.current?.type(event.target.value)}
                                        onKeyDown={onKeyDown}
                                        className="min-w-0 flex-1 bg-transparent text-body-lg text-ink outline-none placeholder:text-ink-subtle"
                                    />
                                    {state.loading && <Spinner size={18} label="Searching" className="shrink-0 text-ink-muted" />}
                                    <RadixDialog.Close asChild>
                                        <button
                                            type="button"
                                            className="shrink-0 rounded-pill px-2 py-1 text-small text-ink-muted transition-colors duration-(--duration-fast) hover:bg-surface-hover hover:text-ink"
                                        >
                                            {phone ? 'Close' : <kbd className="font-sans">Esc</kbd>}
                                            {!phone && <span className="sr-only"> Close</span>}
                                        </button>
                                    </RadixDialog.Close>
                                </div>

                                {/* A tab stop of its own, so a keyboard can scroll a long list (axe: scrollable-region-focusable); the arrow keys in the box move the selection. */}
                                <div tabIndex={0} className="min-h-0 flex-1 overflow-y-auto p-2 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-focus-ring">
                                    <PaletteNotice state={state} hasOptions={options.length > 0} />
                                    <div role="listbox" id={LISTBOX} aria-label="Search results">
                                        {exact && (
                                            <div role="group" aria-label="Exact match">
                                                <Option option={exact} selected={activeId === exact.id} onChoose={choose} onHover={() => setActive(0)} />
                                            </div>
                                        )}
                                        {groups.map((group) => (
                                            <div key={group.key} role="group" aria-labelledby={`palette-group-${group.key}`}>
                                                <p id={`palette-group-${group.key}`} role="presentation" className="px-3 pt-3 pb-1 text-caption text-ink-muted uppercase">
                                                    {group.label}
                                                </p>
                                                {group.results.map((option) => (
                                                    <Option
                                                        key={option.id}
                                                        option={option}
                                                        selected={activeId === option.id}
                                                        onChoose={choose}
                                                        onHover={() => setActive(options.indexOf(option))}
                                                    />
                                                ))}
                                            </div>
                                        ))}
                                        {options.at(-1)?.kind === 'see-all' && (
                                            <Option option={options.at(-1)} selected={activeId === 'palette-see-all'} onChoose={choose} onHover={() => setActive(options.length - 1)} />
                                        )}
                                    </div>
                                </div>

                                <p aria-live="polite" className="sr-only">
                                    {announcement(state, options)}
                                </p>
                            </motion.div>
                        </RadixDialog.Content>
                    </RadixDialog.Portal>
                )}
            </AnimatePresence>
        </RadixDialog.Root>
    );
}

/** One result: its reference, label and detail on the left; its status and amount on the right. */
export function Option({ option, selected, onChoose, onHover }) {
    const seeAll = option.kind === 'see-all';

    return (
        <div
            id={option.id}
            role="option"
            aria-selected={selected}
            // Keeps focus in the box, so the arrow keys still work after a click.
            onMouseDown={(event) => event.preventDefault()}
            onClick={() => onChoose(option)}
            onMouseMove={selected ? undefined : onHover}
            className={cx(
                'flex cursor-pointer items-center gap-3 rounded-sm px-3 py-2.5 text-ink',
                selected ? 'bg-surface-hover-strong' : 'hover:bg-surface-hover',
                seeAll && 'mt-1 text-accent-ink',
            )}
        >
            <Icon name={seeAll ? 'magnifying-glass' : ICONS[option.type] ?? 'file-text'} className="shrink-0 text-ink-muted" />
            <span className="min-w-0 flex-1">
                <span className="block truncate text-body-strong">{option.title}</span>
                {(option.ref || option.detail) && (
                    <span className="block truncate text-small text-ink-muted">
                        {option.ref && <span className="tabular-nums">{option.ref}</span>}
                        {option.ref && option.detail && ' · '}
                        {option.detail}
                    </span>
                )}
            </span>
            {(option.status || option.amount != null) && (
                <span className="flex shrink-0 flex-col items-end gap-1">
                    {option.status && (
                        <StatusBadge status={option.status} size="sm">
                            {option.status_label ?? undefined}
                        </StatusBadge>
                    )}
                    {option.amount != null && <Money value={Number(option.amount)} />}
                </span>
            )}
            {selected && <Icon name="arrow-right" size={16} className="shrink-0 text-ink-muted" />}
        </div>
    );
}

/** What a kind of result looks like, in the icon set the rail uses. */
const ICONS = {
    User: 'user',
    Campaign: 'storefront',
    'Financing request': 'bank',
    Pledge: 'hand-coins',
    'Wallet transaction': 'wallet',
    'Schedule row': 'calendar-blank',
    'Business report': 'scales',
    'KYC update': 'identification-card',
    'Verification decision': 'user-check',
    'Reviewer note': 'clipboard-text',
    'Audit entry': 'clock-counter-clockwise',
    Document: 'file-text',
    Notification: 'bell',
    Page: 'arrow-right',
};

/** A line in place of results: too short to search, nothing found, slow down, or unavailable. */
function PaletteNotice({ state, hasOptions }) {
    const query = state.query.trim();
    let text = null;
    if (state.status === 'throttled') text = 'Slow down. Searching again in a moment.';
    else if (state.status === 'error') text = 'Search isn’t available right now. Try again in a moment.';
    else if (query !== '' && !isSearchable(query)) text = 'Type at least 2 characters, or a reference such as PLG-7K2Q9D.';
    else if (state.status === 'done' && query !== '' && (state.data?.total ?? 0) === 0) text = `Nothing matches “${query}”.`;
    else if (state.status === 'done' && query === '' && !hasOptions) text = 'Type to search.';

    return text ? <p className="px-3 py-3 text-body text-ink-muted">{text}</p> : null;
}
