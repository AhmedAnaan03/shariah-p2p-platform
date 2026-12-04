<?php

namespace App\Http\Controllers\Individual;

use App\Http\Controllers\Controller;
use App\Services\WalletLedger;
use App\Support\ActivityHistory;
use App\Support\ListFilters;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

/**
 * ACCOUNTS-2: an Individual's full activity history across both sides, newest first, with the
 * shared search-and-filter bar (PB-54): search the activity or campaign, filter by side. The rows
 * come from ActivityHistory (the ledger and the records' audit entries) for the signed-in user
 * only; the history is built in memory and paginated here, since one person's history is small.
 */
class HistoryController extends Controller
{
    public const PER_PAGE = 15;

    public function index(Request $request, WalletLedger $ledger): Response
    {
        $user = $request->user();
        $sides = [ActivityHistory::INVEST, ActivityHistory::BORROW];
        $filters = ListFilters::from($request, ['side' => $sides]);

        $all = ActivityHistory::for($user);
        $rows = ActivityHistory::search(ActivityHistory::onSide($all, $filters->get('side')), $filters->search());
        $page = new LengthAwarePaginator(
            $rows->forPage(LengthAwarePaginator::resolveCurrentPage(), self::PER_PAGE)->values(),
            $rows->count(),
            self::PER_PAGE,
            null,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return Inertia::render('Individual/History', [
            'history' => [
                'data' => $page->getCollection()->map(ActivityHistory::present(...))->values(),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
                'prev_url' => $page->previousPageUrl(),
                'next_url' => $page->nextPageUrl(),
                'pages' => collect($page->onEachSide(1)->linkCollection())->slice(1, -1)
                    ->map(fn (array $link) => ['label' => $link['label'], 'url' => $link['url'], 'active' => $link['active']])->values(),
            ],
            'hasAny' => $all->isNotEmpty(),
            'walletBalance' => Money::fromCents($ledger->balanceFor($user)),
            'filters' => $filters->toArray(),
            'filterOptions' => ['side' => ListFilters::options(array_intersect_key(ActivityHistory::FILTERS, array_flip($sides)))],
        ]);
    }
}
