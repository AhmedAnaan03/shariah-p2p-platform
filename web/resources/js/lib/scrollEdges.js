import { useCallback, useEffect, useRef, useState } from 'react';

/**
 * PB-40: which edges of a scrolling region have more content past them, for the `scroll-fade`
 * utility (app.css): spread the returned props on the region and it fades at an edge only while
 * there is something to scroll to that way. Re-checked on scroll and whenever the region or its
 * content changes size (a shorter window, the rail expanding, a section heading appearing).
 *
 *   const edges = useScrollEdges();
 *   <div className="scroll-fade min-h-0 flex-1" {...edges}>…</div>
 */
export function useScrollEdges() {
    const ref = useRef(null);
    const [edges, setEdges] = useState({ start: false, end: false });

    const measure = useCallback(() => {
        const el = ref.current;
        if (!el) {
            return;
        }
        const next = scrollEdges(el);
        setEdges((now) => (now.start === next.start && now.end === next.end ? now : next));
    }, []);

    useEffect(() => {
        const el = ref.current;
        if (!el || typeof ResizeObserver === 'undefined') {
            return undefined;
        }
        measure();
        const observer = new ResizeObserver(measure);
        observer.observe(el);
        for (const child of el.children) {
            observer.observe(child);
        }
        return () => observer.disconnect();
    }, [measure]);

    // data-scroll-fade marks the mask as the approved edge fade for the v1-styling check (screenshots.mjs).
    return { ref, onScroll: measure, 'data-scroll-fade': '', 'data-fade-start': edges.start || undefined, 'data-fade-end': edges.end || undefined };
}

/** Whether a region can scroll further up (start) or down (end); a pixel of rounding doesn't count. */
export function scrollEdges({ scrollTop, scrollHeight, clientHeight }) {
    return { start: scrollTop > 1, end: scrollTop + clientHeight < scrollHeight - 1 };
}
