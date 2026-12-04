import { formatPercent } from '../lib/format';
import Money from './Money';
import TextLink from './TextLink';

/**
 * A chart's legend as links (PB-37): each series' dot, its name as a link, its share and its
 * amount, so every slice of a donut is labelled directly and colour is never the only way to
 * tell them apart. It sits under the ChartFrame, not inside it: the chart itself is an image to
 * screen readers, and links inside an image can't be reached.
 *
 *   <LegendLinks items={[{ key: 'murabahah', label: 'Murabahah', color: 'var(--color-chart-1)',
 *       percent: 60, value: '6000.00', href: '/investor/investments?contract=murabahah' }]} />
 */
export default function LegendLinks({ items, label = 'Legend' }) {
    return (
        <ul aria-label={label} className="space-y-3">
            {items.map((item) => (
                <li key={item.key} className="flex items-baseline justify-between gap-4">
                    <span className="flex min-w-0 flex-wrap items-center gap-x-2">
                        <span aria-hidden="true" className="size-2 shrink-0 rounded-full" style={{ backgroundColor: item.color }} />
                        <TextLink href={item.href}>{item.label}</TextLink>
                        <span className="tabular-nums text-small text-ink-muted">{formatPercent(item.percent)}</span>
                    </span>
                    <Money value={item.value} className="shrink-0" />
                </li>
            ))}
        </ul>
    );
}
