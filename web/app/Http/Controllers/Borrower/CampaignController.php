<?php

namespace App\Http\Controllers\Borrower;

use App\Http\Controllers\Controller;
use App\Http\Requests\Campaign\StoreCampaignRequest;
use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\ShariahRuleVersion;
use App\Policies\CampaignPolicy;
use App\Services\CampaignSubmissionService;
use App\Services\PledgeService;
use App\Support\BusinessHealthInput;
use App\Support\CampaignPresenter;
use App\Support\CreditReports;
use App\Support\InvestorDisclosure;
use App\Support\KycFields;
use App\Support\ListFilters;
use App\Support\Money;
use App\Support\MudarabahPresenter;
use App\Support\RepaymentPresenter;
use App\Support\ReturnUrl;
use App\Support\RiskPresenter;
use App\Support\SchedulePresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A borrower's financing requests (PB-13, PB-14). Every route is inside the borrower portal
 * group; CampaignPolicy adds "verified to submit" and "only your own".
 */
class CampaignController extends Controller
{
    /**
     * The statuses a borrower can filter their requests by (PB-54), in the words the status
     * badges use.
     */
    private const STATUS_FILTERS = [
        Campaign::STATUS_SUBMITTED => 'Awaiting review',
        Campaign::STATUS_LIVE => 'Live',
        Campaign::STATUS_REJECTED => 'Rejected',
        Campaign::STATUS_SUSPENDED => 'Suspended',
        Campaign::STATUS_FUNDED => 'Funded',
        Campaign::STATUS_FAILED => 'Not funded',
        // PB-34: a paid-out Mudarabah shows "Returning capital", the others "Repaying".
        Campaign::STATUS_REPAYING => 'Repaying or returning capital',
        // PB-36, PB-29: paid in full, or a Mudarabah's capital settled.
        Campaign::STATUS_COMPLETED => 'Paid in full or capital settled',
    ];

