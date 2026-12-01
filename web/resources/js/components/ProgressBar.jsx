import { motion } from 'motion/react';
import cx from '../lib/cx';
import { useFill } from '../lib/motion';

const HEIGHTS = { sm: 'h-1.5', md: 'h-2', lg: 'h-3' };

const FILLS = {
    primary: 'bg-accent-strong',
    success: 'bg-success',
    warning: 'bg-warning',
    danger: 'bg-danger',
    info: 'bg-info',
    neutral: 'bg-neutral-ink',
};

/**
 * How far something has got, such as a campaign's funding (component-api.d.ts, ProgressBar).
 * It fills from 0 on spring.fill the first time it scrolls into view and moves on spring.smooth
 * to a later value (2-Motion.md, pattern 6); with reduced motion it shows the final value straight
 * away. (Width is animated: fine on a track this thin.)
 *
 *   <ProgressBar value={12500} max={50000} label="Funded" showValue />
 *
 * `label` names it for screen readers (and is shown with `showValue`). Uses the mode's primary
 * unless a status `tone` is given.
 */
export default function ProgressBar({ value, max = 100, label, size = 'md', showValue = false, tone }) {
    const safeMax = max > 0 ? max : 100;
    const percent = Math.max(0, Math.min(100, Math.floor(((Number(value) || 0) / safeMax) * 100)));
    const fill = useFill(percent);

    return (
        <div className="w-full">
            {showValue && (
                <div className="mb-2 flex items-baseline justify-between gap-2 text-small">
                    <span className="text-ink-muted">{label}</span>
                    <span className="tabular-nums font-medium text-ink">{percent}%</span>
                </div>
            )}
            <div
                role="progressbar"
                aria-label={label}
                aria-valuemin={0}
                aria-valuemax={100}
                aria-valuenow={percent}
                aria-valuetext={`${percent}%`}
                className={cx('w-full overflow-hidden rounded-pill bg-chart-track', HEIGHTS[size] ?? HEIGHTS.md)}
            >
                <motion.div
                    className={cx('h-full rounded-pill', FILLS[tone] ?? FILLS.primary)}
                    ref={fill.ref}
                    initial={fill.initial({ width: '0%' })}
                    animate={{ width: fill.shown ? `${percent}%` : '0%' }}
                    transition={fill.transition}
                />
            </div>
        </div>
    );
}
