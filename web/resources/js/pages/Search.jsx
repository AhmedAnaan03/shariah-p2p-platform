import Alert from '../components/Alert';
import Button from '../components/Button';
import Card from '../components/Card';
import DescriptionList from '../components/DescriptionList';
import EmptyState from '../components/EmptyState';
import ExpandableTable, { CellStack } from '../components/ExpandableTable';
import Money from '../components/Money';
import Reference from '../components/Reference';
import StatusBadge from '../components/StatusBadge';
import TruncatedLink from '../components/TruncatedLink';

/**
 * The search page (PB-68; PB-71 for every portal): "See all results" from the command palette, for
 * lists longer than the palette's few per group. Each user sees only their own scope (the server
 * decides; GlobalSearch.php): the administrator every record, an Individual or SME their own
 * records, the marketplace and their pages.
 *
 * A single match with a page of its own never gets here (the server opens it). An exact reference
 * is shown first, on its own card; then each group as thin rows (ExpandableTable): the record and
 * its reference, its status and amount, with its type and details in the row's panel.
 *
 * Past the rate limit the page says "Slow down" quietly, instead of an error page. An empty search
 * lists the portal's main pages; past searches are never kept or shown.
 */
export default function Search({ query, exact, groups, total, throttled }) {
    if (throttled) {
        return (
            <Alert tone="info" title="Slow down">
                You’ve searched a lot in the last minute. Wait a moment, then search again.
            </Alert>
        );
    }

    if (total === 0) {
        return (
            <Card>
                <EmptyState kind="search" title={query ? `Nothing matches “${query}”` : 'Search for a record'}>
                    Search by a reference number (for example PLG-7K2Q9D), a name or the name of a page. Press ⌘K or Ctrl K on any page to search
                    without leaving it.
                </EmptyState>
            </Card>
        );
    }

    const rest = groups.map((group) => ({ ...group, results: group.results.filter((row) => !(exact && row.ref === exact.ref)) })).filter((group) => group.results.length > 0);

    return (
        <div className="space-y-6">
            {exact && <ExactMatch record={exact} />}
            {rest.map((group) => (
                <Card
                    key={group.key}
                    title={group.label}
                    description={query ? `${group.results.length} ${group.results.length === 1 ? 'match' : 'matches'} for “${query}”` : 'Your main pages'}
                >
                    <ExpandableTable
                        caption={`${group.label}${query ? `, search results for ${query}` : ''}`}
                        rowKey={(row) => `${row.type}-${row.ref ?? row.url ?? row.title}`}
                        rowHref={(row) => row.url}
                        rowLabel={(row) => row.title}
                        columns={[
                            {
                                key: 'record',
                                label: 'Record',
                                grow: true,
                                fullText: (row) => row.title,
                                render: (row) => (
                                    <CellStack secondary={row.ref ? <Reference value={row.ref} size="sm" copy={false} /> : <span className="min-w-0 truncate">{row.detail ?? row.type}</span>}>{title(row)}</CellStack>
                                ),
                            },
                            { key: 'type', label: 'Type', show: 'wider' },
                            { key: 'status', label: 'Status', show: 'wide', render: (row) => (row.status ? <StatusBadge status={row.status} size="sm">{row.status_label ?? undefined}</StatusBadge> : '—') },
                            { key: 'amount', label: 'Amount', align: 'right', render: (row) => (row.amount != null ? <Money value={Number(row.amount)} /> : '—') },
                        ]}
                        details={(row) => ({
                            items: [
                                { label: 'Type', value: row.type, hideFrom: 'wider' },
                                ...(row.ref ? [{ label: 'Reference', value: <Reference value={row.ref} size="sm" /> }] : []),
                                { label: 'Details', value: row.detail ?? '—' },
                                ...(row.status ? [{ label: 'Status', value: <StatusBadge status={row.status} size="sm">{row.status_label ?? undefined}</StatusBadge>, hideFrom: 'wide' }] : []),
                            ],
                            action: row.url ? (
                                <Button href={row.url} size="sm" variant="secondary" iconRight="arrow-right">
                                    Open
                                </Button>
                            ) : null,
                        })}
                        rows={group.results}
                    />
                </Card>
            ))}
        </div>
    );
}

/** The record an exact reference found, on its own card at the top. */
function ExactMatch({ record }) {
    return (
        <Card
            title={record.title}
            description={record.type}
            actions={<Reference value={record.ref} />}
            footer={
                record.url ? (
                    <Button href={record.url} size="sm" iconRight="arrow-right">
                        Open
                    </Button>
                ) : null
            }
        >
            <DescriptionList
                columns={2}
                items={[
                    ['Details', record.detail ?? '—'],
                    ...(record.status ? [['Status', <StatusBadge key="status" status={record.status} size="sm">{record.status_label ?? undefined}</StatusBadge>]] : []),
                    ...(record.amount != null ? [['Amount', <Money key="amount" value={Number(record.amount)} />]] : []),
                ]}
            />
        </Card>
    );
}

/** The record's name: its link when it has a page of its own. */
const title = (row) => (row.url ? <TruncatedLink href={row.url}>{row.title}</TruncatedLink> : row.title);

Search.layout = { title: 'Search' };
