import cx from '../lib/cx';
import Icon from './Icon';

const KINDS = {
    campaigns: 'storefront',
    documents: 'file-text',
    queue: 'user-list',
    search: 'magnifying-glass',
    notifications: 'bell',
    calendar: 'calendar-blank',
};

/**
 * What a list shows when it has nothing in it: a simple line illustration, a title, a sentence
 * on what to do, and an optional action (README, "Iconography and imagery").
 *
 *   <EmptyState kind="queue" title="No accounts are waiting">New accounts appear here once ...</EmptyState>
 *
 * `compact` is the small version for popovers. (v1's `banded` went with the patterned bands in
 * REDESIGN-1.)
 */
export default function EmptyState({ kind = 'documents', title, children, action, compact = false }) {
    return (
        <div
            className={cx(
                'relative flex flex-col items-center overflow-hidden text-center',
                compact ? 'gap-2 px-4 py-8' : 'gap-2 px-6 py-12',
            )}
        >
            <Illustration icon={KINDS[kind] ?? KINDS.documents} compact={compact} />
            <div className="relative max-w-prose">
                <p className={cx('font-semibold text-ink', compact ? 'text-body' : 'text-heading')}>{title}</p>
                {children && <div className="mx-auto mt-1 max-w-90 text-body text-ink-muted">{children}</div>}
            </div>
            {action && <div className="relative mt-3">{action}</div>}
        </div>
    );
}

/** v2 EmptyState: the line icon in a 52 px sunken circle (40 px in the compact version). */
function Illustration({ icon, compact }) {
    return (
        <span aria-hidden="true" className={cx('mb-2 grid place-items-center rounded-full bg-surface-sunken text-ink-muted', compact ? 'size-10' : 'size-13')}>
            <Icon name={icon} size={compact ? 20 : 24} />
        </span>
    );
}
