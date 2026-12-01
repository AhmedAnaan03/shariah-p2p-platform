import { Bar, BarChart, LabelList, Rectangle, ResponsiveContainer, XAxis, YAxis } from 'recharts';
import { formatMoney } from '../lib/format';
import { fillEasing, settle, useReducedMotion } from '../lib/motion';

// Category labels in small ink; values in small ink, medium weight, tabular (v2 .amn-hbar).
const TICK = { fill: 'var(--color-ink)', fontSize: 'var(--text-small)' };
const VALUE = { fill: 'var(--color-ink)', fontSize: 'var(--text-small)', fontWeight: 500, fontVariantNumeric: 'tabular-nums' };

/** Height of one bar and the space around it, from the 4 px spacing scale. */
const ROW = 36;
const BAR = 16;

/**
 * Categories as horizontal bars, each labelled directly with its name on the left and its value
 * at the end of the bar (component-api.d.ts, HorizontalBarChart; README, "Data visualisation"),
 * so colour is never the only way to read it. Built with Recharts: `<BarChart layout="vertical">`
 * with a `<LabelList>`, no gridlines or axis lines. Design system v2: each bar is a pill on a
 * full-length chart-track, rounded at both ends.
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
                    radius={999}
                    background={{ fill: 'var(--color-chart-track)', radius: 999 }}
                    isAnimationActive={!reduced}
                    animationDuration={settle.fill}
                    animationEasing={fillEasing}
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
