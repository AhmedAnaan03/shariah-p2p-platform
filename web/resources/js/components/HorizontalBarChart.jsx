import { motion } from 'motion/react';
import { formatMoney } from '../lib/format';
import { spring, useReducedMotion } from '../lib/motion';

/**
 * Categories as horizontal bars, each labelled directly with its name on the left and its value
 * after the bar (component-api.d.ts, HorizontalBarChart; README, "Data visualisation"), so colour
 * is never the only way to read it. Design system v2 (.amn-hbar): each bar is a pill on a
 * full-length chart-track, rounded at both ends; labels in small ink, values in small ink,
 * medium weight, tabular.
 *
 *   <HorizontalBarChart data={[{ label: 'Grade A', value: 4000, color: 'var(--color-risk-a)' }]} />
 *
 * ACCOUNTS-2: built as a three-column grid (label, bar, value) instead of a Recharts SVG, whose
 * value label wrapped ("MVR" over "8,000.00") when the space after the bar ran out. The value now
 * has its own column, as wide as the longest value, and never wraps; the bar takes what is left.
 *
 * Bars grow from the baseline once on first view (spring.fill); with reduced motion they appear
 * at full length. Put it in a ChartFrame, which gives the title, takeaway and table (the chart
 * itself is hidden from screen readers there).
 */
export default function HorizontalBarChart({ data, format = formatMoney }) {
    const reduced = useReducedMotion();
    const max = Math.max(...data.map((row) => row.value), 0) || 1;

    return (
        <div className="grid grid-cols-[max-content_minmax(0,1fr)_max-content] items-center gap-x-3 gap-y-5">
            {data.map((row) => (
                <div key={row.label} className="contents">
                    <span className="text-small whitespace-nowrap text-ink">{row.label}</span>
                    <span className="relative block h-4 overflow-hidden rounded-pill bg-chart-track">
                        <motion.span
                            className="absolute inset-y-0 left-0 block origin-left rounded-pill"
                            style={{ width: row.value > 0 ? `max(${(row.value / max) * 100}%, var(--spacing))` : 0, backgroundColor: row.color }}
                            initial={reduced ? false : { scaleX: 0 }}
                            whileInView={{ scaleX: 1 }}
                            viewport={{ once: true }}
                            transition={spring.fill}
                        />
                    </span>
                    <span className="text-right text-small font-medium tabular-nums whitespace-nowrap text-ink">{format(row.value)}</span>
                </div>
            ))}
        </div>
    );
}
