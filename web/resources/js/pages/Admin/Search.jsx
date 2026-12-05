import Card from '../../components/Card';
import DescriptionList from '../../components/DescriptionList';
import EmptyState from '../../components/EmptyState';
import Reference from '../../components/Reference';
import Table from '../../components/Table';
import TextLink from '../../components/TextLink';

/**
 * The administrator's search results (PB-68). A single match with a page of its own never gets
 * here (the server opens it); this page lists several people, shows a transfer or an audit entry
 * that has no page of its own yet, or says nothing matched.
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
        <Card title={`${results.length} matches for “${query}”`} description="Open a record from its reference, or click anywhere on its row.">
            <Table
                caption={`Search results for ${query}`}
                density="compact"
                rowKey={(row) => row.ref}
                rowHref={(row) => row.url}
                columns={[
                    { key: 'ref', label: 'Ref', nowrap: true, render: (row) => <Reference value={row.ref} href={row.url} size="sm" /> },
                    { key: 'type', label: 'Type' },
                    { key: 'title', label: 'Record', render: (row) => (row.url ? <TextLink href={row.url}>{row.title}</TextLink> : row.title) },
                    { key: 'detail', label: 'Details' },
                ]}
                rows={results}
            />
        </Card>
    );
}

AdminSearch.layout = { title: 'Search' };
