import { useEffect, useState } from 'react';
import cx from '../lib/cx';

const RADII = { xs: 'rounded-xs', sm: 'rounded-sm', md: 'rounded-md', lg: 'rounded-lg', xl: 'rounded-xl', pill: 'rounded-pill' };

/** v2: a skeleton shows only after 150 ms, so a fast load never flashes it. */
export const SKELETON_DELAY = 150;

/**
 * A placeholder block while content loads (2-Motion.md, pattern 10). It appears only after `delay`
 * (150 ms), so a fast load never flashes it, then a lighter band sweeps across it every
 * duration-shimmer (1.4 s). Reduced motion: a still skeleton block. Hidden from screen readers:
 * announce loading on the region instead (aria-busy).
 */
export default function Skeleton({ width = '100%', height = 16, radius = 'xs', circle = false, delay = SKELETON_DELAY }) {
    const [visible, setVisible] = useState(delay === 0);

    useEffect(() => {
        if (delay === 0) return undefined;
        const timer = setTimeout(() => setVisible(true), delay);
        return () => clearTimeout(timer);
    }, [delay]);

    return (
        <span
            aria-hidden="true"
            className={cx('block bg-skeleton', circle ? 'rounded-full' : RADII[radius], visible ? 'animate-shimmer' : 'invisible')}
            style={{ width: circle ? height : width, height }}
        />
    );
}
