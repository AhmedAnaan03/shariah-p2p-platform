import Badge from './Badge';
import Money from './Money';
import Reference from './Reference';
import Table from './Table';
import TextLink from './TextLink';

/**
 * An Individual's own activity history (ACCOUNTS-2), on the dashboard (the last 10) and the full
 * history page: the date, what happened in plain words ("Pledge", "Your financing request was
 * approved"), the request or campaign it's about (a link), its status as a pill, and the amount,
 * signed (into the wallet positive, out of it negative), right-aligned in tabular figures. A
 * status row (a request approved) has no amount. Every row comes from the server
 * (App\Support\ActivityHistory), from the ledger and the records.
 *
 * The full history page passes `dense`: compact rows, a sticky header and each row's own
 * reference (the transfer, or the user's own request; PB-68).
 *
 *   <ActivityTable rows={dashboard.activity.all} caption="Activity history" />
 *   <ActivityTable rows={history.data} caption="Your activity history" dense />
 */
export default function ActivityTable({ rows, caption, dense = false }) {
    const columns = [
        ...(dense
            ? [{ key: 'ref', label: 'Ref', nowrap: true, render: (row) => (row.ref ? <Reference value={row.ref} size="sm" /> : <span className="text-ink-muted">—</span>) }]
            : []),
        { key: 'date', label: 'Date', nowrap: true, render: (row) => <span className="tabular-nums">{row.dateLabel}</span> },
        { key: 'activity', label: 'Activity' },
        {
            key: 'campaign',
            label: 'Request or campaign',
            render: (row) => (row.campaign ? row.url ? <TextLink href={row.url}>{row.campaign}</TextLink> : row.campaign : <span className="text-ink-muted">—</span>),
        },
        {
            key: 'status',
            label: 'Status',
            nowrap: true,
            render: (row) => (
                <Badge tone={row.tone} size="sm">
                    {row.status}
                </Badge>
            ),
        },
        {
            key: 'amount',
            label: 'Amount',
            align: 'right',
            nowrap: true,
            mono: true,
            render: (row) =>
                row.amount === null ? <span className="text-ink-muted">—</span> : <Money value={row.amount} sign className={Number(row.amount) > 0 ? 'text-accent-ink' : ''} />,
        },
    ];

    return dense ? (
        <Table columns={columns} rows={rows} caption={caption} stack="wide" density="compact" stickyHeader />
    ) : (
        <Table columns={columns} rows={rows} caption={caption} />
    );
}
