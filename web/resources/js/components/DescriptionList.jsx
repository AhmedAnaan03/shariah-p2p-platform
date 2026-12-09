import cx from '../lib/cx';
import { EMPTY } from '../lib/format';

// Static class names, so Tailwind can find them. Each is the list's whole column rule: two
// grid-cols classes on one element don't win by their order in the class list but by their order
// in the stylesheet, where grid-cols-2 comes after grid-cols-1 (until 9 Dec 2026, columns={1}
// drew two columns that way).
const COLUMNS = {
    1: 'grid-cols-1',
    2: 'grid-cols-2',
    3: 'grid-cols-2 @bp-sm:grid-cols-3',
    4: 'grid-cols-2 @bp-md:grid-cols-4',
};

/**
 * Read-only label / value pairs, e.g. a profile on the admin review page
 * (component-api.d.ts, DescriptionList). `items` is a list of [label, value, mono?, wide?]; set mono
 * for figures, IDs and dates so they line up in tabular figures. An empty value shows as a dash.
 * `wide` gives a value that needs more than half a narrow list (a contract and Shariah badge pair,
 * 158 px) the whole row until the list is 28rem wide.
 *
 *   <DescriptionList items={[['Phone', '+960 774 2210', true], ['Sector', 'Fisheries']]} />
 *
 * `columns`: 1 is one pair per row at every width; 2 is two per row at every width; 3 and 4 are
 * two per row on phones and that many from 640 px (bp-sm) or 768 px (bp-md) of the list's width.
 */
export default function DescriptionList({ items, columns = 2 }) {
    return (
        <div className="@container">
            <dl className={cx('grid gap-x-6 gap-y-4', COLUMNS[columns] ?? COLUMNS[2])}>
                {items.map(([label, value, mono, wide], index) => (
                    <div key={index} className={cx('min-w-0', wide && 'col-span-full @md:col-span-1')}>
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
