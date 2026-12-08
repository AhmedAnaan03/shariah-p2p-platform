import Button from '../../components/Button';
import Card from '../../components/Card';
import DescriptionList from '../../components/DescriptionList';
import EmptyState from '../../components/EmptyState';
import ExpandableTable, { CellStack } from '../../components/ExpandableTable';
import Reference from '../../components/Reference';
import TruncatedLink from '../../components/TruncatedLink';

/**
 * The administrator's search results (PB-68). A single match with a page of its own never gets
 * here (the server opens it); this page lists several people, shows a transfer or an audit entry
 * that has no page of its own yet, or says nothing matched.
 *
 * Several matches are thin rows (ExpandableTable), like the admin lists: the reference, the record
 * (its link) and its type; a click on the row opens it, and the chevron opens its details.
 */
export default function AdminSearch({ query, results }) {
    if (results.length === 0) {
        return (
            <Card>
                <EmptyState kind="search" title={query ? `Nothing matches “${query}”` : 'Search for a record'}>
                    Search by a reference number of any kind (for example CMP-7K2Q9D), or by a person’s name, email or business name.
                </EmptyState>
            </Card>
        );
    }

    if (results.length === 1) {
        const [record] = results;

        return (
            <Card title={record.title} description={record.type} actions={<Reference value={record.ref} />}>
                <DescriptionList columns={1} items={[['Details', record.detail]]} />
            </Card>
        );
    }

    return (
        <Card title={`${results.length} matches for “${query}”`} description="Open a record from its name, or click anywhere on its row. The arrow shows its details.">
            <ExpandableTable
                caption={`Search results for ${query}`}
                rowKey={(row) => row.ref}
                rowHref={(row) => row.url}
                rowLabel={(row) => row.title}
                columns={[
                    {
                        key: 'record',
                        label: 'Record',
                        show: 'phone',
                        grow: true,
            // PB-69: the reference without its copy button (it is in the details), so the row fits a phone.
            growMin: 'narrow',
            fullText: (row) => row.title,
                        render: (row) => <CellStack secondary={<Reference value={row.ref} size="sm" copy={false} />}>{title(row)}</CellStack>,
                    },
                    { key: 'ref', label: 'Ref', show: 'wide', render: (row) => <Reference value={row.ref} size="sm" /> },
                    { key: 'title', label: 'Record', show: 'wide', grow: true,
            fullText: (row) => row.title, render: title },
                    { key: 'type', label: 'Type' },
                ]}
                details={(row) => ({
                    items: [{ label: 'Reference', value: <Reference value={row.ref} size="sm" />, hideFrom: 'wide' }, { label: 'Details', value: row.detail ?? '—' }],
                    action: row.url ? (
                        <Button href={row.url} size="sm" variant="secondary" iconRight="arrow-right">
                            Open
                        </Button>
                    ) : null,
                })}
                rows={results}
            />
        </Card>
    );
}

/** The record's name: its link when it has a page of its own. */
const title = (row) => (row.url ? <TruncatedLink href={row.url}>{row.title}</TruncatedLink> : row.title);

AdminSearch.layout = { title: 'Search' };
