import ActivityTable from '../../components/ActivityTable';
import Card from '../../components/Card';
import EmptyState from '../../components/EmptyState';
import ListFilters from '../../components/ListFilters';
import Pagination from '../../components/Pagination';
import { TEXT } from '../../lib/dashboard';
import { formatMoney } from '../../lib/format';

/**
 * ACCOUNTS-2: an Individual's full activity history across both sides, newest first, with the
 * shared search-and-filter bar (PB-54): search the activity or campaign, filter Investing or
 * Borrowing; the values are in the URL and the list reloads in part. Every row comes from the
 * server (App\Support\ActivityHistory): money from the ledger, so the amounts add up to the
 * wallet balance, and status rows from the records.
 */
export default function History({ history, hasAny, walletBalance, filters, filterOptions }) {
    const only = ['history', 'walletBalance'];

    return (
        <Card
            title={TEXT.individual.historyTitle}
            description={`${TEXT.individual.historyDescription} Taken together, the amounts in your whole history add up to your wallet balance, ${formatMoney(walletBalance)}.`}
        >
            {hasAny && (
                <div className="mb-5">
                    <ListFilters
                        filters={filters}
                        only={only}
                        searchLabel="Search your history"
                        searchPlaceholder="Reference, activity or campaign"
                        fields={[{ name: 'side', label: 'Side', allLabel: 'Both sides', options: filterOptions.side }]}
                        resultCount={history.total}
                        resultNoun={['entry', 'entries']}
                    />
                </div>
            )}
            {!hasAny ? (
                <EmptyState kind="documents" title={TEXT.individual.noHistory}>
                    Your top-ups, pledges, financing requests and payments will appear here.
                </EmptyState>
            ) : history.data.length === 0 ? (
                <EmptyState kind="search" title="Nothing matches these filters">
                    Try other words, or clear the filters to see your whole history.
                </EmptyState>
            ) : (
                <div className="space-y-5">
                    <ActivityTable rows={history.data} caption="Your activity history" dense />
                    <Pagination page={history} only={only} noun={['entry', 'entries']} />
                </div>
            )}
        </Card>
    );
}

History.layout = { title: 'Activity history', description: 'Everything you have done on both sides of your account.' };
