<?php

namespace App\Http\Controllers\Investor;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Support\CampaignPresenter;
use App\Support\ListFilters;
use App\Support\PortfolioPositions;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The investor's own investments (PB-37): one row per campaign they pledged to, with what they
 * invested, what is still in escrow, the capital back, the returns received and any Mudarabah
 * losses, all from PortfolioPositions. The dashboard summarises it and links here. Always the
 * signed-in investor's own pledges; the route sits inside the investor group, so its role gate
 * applies.
 */
class InvestmentController extends Controller
{
    /**
     * The statuses an investment can be filtered by, in the words the status badges use (PB-54).
     */
    public const STATUS_FILTERS = [
        Campaign::STATUS_LIVE => 'Raising funds',
        Campaign::STATUS_FUNDED => 'Funded',
        Campaign::STATUS_FAILED => 'Not funded, refunded',
        Campaign::STATUS_SUSPENDED => 'Suspended',
        // PB-34: a paid-out Mudarabah shows "Returning capital", the others "Repaying".
        Campaign::STATUS_REPAYING => 'Repaying or returning capital',
        Campaign::STATUS_COMPLETED => 'Fully repaid or capital settled',
    ];

    public function index(Request $request): Response
    {
        $investor = $request->user();

        $filters = ListFilters::from($request, [
            'status' => array_keys(self::STATUS_FILTERS),
            'contract' => array_keys(CampaignPresenter::CONTRACT_LABELS),
        ]);
        $query = PortfolioPositions::campaigns($investor)
            ->when($filters->get('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($filters->get('contract'), fn ($q, $contract) => $q->where('contract_type', $contract));
        $filters->applySearch($query, ['title']);

        return Inertia::render('Investor/Investments/Index', [
            'investments' => array_map(PortfolioPositions::toRow(...), PortfolioPositions::for($investor, $query)),
            // Whether the investor has pledged at all, so "no results for these filters" and
            // "no investments yet" can be told apart.
            'hasAny' => PortfolioPositions::campaigns($investor)->exists(),
            'filters' => $filters->toArray(),
            'filterOptions' => [
                'status' => ListFilters::options(self::STATUS_FILTERS),
                'contract' => ListFilters::options(CampaignPresenter::CONTRACT_LABELS),
            ],
        ]);
    }
}
