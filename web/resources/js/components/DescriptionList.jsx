import cx from '../lib/cx';
import { EMPTY } from '../lib/format';

const COLUMNS = {
    1: '',
    2: '@bp-sm:grid-cols-2',
    3: '@bp-sm:grid-cols-3',
    4: '@bp-sm:grid-cols-2 @bp-md:grid-cols-4',
};

/**
 * Read-only label / value pairs, e.g. a profile on the admin review page
 * (component-api.d.ts, DescriptionList). `items` is a list of [label, value, mono?]; set mono
 * for figures, IDs and dates so they line up in tabular figures. An empty value shows as a dash.
 *
 *   <DescriptionList items={[['Phone', '+960 774 2210', true], ['Sector', 'Fisheries']]} />
 *
 * Two pairs per row on phones, `columns` per row from 640 px. `stacked` is one pair per row at
 * every width, for a list whose values are large figures (the admin overview).
 */
export default function DescriptionList({ items, columns = 2, stacked = false }) {
    return (
        <div className="@container">
            <dl className={cx('grid gap-x-6 gap-y-4', stacked ? 'grid-cols-1' : cx('grid-cols-2', columns === 1 && 'grid-cols-1', COLUMNS[columns] ?? COLUMNS[2]))}>
                {items.map(([label, value, mono], index) => (
                    <div key={index} className="min-w-0">
                        <dt className="text-small text-ink-muted">{label}</dt>
                        <dd className={cx('mt-1 break-words whitespace-pre-line text-ink', mono ? 'tabular-nums text-money' : 'text-body-strong')}>
                            {value === null || value === undefined || value === '' ? EMPTY : value}
                        </dd>
                    </div>
                ))}
            </dl>
        </div>
    );
}