    public function index(Request $request): Response
    {
        $user = $request->user();

        $filters = ListFilters::from($request, [
            'status' => array_keys(self::STATUS_FILTERS),
            'contract' => array_keys(CampaignPresenter::CONTRACT_LABELS),
        ]);
        $query = $user->campaigns()
            ->when($filters->get('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($filters->get('contract'), fn ($q, $contract) => $q->where('contract_type', $contract));
        $filters->applySearch($query, ['ref', 'title']);

        return Inertia::render('Borrower/Campaigns/Index', [
            'campaigns' => $query->latest('id')->get()
                ->map(fn (Campaign $campaign) => [
                    ...CampaignPresenter::summary($campaign),
                    'url' => route('borrower.campaigns.show', $campaign),
                ]),
            // Whether the borrower has any request at all, so "no results for these filters"
            // and "no requests yet" can be told apart.
            'hasAny' => $user->campaigns()->exists(),
            'canCreate' => Gate::forUser($user)->allows('create', Campaign::class),
            // PB-54: the shared search-and-filter bar.
            'filters' => $filters->toArray(),
            'filterOptions' => [
                'status' => ListFilters::options(self::STATUS_FILTERS),
                'contract' => ListFilters::options(CampaignPresenter::CONTRACT_LABELS),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $request->user();
        $permission = Gate::forUser($user)->inspect('create', Campaign::class);
        $profile = $user->borrowerProfile;

        $returnHere = [ReturnUrl::PARAM => route('borrower.campaigns.create', [], false)];

        return Inertia::render('Borrower/Campaigns/Create', [
            // An unverified borrower sees the page with the reason instead of the form.
            'canSubmit' => $permission->allowed(),
            'blockedReason' => $permission->message(),
            // PB-62: a refusal Update KYC can fix (overdue review, missing figures) links there.
            // PB-69: a missing date of birth links to its form; a missing or old credit report to
            // the documents in Update KYC.
            'blockedAction' => match ($permission->code()) {
                CampaignPolicy::NEEDS_KYC => ['label' => 'Go to Update KYC', 'href' => route($user->portalPrefix().'.kyc.show')],
                CampaignPolicy::NEEDS_DATE_OF_BIRTH => ['label' => 'Add your date of birth', 'href' => route('account.date-of-birth')],
                CampaignPolicy::NEEDS_CREDIT_REPORT => ['label' => 'Upload your credit report', 'href' => route($user->portalPrefix().'.kyc.edit', 'documents')],
                default => ['label' => 'See your verification steps', 'href' => route($user->portalRoute())],
            },
            // PB-69: the credit report on the profile this request will use, read-only.
            'creditReport' => ($report = CreditReports::forRequest($user))['document'] ? [
                'document' => $report['document']->toListItem(),
                'generatedOn' => $report['generated_on']->toDateString(),
                'replaceUrl' => route($user->portalPrefix().'.kyc.edit', 'documents'),
            ] : null,
            'isSme' => $profile?->isSme() ?? false,
            // PB-61 / PB-62: an SME's verified business figures, read-only; the health check runs
            // on them at submission. Changing them is a reviewed KYC update.
            'businessProfile' => $profile?->isSme() ? [
                'rows' => [
                    ...array_map(fn (array $row) => [$row['label'], $row['value'], $row['mono']], KycFields::rows($user, KycFields::BUSINESS)),
                    ['Years trading', KycFields::display('years_operating', $profile->years_operating), false],
                    ['Sector', BorrowerProfile::SECTORS[$profile->sector] ?? $profile->sector, false],
                ],
                'editUrl' => route($user->portalPrefix().'.kyc.edit', KycFields::BUSINESS).'?'.http_build_query($returnHere),
            ] : null,
            // PB-58: the verified financial profile, shown read-only; it is copied into the
            // request when it is submitted. Changing it is done in the profile.
            'finances' => $profile?->hasFinancialProfile() ? CampaignPresenter::finances($profile) : null,
            'creditHistory' => $profile?->hasFinancialProfile() ? CampaignPresenter::creditHistory($profile) : null,
            // PB-17: what investors will see on the campaign page, and what they never see.
            'investorDisclosure' => InvestorDisclosure::forBorrower($profile?->isSme() ?? false),
            'financesUrl' => route($user->portalPrefix().'.kyc.edit', KycFields::FINANCES).'?'.http_build_query($returnHere),
            // PB-32: Shariah contracts the rules in force refuse for this borrower, with the
            // reason, so the picker disables them. StoreCampaignRequest checks again on submit.
            'unavailableContracts' => (object) ShariahRuleVersion::current()->unavailableContractsFor($profile),
            // PB-65: Shariah mode offers only Murabahah and Mudarabah, with a note on how to get
            // conventional financing. The page itself never switches the mode.
            'conventionalNote' => $user->shariahMode() ? StoreCampaignRequest::CONVENTIONAL_NEEDS_TOGGLE : null,
            'purposes' => self::options(Campaign::PURPOSES),
            'tenures' => array_map(fn (int $months) => ['value' => (string) $months, 'label' => "{$months} months"], Campaign::TENURES),
            'limits' => [
                'minAmount' => Campaign::MIN_AMOUNT,
                'maxAmount' => Campaign::MAX_AMOUNT,
                'maxInterestRate' => Campaign::MAX_INTEREST_RATE,
                'minProfitShare' => Campaign::MIN_PROFIT_SHARE,
                'maxProfitShare' => Campaign::MAX_PROFIT_SHARE,
            ],
        ]);
    }

    public function store(StoreCampaignRequest $request, CampaignSubmissionService $submissions): RedirectResponse
    {
        $campaign = $submissions->submit($request->user(), $request->validated());

        return to_route('borrower.campaigns.show', $campaign)
            ->with('status', 'Your request has been submitted. An administrator will review it before it is shown to investors.');
    }

    public function show(Request $request, Campaign $campaign): Response
    {
        // Someone else's request answers 404 (CampaignPolicy::view).
        Gate::authorize('view', $campaign);

        $campaign = Campaign::whereKey($campaign->id)->withFunding()
            ->with(['financials', 'creditReport', 'usedCreditReport', 'latestRiskScore', 'businessDetails.bankStatement', 'bankStatement', 'borrower.borrowerProfile'])
            ->firstOrFail();

        return Inertia::render('Borrower/Campaigns/Show', [
            'campaign' => CampaignPresenter::details($campaign),
            // PB-20: how much investors have pledged so far, once the campaign is open.
            'funding' => in_array($campaign->status, [Campaign::STATUS_LIVE, Campaign::STATUS_FUNDED, Campaign::STATUS_FAILED, Campaign::STATUS_REPAYING, Campaign::STATUS_COMPLETED], true) ? [
                'raised' => (float) ($campaign->raised_amount ?? 0),
                'investors' => (int) ($campaign->investors_count ?? 0),
                'remaining' => Money::fromCents(PledgeService::remainingCents($campaign)),
            ] : null,
            // PB-34, PB-28: the schedule once the money has been paid out (null before).
            'schedule' => SchedulePresenter::forBorrower($campaign),
            // PB-35: paying instalments (conventional, Murabahah); null otherwise.
            'repayment' => RepaymentPresenter::forBorrower($campaign, $request->user()),
            // PB-29: a Mudarabah's capital account and business reports; null otherwise.
            'mudarabah' => MudarabahPresenter::forBorrower($campaign, $request->user()),
            'finances' => CampaignPresenter::finances($campaign->financials),
            'creditHistory' => CampaignPresenter::creditHistory($campaign->financials),
            'creditReport' => $campaign->creditReportDocument()?->toListItem(),
            // PB-26, PB-61: their own grade and its reasons, and their business health check.
            ...RiskPresenter::forBorrower($campaign),
            'business' => CampaignPresenter::businessDetails($campaign),
            // The statements the health check counted (PB-62: the profile's, last 3 months), so this
            // card and the documents check always agree.
            'bankStatement' => BusinessHealthInput::bankStatementFor($campaign)?->toListItem(),
            // PB-54: back to the (filtered) list the borrower came from.
            'back' => ReturnUrl::back($request, 'borrower.campaigns.index'),
        ]);
    }

    /**
     * @param  array<string, string>  $labels
     * @return list<array{value: string, label: string}>
     */
    private static function options(array $labels): array
    {
        return array_map(fn ($value, $label) => ['value' => $value, 'label' => $label], array_keys($labels), $labels);
    }
}
