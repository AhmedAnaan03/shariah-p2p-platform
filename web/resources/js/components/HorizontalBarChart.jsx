import { Bar, BarChart, LabelList, Rectangle, ResponsiveContainer, XAxis, YAxis } from 'recharts';
import { formatMoney } from '../lib/format';
import { duration, useReducedMotion } from '../lib/motion';

// Axis ticks in body-sm, chart-axis colour (README, "Data visualisation").
const TICK = { fill: 'var(--color-chart-axis)', fontSize: 'var(--text-body-sm)' };
const VALUE = { fill: 'var(--color-text-secondary)', fontSize: 'var(--text-body-sm)', fontFamily: 'var(--tabular-nums)' };

/** Height of one bar and the space around it, from the 4 px spacing scale. */
const ROW = 36;
const BAR = 16;

/**
 * Categories as horizontal bars, each labelled directly with its name on the left and its value
 * at the end of the bar (component-api.d.ts, HorizontalBarChart; README, "Data visualisation"),
 * so colour is never the only way to read it. Built with Recharts: `<BarChart layout="vertical">`
 * with a `<LabelList>`, no gridlines or axis lines, 4 px corners at the bar's end.
 *
 *   <HorizontalBarChart data={[{ label: 'Grade A', value: 4000, color: 'var(--color-risk-a)' }]} />
 *
 * Bars grow from the baseline once on first view; with reduced motion they appear at full
 * length. Put it in a ChartFrame, which gives the title, takeaway and table.
 */
export default function HorizontalBarChart({ data, format = formatMoney }) {
    const reduced = useReducedMotion();

    return (
        <ResponsiveContainer width="100%" height={data.length * ROW}>
            <BarChart data={data} layout="vertical" margin={{ top: 0, right: 0, bottom: 0, left: 0 }} barSize={BAR}>
                <XAxis type="number" hide domain={[0, (max) => max * 1.4 || 1]} />
                <YAxis type="category" dataKey="label" axisLine={false} tickLine={false} tick={TICK} width="auto" />
                <Bar
                    dataKey="value"
                    radius={[0, 4, 4, 0]}
                    isAnimationActive={!reduced}
                    animationDuration={duration.slow * 1000}
                    animationEasing="ease-out"
                    minPointSize={2}
                    // Each bar in its own colour, from its row.
                    shape={(props) => <Rectangle {...props} fill={props.payload.color} />}
                >
                    <LabelList dataKey="value" position="right" formatter={(value) => format(value)} style={VALUE} />
                </Bar>
            </BarChart>
        </ResponsiveContainer>
    );
}
