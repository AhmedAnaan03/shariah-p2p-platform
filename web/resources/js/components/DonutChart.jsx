import { Pie, PieChart, Tooltip } from 'recharts';
import { fillEasing, settle, useReducedMotion } from '../lib/motion';
import Money from './Money';

/**
 * A donut of parts of a whole (component-api.d.ts, DonutChart; README, "Data visualisation"):
 * 14 px thick with 2 px gaps between slices and the total in the centre. Built with Recharts:
 * `<PieChart>` with one `<Pie innerRadius outerRadius paddingAngle>`.
 *
 *   <DonutChart data={[{ label: 'Murabahah', value: 6000, color: 'var(--color-chart-1)' }]}
 *       centerLabel="MVR 10,000.00" centerCaption="at work" />
 *
 * `format` writes a slice's value in its tooltip; without it the value is money. A ring of counts
 * passes its own (the admin overview's instalments: "135 instalments", never "MVR 135.00").
 *
 * Slices sweep in once on first view; with reduced motion they appear straight away. Put it in a
 * ChartFrame, which gives the title, takeaway, legend and table, and label each slice beside it
 * (its name and share), so colour is never the only way to tell them apart.
 */
export default function DonutChart({ data, size = 176, thickness = 14, centerLabel, centerCaption, format }) {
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
                    animationDuration={settle.fill}
                    animationEasing={fillEasing}
                />
                <Tooltip content={<DonutTooltip format={format} />} />
            </PieChart>
            {centerLabel && (
                <div aria-hidden="true" data-donut-hole={size - 2 * thickness} className="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-center">
                    {/* Never wraps (ACCOUNTS-2); a long amount steps down a size to fit inside the ring. */}
                    <span className={`tabular-nums whitespace-nowrap text-ink ${String(centerLabel).length > 12 ? 'text-body-strong' : 'text-heading'}`}>{centerLabel}</span>
                    {centerCaption && <span className="text-small text-ink-muted">{centerCaption}</span>}
                </div>
            )}
        </div>
    );
}

/** v2 chart tooltip card: surface-raised, radius-md, shadow-float, no border; figures in tabular digits. */
export function DonutTooltip({ active, payload, format }) {
    if (!active || !payload?.length) {
        return null;
    }
    const slice = payload[0].payload;

    return (
        <div className="min-w-44 rounded-md bg-surface-raised px-3 py-2.5 shadow-float">
            <p className="flex items-center gap-2 text-small text-ink-muted">
                <span aria-hidden="true" className="size-2 rounded-full" style={{ backgroundColor: slice.color }} />
                {slice.label}
            </p>
            {format ? (
                <p className="mt-0.5 font-semibold tabular-nums text-ink">{format(slice.value)}</p>
            ) : (
                <Money value={slice.value} className="mt-0.5 block font-semibold text-ink" />
            )}
        </div>
    );
}
