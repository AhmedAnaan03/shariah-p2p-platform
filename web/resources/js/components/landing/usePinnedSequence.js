import { useMotionValue } from 'motion/react';
import { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react';
import { pinnedProgress, stickyTop } from '../../landing/scroll';

/** Space under the floating header (the nav pill is sticky at the top). */
const HEADER_GAP = 8;

/**
 * A section that pins while scrolling advances it through `steps` (PB-64): "How it works" and
 * the contract deck.
 *
 *   const pin = usePinnedSequence({ enabled, steps: 3, stepVh: 45 });
 *   <div ref={pin.trackRef} style={pin.trackStyle}>
 *       <div ref={pin.blockRef} style={pin.blockStyle}>…</div>
 *   </div>
 *
 * The block is `position: sticky`, just under the floating header (or higher if it is taller
 * than the room left, so its bottom stays visible). The track around it is the block's height
 * plus `stepVh` of the viewport for each step after the first, and that is the scroll the
 * sequence takes. `progress` is a Motion value from 0 to 1 across it (pinnedProgress), updated on
 * scroll and resize without re-rendering React.
 *
 * Disabled (reduced motion, phones for the deck, or after the visitor takes over), nothing is
 * pinned and the track is the block's own height. `hold()` called just before disabling it keeps
 * the block where it is on screen: once the extra scroll room is gone, the page is scrolled by
 * the difference, so nothing jumps.
 */
export default function usePinnedSequence({ enabled, steps, stepVh }) {
    const trackRef = useRef(null);
    const blockRef = useRef(null);
    const held = useRef(null);
    const progress = useMotionValue(0);
    const [size, setSize] = useState({ block: 0, viewport: 0, header: 0 });

    const measure = useCallback(() => {
        const block = blockRef.current;
        if (!block) return;
        const header = document.querySelector('.lp header')?.getBoundingClientRect().bottom ?? 0;
        const next = { block: block.offsetHeight, viewport: window.innerHeight, header: Math.max(0, header) + HEADER_GAP };
        setSize((current) =>
            Math.abs(current.block - next.block) < 1 && current.viewport === next.viewport && Math.abs(current.header - next.header) < 1 ? current : next,
        );
    }, []);

    const top = stickyTop(size.viewport, size.header, size.block);

    const update = useCallback(() => {
        const track = trackRef.current;
        if (!track || !enabled) {
            progress.set(0);
            return;
        }
        const rect = track.getBoundingClientRect();
        progress.set(pinnedProgress(rect.top, rect.height, size.block, top));
    }, [enabled, progress, size.block, top]);

    useEffect(() => {
        measure();
        const observer = new ResizeObserver(measure);
        if (blockRef.current) observer.observe(blockRef.current);
        window.addEventListener('resize', measure);
        return () => {
            observer.disconnect();
            window.removeEventListener('resize', measure);
        };
    }, [measure]);

    useEffect(() => {
        update();
        window.addEventListener('scroll', update, { passive: true });
        return () => window.removeEventListener('scroll', update);
    }, [update]);

    const hold = useCallback(() => {
        held.current = blockRef.current?.getBoundingClientRect().top ?? null;
    }, []);

    useLayoutEffect(() => {
        if (held.current === null || enabled) return;
        const now = blockRef.current?.getBoundingClientRect().top;
        if (now !== undefined) window.scrollBy({ top: now - held.current, behavior: 'instant' });
        held.current = null;
    }, [enabled]);

    const extra = enabled && size.viewport ? ((steps - 1) * stepVh * size.viewport) / 100 : 0;

    return {
        trackRef,
        blockRef,
        progress,
        hold,
        pinned: enabled,
        top,
        headerTop: size.header,
        trackStyle: enabled && size.block ? { height: size.block + extra } : undefined,
        blockStyle: enabled ? { position: 'sticky', top } : undefined,
        viewportHeight: size.viewport,
    };
}
