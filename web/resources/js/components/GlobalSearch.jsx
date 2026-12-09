import { useEffect, useRef, useState } from 'react';
import { opensPalette } from '../lib/commandPalette';
import CommandPalette from './CommandPalette';
import SearchPill from './SearchPill';

/**
 * The global search in every portal's top bar (PB-71): the search pill, and the command palette
 * it opens. ⌘K or Ctrl K opens it from anywhere on the page, except while typing in another text
 * field; Esc closes it, and focus goes back to the pill.
 *
 *   <GlobalSearch />      in PageHeader, for administrators, Individuals and SMEs alike
 *
 * What it can find is decided by the server from the signed-in user (GlobalSearch.php).
 */
export default function GlobalSearch() {
    const [open, setOpen] = useState(false);
    const pill = useRef(null);

    useEffect(() => {
        const onKeyDown = (event) => {
            if (!opensPalette(event)) return;
            event.preventDefault(); // Ctrl K is also the browser's "search the web"
            setOpen(true);
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, []);

    return (
        <>
            <SearchPill ref={pill} onClick={() => setOpen(true)} expanded={open} />
            <CommandPalette open={open} onClose={() => setOpen(false)} pill={pill} />
        </>
    );
}
