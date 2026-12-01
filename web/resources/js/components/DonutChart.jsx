import { Pie, PieChart, Tooltip } from 'recharts';
import { duration, useReducedMotion } from '../lib/motion';
import Money from './Money';

/**
 * A donut of parts of a whole (component-api.d.ts, DonutChart; README, "Data visualisation"):
 * 14 px thick with 2 px gaps between slices and the total in the centre. Built with Recharts:
 * `<PieChart>` with one `<Pie innerRadius outerRadius paddingAngle>`.
 *
 *   <DonutChart data={[{ label: 'Murabahah', value: 6000, color: 'var(--color-chart-1)' }]}
 *       centerLabel="MVR 10,000.00" centerCaption="at work" />
 *
 * Slices sweep in once on first view; with reduced motion they appear straight away. Put it in a
 * ChartFrame, which gives the title, takeaway, legend and table, and label each slice beside it
 * (its name and share), so colour is never the only way to tell them apart.
 */
export default function DonutChart({ data, size = 176, thickness = 14, centerLabel, centerCaption }) {
    const reduced = useReducedMotion();
    const outer = size / 2;
    // A 2 px gap at the outer edge, as an angle in degrees.
    const gap = (2 / outer) * (180 / Math.PI);

    return (
        <div className="relative shrink-0" style={{ width: size, height: size }}>
            <PieChart width={size} height={size} margin={{ top: 0, right: 0, bottom: 0, left: 0 }}>
                <Pie
                    // Each slice's colour as its `fill` (Recharts 3 reads it from the entry).
                    data={data.map((slice) => ({ ...slice, fill: slice.color }))}
                    dataKey="value"
                    nameKey="label"
                    innerRadius={outer - thickness}
                    outerRadius={outer}
                    paddingAngle={data.length > 1 ? gap : 0}
                    startAngle={90}
                    endAngle={-270}
                    stroke="none"
                    isAnimationActive={!reduced}
                    animationDuration={duration.slow * 1000}
                    animationEasing="ease-out"
                />
                <Tooltip content={<DonutTooltip />} />
            </PieChart>
            {centerLabel && (
                <div aria-hidden="true" className="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-center">
                    <span className="tabular-nums text-body-sm font-semibold text-text">{centerLabel}</span>
                    {centerCaption && <span className="text-body-sm text-text-muted">{centerCaption}</span>}
                </div>
            )}
        </div>
    );
}

/** README, "Data visualisation": surface-raised, radius-md, shadow-md, figures in tabular digits. */
function DonutTooltip({ active, payload }) {
    if (!active || !payload?.length) {
        return null;
    }
    const slice = payload[0].payload;

    return (
        <div className="rounded-md border border-border bg-surface-raised p-3 shadow-md">
            <p className="flex items-center gap-2 text-overline text-text-muted">
                <span aria-hidden="true" className="size-2 rounded-full" style={{ backgroundColor: slice.color }} />
                {slice.label}
            </p>
            <Money value={slice.value} className="mt-1 block" />
        </div>
    );
}
