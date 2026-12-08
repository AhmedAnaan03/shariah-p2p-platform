import Badge from './Badge';
import ExpandableTable, { CellStack } from './ExpandableTable';
import Money from './Money';
import Reference from './Reference';
import Table from './Table';
import TextLink from './TextLink';
import TruncatedLink from './TruncatedLink';

/**
 * An Individual's own activity history (ACCOUNTS-2), on the dashboard (the last 10) and the full
 * history page: the date, what happened in plain words ("Pledge", "Your financing request was
 * approved"), the request or campaign it's about (a link), its status as a pill, and the amount,
 * signed (into the wallet positive, out of it negative), right-aligned in tabular figures. A
 * status row (a request approved) has no amount. Every row comes from the server
 * (App\Support\ActivityHistory), from the ledger and the records.
 *
 * The full history page passes `dense` (PB-68): thin rows (ExpandableTable) with a sticky header
 * and each row's own reference (the transfer, or the user's own request); a click on a row with a
 * request or campaign opens it, like its link. Below full width the
 * date and status open underneath; on a phone a row shows what happened over its date and the
 * amount over its status, and the reference and the request or campaign open underneath.
 *
 *   <ActivityTable rows={dashboard.activity.all} caption="Activity history" />
 *   <ActivityTable rows={history.data} caption="Your activity history" dense />
 */
const EMPTY_CELL = <span className="text-ink-muted">—</span>;

const status = (row) => (
    <Badge tone={row.tone} size="sm">
        {row.status}
    </Badge>
);

const amount = (row) => (row.amount === null ? EMPTY_CELL : <Money value={row.amount} sign className={Number(row.amount) > 0 ? 'text-accent-ink' : ''} />);

const campaign = (row, Link) => {
    if (!row.campaign) return EMPTY_CELL;
    return row.url ? <Link href={row.url}>{row.campaign}</Link> : row.campaign;
};

export default function ActivityTable({ rows, caption, dense = false }) {
    if (!dense) {
        const columns = [
            { key: 'date', label: 'Date', nowrap: true, render: (row) => <span className="tabular-nums">{row.dateLabel}</span> },
            { key: 'activity', label: 'Activity' },
            { key: 'campaign', label: 'Request or campaign', render: (row) => campaign(row, TextLink) },
            { key: 'status', label: 'Status', nowrap: true, render: status },
            { key: 'amount', label: 'Amount', align: 'right', nowrap: true, mono: true, render: amount },
        ];

        return <Table columns={columns} rows={rows} caption={caption} />;
    }

    return (
        <ExpandableTable
            caption={caption}
            rows={rows}
            stickyHeader
            expandOn="narrow"
            rowHref={(row) => row.url ?? null}
            rowLabel={(row) => `${row.activity}, ${row.dateLabel}`}
            columns={[
                {
                    key: 'what',
                    label: 'Activity',
                    show: 'phone',
                    grow: true,
                    growMin: 'narrow', // PB-70: a long status pill still fits a phone
                    render: (row) => <CellStack secondary={row.dateLabel}>{row.activity}</CellStack>,
                },
                { key: 'ref', label: 'Ref', show: 'wide', render: (row) => (row.ref ? <Reference value={row.ref} size="sm" /> : EMPTY_CELL) },
                { key: 'date', label: 'Date', show: 'wider', mono: true, render: (row) => row.dateLabel },
                { key: 'activity', label: 'Activity', show: 'wide', nowrap: true },
                { key: 'campaign', label: 'Request or campaign', show: 'wide', grow: true, render: (row) => campaign(row, TruncatedLink) },
                { key: 'status', label: 'Status', show: 'wider', nowrap: true, render: status },
                { key: 'amount', label: 'Amount', show: 'wide', align: 'right', render: amount },
                {
                    key: 'figure',
                    label: 'Amount',
                    show: 'phone',
                    align: 'right',
                    render: (row) => (
                        <CellStack align="right" secondary={status(row)}>
                            {amount(row)}
                        </CellStack>
                    ),
                },
            ]}
            details={(row) => ({
                items: [
                    { label: 'Activity', value: row.activity, hideFrom: 'wide' },
                    { label: 'Reference', value: row.ref ? <Reference value={row.ref} size="sm" /> : '—', hideFrom: 'wide' },
                    { label: 'Request or campaign', value: campaign(row, TextLink), hideFrom: 'wide' },
                    { label: 'Date', value: row.dateLabel, mono: true, hideFrom: 'wider' },
                    { label: 'Status', value: status(row), hideFrom: 'wider' },
                ],
            })}
        />
    );
}
