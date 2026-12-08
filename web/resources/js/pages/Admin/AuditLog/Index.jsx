import { usePage } from '@inertiajs/react';
import Button from '../../../components/Button';
import Card from '../../../components/Card';
import EmptyState from '../../../components/EmptyState';
import ExpandableTable, { CellStack } from '../../../components/ExpandableTable';
import ListFilters from '../../../components/ListFilters';
import Pagination from '../../../components/Pagination';
import Reference from '../../../components/Reference';
import TruncatedLink from '../../../components/TruncatedLink';
import { formatDate, formatTime } from '../../../lib/format';
import { withReturn } from '../../../lib/returnUrl';
import { tableControls } from '../../../lib/tableQuery';

const ONLY = ['entries', 'hasAny'];
const dateTime = (value) => `${formatDate(value)} ${formatTime(value)}`;
// The panel's own labels; a recorded detail with the same name is shown on the entry's page only.
const FIXED = ['Reference', 'When', 'Area', 'By', 'About', 'Action'];

/**
 * PB-41: the audit log, newest first, in thin rows (PB-68): what happened, when, who did it and
 * what it was about, each with its reference. Filters by area, by who acted and by period, and
 * search by any reference (the entry's, the actor's or the record's), action or person. Read-only:
 * nothing here changes an entry, and the server has no route that could.
 */
export default function AuditLogIndex({ entries, hasAny, filters, filterOptions, table }) {
    const { url } = usePage();
    const controls = tableControls(table, ONLY);
    const open = (row) => withReturn(row.url, url);
    const subject = (row) => (row.subject?.ref ? <Reference value={row.subject.ref} size="sm" /> : (row.subject?.kind ?? '—'));

    const columns = [
        {
            key: 'entry',
            label: 'Entry',
            show: 'phone',
            grow: true,
            fullText: (row) => row.label,
            sortable: true,
            sortKey: 'when',
            render: (row) => (
                <CellStack secondary={dateTime(row.at)}>
                    <TruncatedLink href={open(row)}>{row.label}</TruncatedLink>
                </CellStack>
            ),
        },
        { key: 'ref', label: 'Ref', show: 'wide', sortable: true, render: (row) => <Reference value={row.ref} size="sm" /> },
        { key: 'when', label: 'When', show: 'wide', sortable: true, mono: true, render: (row) => dateTime(row.at) },
        { key: 'action', label: 'What happened', show: 'wide', grow: true,
            fullText: (row) => row.label, sortable: true, render: (row) => <TruncatedLink href={open(row)}>{row.label}</TruncatedLink> },
        { key: 'actor', label: 'By', show: 'wider', truncate: true, fullText: (row) => row.actor.name, sortable: true, render: (row) => row.actor.name },
        { key: 'subject', label: 'About', show: 'wider', sortable: true, render: subject },
    ];

    const details = (row) => ({
        items: [
            { label: 'Reference', value: <Reference value={row.ref} size="sm" />, hideFrom: 'wide' },
            { label: 'When', value: dateTime(row.at), mono: true, hideFrom: 'wide' },
            { label: 'Area', value: row.area ?? '—' },
            { label: 'By', value: row.actor.ref ? <PersonRef actor={row.actor} /> : row.actor.name, hideFrom: 'wider' },
            { label: 'About', value: row.subject ? `${row.subject.kind}${row.subject.ref ? ` ${row.subject.ref}` : ''}` : '—', mono: Boolean(row.subject?.ref), hideFrom: 'wider' },
            { label: 'Action', value: row.action, mono: true },
            ...row.details.filter((item) => !FIXED.includes(item.label)).map((item) => ({ label: item.label, value: item.value })),
        ],
        action: (
            <Button href={open(row)} size="sm" variant="secondary" iconRight="arrow-right">
                Open entry<span className="sr-only">: {row.ref}</span>
            </Button>
        ),
    });

    return (
        <Card title="Audit log">
            {hasAny && (
                <div className="mb-5">
                    <ListFilters
                        filters={filters}
                        only={ONLY}
                        searchLabel="Search by reference, action or person"
                        searchPlaceholder="AUD-…, USR-…, CMP-…, suspended or Aishath"
                        fields={[
                            { name: 'area', label: 'Area', allLabel: 'All areas', options: filterOptions.area },
                            { name: 'actor', label: 'By', allLabel: 'Anyone', options: filterOptions.actor },
                            { name: 'period', label: 'When', allLabel: 'Any time', options: filterOptions.period },
                        ]}
                        resultCount={entries.total}
                        resultNoun={['entry', 'entries']}
                    />
                </div>
            )}
            {!hasAny ? (
                <EmptyState kind="queue" title="Nothing has been recorded yet">
                    Verifications, campaign decisions, Shariah rule changes, account suspensions and money moving are recorded here.
                </EmptyState>
            ) : entries.data.length === 0 ? (
                <EmptyState kind="search" title="No entries match these filters">
                    Try other words, or clear the filters to see the whole log.
                </EmptyState>
            ) : (
                <div className="space-y-4">
                    <ExpandableTable
                        columns={columns}
                        rows={entries.data}
                        details={details}
                        rowHref={open}
                        rowLabel={(row) => `${row.label}, ${dateTime(row.at)}`}
                        caption="Audit log entries"
                        stickyHeader
                        sort={controls.sort}
                        onSort={controls.onSort}
                    />
                    <Pagination page={entries} only={ONLY} noun={['entry', 'entries']} onPerPage={controls.onPerPage} />
                </div>
            )}
        </Card>
    );
}

/** A person's name and account reference. */
function PersonRef({ actor }) {
    return (
        <span className="inline-flex flex-wrap items-center gap-2">
            {actor.name}
            <Reference value={actor.ref} size="sm" />
        </span>
    );
}

AuditLogIndex.layout = {
    title: 'Audit log',
    description: 'Every critical action, who took it and when. Entries are read-only: they can’t be changed or deleted.',
};
