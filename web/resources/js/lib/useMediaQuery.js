import { useEffect, useState } from 'react';

/** The query's current answer, kept in step as it changes. `fallback` is used where there is no matchMedia (tests, server). */
export function matches(query, fallback = false, win = globalThis.window) {
    return win?.matchMedia ? win.matchMedia(query).matches : fallback;
}

export default function useMediaQuery(query, fallback = false) {
    const [value, setValue] = useState(() => matches(query, fallback));

    useEffect(() => {
        if (!window.matchMedia) return undefined;
        const list = window.matchMedia(query);
        const update = () => setValue(list.matches);
        update();
        list.addEventListener('change', update);
        return () => list.removeEventListener('change', update);
    }, [query]);

    return value;
}

/** Below 768 px: the phone layout (bottom bar, bottom sheets). */
export const PHONE = '(max-width: 767.98px)';
