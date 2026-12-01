import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { formatCompactMoney } from '../lib/format';
import { duration, fillEasing, settle, useReducedMotion } from '../lib/motion';
import { SERIES_COLORS } from '../lib/schedule';
import Money from './Money';

// 2-Motion.md, "Charts": bars grow from the baseline on spring.fill, the series 30 ms apart.
const STAGGER_MS = duration.stagger * 1000;

// Axis ticks in small ink-muted (v2 .amn-sched__x).
const TICK = { fill: 'var(--color-ink-muted)', fontSize: 'var(--text-small)' };

/**
 * A schedule's months as stacked bars, capital below and return above (component-api.d.ts,
 * RepaymentScheduleChart; PB-34). Built with Recharts: `<BarChart>` with two `<Bar stackId>`,
 * horizontal gridlines only, no axis lines. Design system v2: each month has a full-height
 * chart-track behind it, and the top of each stack is rounded.
 *
 *   <RepaymentScheduleChart data={chartData(schedule.rows)} capitalLabel="Capital" returnLabel="Markup" />
 *
 * A Mudarabah has no return series (`returnLabel` null): its bars are planned capital returns.
 * With reduced motion the bars appear at full height with no animation. Put it in a ChartFrame,
 * which gives the title, takeaway, legend and table.
 */
export default function RepaymentScheduleChart({ data, height = 240, capitalLabel = 'Capital', returnLabel = 'Return' }) {
    const reduced = useReducedMotion();
    const animation = (series) => ({
        isAnimationActive: !reduced,
        animationBegin: series * STAGGER_MS,
        animationDuration: settle.fill,
        animationEasing: fillEasing,
    });
    const top = [999, 999, 0, 0];

    return (
        <ResponsiveContainer width="100%" height={height}>
            <BarChart data={data} margin={{ top: 8, right: 0, bottom: 0, left: 0 }}>
                <CartesianGrid vertical={false} stroke="var(--color-line)" />
                <XAxis dataKey="label" axisLine={false} tickLine={false} tick={TICK} interval="preserveStartEnd" minTickGap={16} />
                <YAxis axisLine={false} tickLine={false} tick={TICK} tickFormatter={(value) => formatCompactMoney(value)} width="auto" />
                <Tooltip cursor={false} content={<ScheduleTooltip capitalLabel={capitalLabel} returnLabel={returnLabel} />} />
                <Bar
                    dataKey="capital"
                    name={capitalLabel}
                    stackId="row"
                    fill={SERIES_COLORS.capital}
                    radius={returnLabel ? 0 : top}
                    background={{ fill: 'var(--color-chart-track)', radius: 999 }}
                    {...animation(0)}
                />
                {returnLabel && <Bar dataKey="ret" name={returnLabel} stackId="row" fill={SERIES_COLORS.ret} radius={top} {...animation(1)} />}
            </BarChart>
        </ResponsiveContainer>
    );
}

/** v2 chart tooltip card: surface-raised, radius-md, shadow-float, no border; the month, then a key dot, name and tabular amount per series. */
function ScheduleTooltip({ active, payload, label, capitalLabel, returnLabel }) {
    if (!active || !payload?.length) {
        return null;
    }
    const row = payload[0].payload;
    const series = [
        { name: capitalLabel, value: row.capital, color: SERIES_COLORS.capital },
        ...(returnLabel ? [{ name: returnLabel, value: row.ret, color: SERIES_COLORS.ret }] : []),
    ];

    return (
        <div className="min-w-44 rounded-md bg-surface-raised px-3 py-2.5 shadow-float">
            <p className="text-small text-ink-muted">{label}</p>
            <ul className="mt-1 space-y-0.5">
                {series.map((item) => (
                    <li key={item.name} className="flex items-center justify-between gap-4 text-small text-ink-muted">
                        <span className="flex items-center gap-2">
                            <span aria-hidden="true" className="size-2 rounded-full" style={{ backgroundColor: item.color }} />
                            {item.name}
                        </span>
                        <Money value={item.value} className="font-medium text-ink" />
                    </li>
                ))}
            </ul>
        </div>
    );
}
