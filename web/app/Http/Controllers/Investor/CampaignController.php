<?php

namespace App\Http\Controllers\Investor;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Policies\CampaignPolicy;
use App\Services\PledgeService;
use App\Services\ShariahCompliance;
use App\Services\WalletLedger;
use App\Support\CampaignPresenter;
use App\Support\ListFilters;
use App\Support\MarketplaceFilters;
use App\Support\Money;
use App\Support\MudarabahPresenter;
use App\Support\RepaymentHistory;
use App\Support\ReturnUrl;
use App\Support\RiskPresenter;
use App\Support\SchedulePresenter;
use Illuminate\Auth\Access\Response as AccessResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The marketplace (PB-15, extended in PB-16) and a campaign's page (PB-17).
 *
 * The marketplace starts from Campaign::visibleTo(), which lists only open campaigns and, while
 * the investor has Shariah mode on, only Murabahah and Mudarabah (PB-31). The campaign page
 * checks the 'browse' policy, so a hidden campaign can't be opened by typing its address, but an
 * investor can always open a campaign they pledged to, whatever has happened to it since.
 */
class CampaignController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        $shariahOnly = $user->shariahMode();

        $filters = MarketplaceFilters::normalise(
            ListFilters::from($request, MarketplaceFilters::allowed($shariahOnly), MarketplaceFilters::numbers()),
        );
        $query = Campaign::visibleTo($user)->withFunding()->with(['borrower.borrowerProfile', 'currentRiskScore']);
        MarketplaceFilters::apply($query, $filters);
        // An individual borrower's name is never shown to investors, so it isn't searched either.
        $filters->applySearch($query, ['title', 'borrower.borrowerProfile.business_name']);

        // Closest deadline first, so campaigns about to close are seen; id keeps pages stable
        // when two deadlines are the same.
        $page = $query->orderBy('funding_deadline')->orderBy('id')
            ->paginate(MarketplaceFilters::PER_PAGE)->withQueryString();

        // A page past the end (an old link, or fewer results since): go to the last page.
        if ($page->isEmpty() && $page->currentPage() > 1 && $page->lastPage() >= 1) {
            return redirect()->to($page->url($page->lastPage()));
        }

        // inspect() runs the 'pledge' gate and returns its answer with the reason, without
        // throwing, so the marketplace can say why pledging is still locked (PB-57).
        $pledge = Gate::forUser($user)->inspect('pledge');

        return Inertia::render('Investor/Campaigns/Index', [
            'pledge' => self::pledgeProps($pledge),
            'campaigns' => self::paginated($page),
            'hasAny' => Campaign::visibleTo($user)->exists(),
            'shariahOnly' => $shariahOnly,
            'filters' => $filters->toArray(),
            'filterOptions' => MarketplaceFilters::options($shariahOnly),
            'amountSlider' => MarketplaceFilters::amountSlider(),
        ]);
    }

    public function show(Request $request, Campaign $campaign, WalletLedger $ledger): Response|RedirectResponse
    {
        // ACCOUNTS-1: an Individual opening their own request here sees it where they manage it,
        // never through the investor view (which has no pledge form for it anyway).
        if ($campaign->borrower_id === $request->user()->id) {
            return to_route('borrower.campaigns.show', $campaign);
        }

        $access = Gate::inspect('browse', $campaign);
        // PB-31: a conventional campaign while Shariah mode is on. Back to the marketplace with
        // the reason, rather than an error page (also where the mode switch lands, if it is
        // turned on while this page is open).
        if ($access->code() === CampaignPolicy::HIDDEN_BY_SHARIAH_ONLY) {
            // Keep a message from the request before (the switch's "Shariah mode is on.").
            $request->session()->reflash();

            return to_route('investor.campaigns.index')->with('notice', $access->message());
        }
        $access->authorize(); // 404 for a campaign that isn't open

        $campaign = Campaign::whereKey($campaign->id)->withFunding()
            ->with(['borrower.borrowerProfile', 'currentRiskScore', 'businessDetails', 'bankStatement'])
            ->firstOrFail();
        $user = $request->user();
        $pledge = Gate::inspect('pledge', $campaign);
        // PB-30: a campaign in a sector prohibited since it went live takes no new pledges. Said
        // in place of the form; PledgeService refuses (and logs) a pledge sent anyway.
        if ($pledge->allowed() && ($refusal = ShariahCompliance::pledgeRefusal($campaign)) !== null) {
            $pledge = AccessResponse::deny($refusal);
        }
        $myPledges = $campaign->pledges()->where('investor_id', $user->id)->orderBy('id')->get();

        return Inertia::render('Investor/Campaigns/Show', [
            'campaign' => CampaignPresenter::forInvestor($campaign),
            // How the borrower has repaid earlier campaigns here (PB-17). Their own credit history
            // answers are no longer shown: investors see the grade instead (data minimisation,
            // docs/decisions.md 29 Nov 2026).
            'repaymentHistory' => RepaymentHistory::for($campaign->borrower, $campaign),
            // PB-26, PB-61: the grade with general factor groups, and the business health check.
            ...RiskPresenter::forInvestor($campaign),
            'pledge' => self::pledgeProps($pledge),
            // PB-19: what the pledge form needs. Money as "12500.00" strings, exact.
            'pledging' => [
                'url' => route('investor.campaigns.pledges.store', $campaign),
                'walletUrl' => route('individual.wallet.show'),
                'balance' => Money::fromCents($ledger->balanceFor($user)),
                'remaining' => Money::fromCents($remaining = PledgeService::remainingCents($campaign)),
                'minimum' => Money::fromCents(min(PledgeService::MIN_CENTS, $remaining)),
                'mine' => Money::fromCents($myPledges->where('status', 'held')->sum(fn ($pledge) => Money::fromDatabase($pledge->amount))),
            ],
            // Where a campaign that is no longer open stands, in place of the pledge form.
            'standing' => CampaignPresenter::standing($campaign),
            // PB-34: once paid out, the schedule and this investor's share of every row.
            'schedule' => SchedulePresenter::forInvestor($campaign, $user),
            // PB-29: for a Mudarabah, this investor's capital account and their part of each report.
            'mudarabah' => MudarabahPresenter::forInvestor($campaign, $user),
            // The investor's own pledges here and what happened to each (held, refunded, settled).
            'myPledges' => $myPledges->map(fn ($pledge) => [
                'id' => $pledge->id,
                'amount' => $pledge->amount,
                'status' => $pledge->status,
                'created_at' => $pledge->created_at?->toIso8601String(),
            ])->values(),
            // A conventional campaign they pledged to before turning Shariah mode on: shown, with
            // a note, rather than sending them away from their own investment (the policy lets
            // only pledgers through in this case).
            'shariahOnlyNote' => $user->shariahMode() && ! $campaign->isShariah()
                ? CampaignPolicy::SHARIAH_ONLY_PLEDGED
                : null,
            // PB-54: back to the marketplace with its filters and page.
            'back' => ReturnUrl::back($request, 'investor.campaigns.index'),
        ]);
    }

    /**
     * The page of cards and what the Pagination component needs, without the paginator's
     * HTML labels.
     *
     * @return array<string, mixed>
     */
    private static function paginated(LengthAwarePaginator $page): array
    {
        return [
            'data' => $page->getCollection()->map(fn (Campaign $campaign) => CampaignPresenter::card($campaign))->values(),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total' => $page->total(),
            'from' => $page->firstItem(),
            'to' => $page->lastItem(),
            'prev_url' => $page->previousPageUrl(),
            'next_url' => $page->nextPageUrl(),
            // Page numbers with gaps ("1 2 3 … 9"): one on each side of the current page.
            'pages' => collect($page->onEachSide(1)->linkCollection())
                ->slice(1, -1) // drop the paginator's own Previous and Next
                ->map(fn (array $link) => [
                    'label' => $link['label'],
                    'url' => $link['url'],
                    'active' => $link['active'],
                ])->values(),
        ];
    }

    /**
     * Whether the investor may pledge, why not, and (PB-62) where to fix it when the reason is
     * an overdue KYC review.
     *
     * @return array{allowed: bool, reason: ?string, actionUrl: ?string, actionLabel: string}
     */
    private static function pledgeProps(AccessResponse $pledge): array
    {
        return [
            'allowed' => $pledge->allowed(),
            'reason' => $pledge->message(),
            'actionUrl' => match ($pledge->code()) {
                CampaignPolicy::NEEDS_KYC => route('individual.kyc.show'),
                CampaignPolicy::NEEDS_DATE_OF_BIRTH => route('account.date-of-birth'),
                default => null,
            },
            'actionLabel' => $pledge->code() === CampaignPolicy::NEEDS_DATE_OF_BIRTH ? 'Add your date of birth' : 'Go to Update KYC',
        ];
    }
}
