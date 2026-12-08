<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CampaignDecisionRequest;
use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\Pledge;
use App\Models\RiskNote;
use App\Models\RiskScore;
use App\Models\ShariahRuleVersion;
use App\Models\User;
use App\Services\CampaignReviewService;
use App\Services\RiskScorer;
use App\Services\ShariahCompliance;
use App\Support\AccountType;
use App\Support\BusinessHealthInput;
use App\Support\CampaignPresenter;
use App\Support\CreditReportPresenter;
use App\Support\CreditReports;
use App\Support\KycFields;
use App\Support\ListFilters;
use App\Support\Money;
use App\Support\ReturnUrl;
use App\Support\RiskFeatures;
use App\Support\RiskPresenter;
use App\Support\TableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The administrator's campaign review (PB-15): requests waiting for a decision, live
 * campaigns, the review page and the decision. Every route is inside the admin portal group.
 */
class CampaignController extends Controller
{
    /**
     * PB-68: one tab per status, each a dense, sortable, paginated table. Requests waiting for a
     * decision are oldest first, live campaigns soonest deadline first, the rest newest first.
     * The search and filters apply to every tab, and each tab's count follows them.
     */
    public const TABS = [
        'review' => ['status' => Campaign::STATUS_SUBMITTED, 'label' => 'To review', 'sort' => 'submitted', 'dir' => 'asc'],
        'live' => ['status' => Campaign::STATUS_LIVE, 'label' => 'Live', 'sort' => 'deadline', 'dir' => 'asc'],
        'funded' => ['status' => Campaign::STATUS_FUNDED, 'label' => 'Funded', 'sort' => 'submitted', 'dir' => 'desc'],
        'repaying' => ['status' => Campaign::STATUS_REPAYING, 'label' => 'Repaying', 'sort' => 'submitted', 'dir' => 'desc'],
        'completed' => ['status' => Campaign::STATUS_COMPLETED, 'label' => 'Completed', 'sort' => 'submitted', 'dir' => 'desc'],
        'rejected' => ['status' => Campaign::STATUS_REJECTED, 'label' => 'Rejected', 'sort' => 'submitted', 'dir' => 'desc'],
        'failed' => ['status' => Campaign::STATUS_FAILED, 'label' => 'Not funded', 'sort' => 'submitted', 'dir' => 'desc'],
        'suspended' => ['status' => Campaign::STATUS_SUSPENDED, 'label' => 'Suspended', 'sort' => 'submitted', 'dir' => 'desc'],
    ];

    public function index(Request $request): Response
    {
        $filters = ListFilters::from($request, [
            'tab' => array_keys(self::TABS),
            'contract' => array_keys(CampaignPresenter::CONTRACT_LABELS),
            'purpose' => array_keys(Campaign::PURPOSES),
            // PB-69: the check status of the credit report the request was submitted with.
            'credit_report' => array_keys(CreditReportPresenter::QUEUE_FILTERS),
        ]);
        $tab = self::TABS[$filters->get('tab') ?? 'review'];

        // Every tab uses the same filters, so switching tabs keeps them.
        $filtered = function () use ($filters) {
            $query = Campaign::query()
                ->when($filters->get('contract'), fn ($q, $contract) => $q->where('contract_type', $contract))
                ->when($filters->get('purpose'), fn ($q, $purpose) => $q->where('purpose', $purpose));
            CreditReportPresenter::filter($query, 'usedCreditReport', $filters->get('credit_report'));

            return $filters->applySearch($query, ['ref', 'title', 'borrower.name', 'borrower.ref']);
        };
        $counts = $filtered()->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        $table = TableQuery::from($request, [
            'ref' => 'ref',
            'title' => 'title',
            'borrower' => fn ($q, $dir) => $q->orderBy(User::select('name')->whereColumn('users.id', 'campaigns.borrower_id'), $dir),
            'amount' => 'amount_requested',
            'raised' => fn ($q, $dir) => $q->orderByRaw('(select coalesce(sum(p.amount), 0) from pledges p where p.campaign_id = campaigns.id and p.status in (\'held\', \'settled\')) / campaigns.amount_requested '.$dir),
            'grade' => fn ($q, $dir) => $q->orderBy(RiskScore::select('grade')->whereColumn('risk_scores.campaign_id', 'campaigns.id')
                ->where('status', RiskScore::STATUS_SCORED)->orderByDesc('id')->limit(1), $dir),
            'tenure' => 'tenure_months',
            'deadline' => 'funding_deadline',
            'submitted' => 'submitted_at',
            'credit_report' => fn ($q, $dir) => CreditReportPresenter::orderBy($q, fn ($checks) => $checks
                ->whereColumn('credit_report_checks.kyc_document_id', 'campaigns.credit_report_document_id'), $dir),
        ], $tab['sort'], $tab['dir']);

        // PB-68: the expanded row shows the rules version and, for a live Shariah campaign whose
        // sector the rules in force now prohibit, the PB-30 warning the review page shows.
        $rules = ShariahRuleVersion::current();
        $campaigns = $table->paginate(
            $filtered()->where('status', $tab['status'])->with(['borrower:id,ref,name,account_type', 'currentRiskScore', 'shariahRuleVersion:id,version', 'usedCreditReport.creditReportCheck', 'creditReport'])->withFunding(),
            fn (Campaign $campaign) => [
                ...CampaignPresenter::summary($campaign),
                'borrower_name' => $campaign->borrower->name,
                'borrower_account' => AccountType::label($campaign->borrower->account_type),
                'raised_percent' => (float) $campaign->amount_requested > 0
                    ? round((float) ($campaign->raised_amount ?? 0) / (float) $campaign->amount_requested * 100, 1) : 0.0,
                'grade' => $campaign->currentRiskScore?->grade,
                'rules_version' => $campaign->shariahRuleVersion?->version,
                'credit_report' => CreditReportPresenter::forQueue($campaign->creditReportDocument()),
                'compliance_warning' => $campaign->status === Campaign::STATUS_LIVE ? ShariahCompliance::pledgeRefusal($campaign, $rules) : null,
                'url' => route('admin.campaigns.show', $campaign),
            ],
        );

        return Inertia::render('Admin/Campaigns/Index', [
            'campaigns' => $campaigns,
            'tabs' => collect(self::TABS)->map(fn (array $t, string $key) => ['value' => $key, 'label' => $t['label'], 'count' => (int) ($counts[$t['status']] ?? 0)])->values(),
            // PB-54: the shared search-and-filter bar, and which tab is open (kept in the URL).
            'filters' => $filters->toArray(),
            'table' => $table->toArray(),
            'filterOptions' => [
                'contract' => ListFilters::options(CampaignPresenter::CONTRACT_LABELS),
                'purpose' => ListFilters::options(Campaign::PURPOSES),
                'credit_report' => ListFilters::options(CreditReportPresenter::QUEUE_FILTERS),
            ],
        ]);
    }

    public function show(Request $request, Campaign $campaign): Response
    {
        $campaign->load(['borrower.borrowerProfile', 'financials', 'creditReport', 'usedCreditReport', 'latestRiskScore', 'businessDetails.bankStatement', 'bankStatement']);
        $borrower = $campaign->borrower;
        $profile = $borrower->borrowerProfile;
        $family = RiskFeatures::familyFor($campaign);

        return Inertia::render('Admin/Campaigns/Show', [
            'campaign' => CampaignPresenter::details($campaign),
            'borrower' => [
                'name' => $borrower->name,
                'email' => $borrower->email,
                'status' => $borrower->status,
                'verified' => $borrower->status === 'verified',
                'account_label' => AccountType::label($borrower->account_type),
                'borrowing_as' => $profile ? BorrowerProfile::TYPES[$profile->borrower_type] : null,
                'business_name' => $profile?->business_name,
                // The business's sector now, and whether the Shariah rules in force allow it
                // (PB-30, PB-32). An individual has no sector.
                'sector' => self::sector($profile),
                'verification_url' => route('admin.verifications.show', $borrower),
            ],
            'finances' => CampaignPresenter::finances($campaign->financials),
            'creditHistory' => CampaignPresenter::creditHistory($campaign->financials),
            'creditReport' => $campaign->creditReportDocument()?->toListItem(),
            // PB-69: the automatic checks on the report the request was submitted with.
            'creditReportPanel' => CreditReportPresenter::forAdmin($campaign->creditReportDocument()?->loadMissing('creditReportCheck')),
            // What the request's risk model works from, so the admin can sanity-check it (PB-67:
            // the business's five features for an SME, the owner's ratios for an individual).
            'ratios' => $family === RiskScore::FAMILY_SME ? self::smeInputs($campaign) : self::ratios($campaign),
            'ratiosDescription' => $family === RiskScore::FAMILY_SME
                ? 'Worked out from the business details the request was submitted with.'
                : 'Worked out from the owner’s finances above.',
            // Only the LendingClub model was trained on 36 and 60 month loans.
            'tenureOutsideTrainingRange' => $family === RiskScore::FAMILY_INDIVIDUAL && RiskFeatures::tenureOutsideTrainingRange($campaign->tenure_months),
            // PB-26, PB-61: the model's grade with everything behind it, and the business health
            // check. The grade is advisory: it never decides the request.
            ...RiskPresenter::forAdmin($campaign),
            'business' => CampaignPresenter::businessDetails($campaign),
            // The statements the health check counted (PB-62: the profile's, last 3 months), so this
            // card and the documents check always agree.
            'bankStatement' => BusinessHealthInput::bankStatementFor($campaign)?->toListItem(),
            // PB-25: approval waits for the latest score; a failed one can be started again.
            'scored' => CampaignReviewService::hasScore($campaign),
            'rescoreUrl' => self::canRescore($campaign) ? route('admin.campaigns.rescore', $campaign) : null,
            'decisions' => CampaignReviewService::decisionsFor($campaign),
            // PB-32: the Shariah rules version a Murabahah or Mudarabah request was checked
            // against (null for conventional, and for requests made before rules were versioned).
            'shariahRuleVersion' => $campaign->isShariah() ? $campaign->shariahRuleVersion?->version : null,
            // PB-30: a live Murabahah or Mudarabah whose business is now in a prohibited sector
            // takes no new pledges; the administrator decides whether to suspend it.
            'pledgeBlocked' => $campaign->status === Campaign::STATUS_LIVE ? ShariahCompliance::pledgeRefusal($campaign) : null,
            // PB-27: administrators' notes on the risk assessment, newest first.
            'riskNotes' => $campaign->riskNotes()->with(['author:id,name', 'riskScore:id,grade,model_version'])->get()
                ->map(fn (RiskNote $note) => [
                    'id' => $note->id,
                    'body' => $note->body,
                    'author' => $note->author->name,
                    'created_at' => $note->created_at->toIso8601String(),
                    'grade' => $note->riskScore?->grade,
                    'model_version' => $note->riskScore?->model_version,
                ]),
            'riskNoteUrl' => route('admin.campaigns.risk-notes.store', $campaign),
            // PB-40: funding progress and every pledge, once the campaign has been approved.
            ...self::funding($campaign),
            'fundingDays' => Campaign::FUNDING_DAYS,
            // For the approve confirmation: the deadline if approved now, as a Maldives date.
            'deadlineIfApproved' => Campaign::localDate(Campaign::fundingDeadlineFrom(now())),
            'decideUrl' => route('admin.campaigns.decide', $campaign),
            // PB-54: back to the (filtered) list or page the admin came from.
            'back' => ReturnUrl::back($request, 'admin.campaigns.index'),
        ]);
    }

    /** Pledge statuses as the admin's pledge list shows them. */
    public const PLEDGE_STATUS_LABELS = ['held' => 'Held in escrow', 'settled' => 'Paid out', 'refunded' => 'Refunded'];

    /**
     * PB-40: how much was raised, from how many investors, against the target and deadline, and
     * each pledge (newest first) with its reference and investor. Null before approval: a request
     * under review or rejected has no pledges.
     *
     * @return array{funding: array<string, mixed>|null, pledges: list<array<string, mixed>>}
     */
    private static function funding(Campaign $campaign): array
    {
        if ($campaign->approved_at === null) {
            return ['funding' => null, 'pledges' => []];
        }

        $pledges = $campaign->pledges()->with('investor:id,ref,name,account_type')->orderByDesc('created_at')->orderByDesc('id')->get();
        $counted = $pledges->whereIn('status', Pledge::COUNTED_STATUSES);
        $raised = $counted->sum(fn (Pledge $pledge) => Money::fromDatabase($pledge->amount));
        $target = Money::fromDatabase($campaign->amount_requested);

        return [
            'funding' => [
                'raised' => Money::fromCents($raised),
                'target' => Money::fromCents($target),
                'remaining' => Money::fromCents(max(0, $target - $raised)),
                'investors' => $counted->pluck('investor_id')->unique()->count(),
                'refunded' => Money::fromCents($pledges->where('status', 'refunded')->sum(fn (Pledge $pledge) => Money::fromDatabase($pledge->amount))),
                'deadline' => $campaign->fundingDeadlineLabel(),
            ],
            'pledges' => $pledges->map(fn (Pledge $pledge) => [
                'id' => $pledge->id,
                'ref' => $pledge->ref,
                'amount' => Money::fromCents(Money::fromDatabase($pledge->amount)),
                'status' => $pledge->status,
                'status_label' => self::PLEDGE_STATUS_LABELS[$pledge->status] ?? ucfirst($pledge->status),
                'created_at' => $pledge->created_at?->toIso8601String(),
                'investor' => ['name' => $pledge->investor->name, 'ref' => $pledge->investor->ref, 'account_type' => $pledge->investor->account_type, 'url' => route('admin.users.show', $pledge->investor, false)],
            ])->values()->all(),
        ];
    }

    /**
     * The business's current verified sector and its status under the Shariah rules in force:
     * "Allowed", or "Prohibited since rules vN". An individual has no sector; null when there
     * is no profile at all.
     *
     * @return array{label: string, status: string|null, prohibited: bool}|null
     */
    private static function sector(?BorrowerProfile $profile): ?array
    {
        if ($profile === null) {
            return null;
        }

        if (! $profile->isSme()) {
            return ['label' => 'Individual: no sector', 'status' => null, 'prohibited' => false];
        }

        if ($profile->sector === null) {
            return ['label' => 'Not recorded', 'status' => null, 'prohibited' => false];
        }

        $since = ShariahRuleVersion::sectorProhibitedSince($profile->sector);

        return [
            'label' => BorrowerProfile::SECTORS[$profile->sector] ?? $profile->sector,
            'status' => $since === null ? 'Allowed' : "Prohibited since rules v{$since}",
            'prohibited' => $since !== null,
        ];
    }

    /**
     * "Score again" (PB-25): start a new score for a request waiting for review whose last
     * score failed or was never made. The call itself is queued as usual.
     */
    public function rescore(Request $request, Campaign $campaign, RiskScorer $scorer): RedirectResponse
    {
        $campaign->load(['latestRiskScore', 'financials']);
        abort_unless($campaign->status === Campaign::STATUS_SUBMITTED, 409, 'Only a request waiting for review can be scored again.');

        if (! self::canRescore($campaign)) {
            return back()->with('status', 'This request is already scored, or its score is on its way.');
        }

        $scorer->retry($campaign);

        return back()->with('status', 'Scoring again. The grade appears here when the risk service answers.');
    }

    /**
     * "Score again" is for a request waiting for review whose score failed or was never made
     * (one submitted before PB-25). A pending score is already on its way, and a finished one
     * is the score the admin is reviewing.
     */
    private static function canRescore(Campaign $campaign): bool
    {
        return $campaign->status === Campaign::STATUS_SUBMITTED
            && in_array($campaign->latestRiskScore?->status, [null, RiskScore::STATUS_FAILED], true);
    }

    public function decide(CampaignDecisionRequest $request, Campaign $campaign, CampaignReviewService $reviews): RedirectResponse
    {
        $admin = $request->user();
        $decision = $request->validated('decision');
        $reason = $request->validated('reason');

        $campaign = match ($decision) {
            CampaignReviewService::APPROVE => DB::transaction(function () use ($request, $campaign, $admin, $reviews) {
                $approved = $reviews->approve($campaign, $admin);
                // PB-69: approved although the request's credit report needed manual review.
                if (CreditReports::needsNote($check = $request->creditReportCheck())) {
                    CreditReports::recordOverride($check, $approved, $admin, $request->validated('credit_report_note'));
                }

                return $approved;
            }),
            CampaignReviewService::REJECT => $reviews->reject($campaign, $admin, $reason),
            CampaignReviewService::SUSPEND => $reviews->suspend($campaign, $admin, $reason),
        };

        $message = match ($decision) {
            CampaignReviewService::APPROVE => "\"{$campaign->title}\" is live until {$campaign->fundingDeadlineLabel()}. The borrower has been notified.",
            CampaignReviewService::REJECT => "\"{$campaign->title}\" has been rejected and the borrower notified of the reason.",
            CampaignReviewService::SUSPEND => "\"{$campaign->title}\" has been suspended and the borrower notified of the reason.",
        };

        // Back to the page the review was opened from, if it came with a safe return_to.
        $returnTo = ReturnUrl::sanitize($request->input(ReturnUrl::PARAM));

        return ($returnTo ? redirect($returnTo) : to_route('admin.campaigns.index'))->with('status', $message);
    }

    /**
     * The LendingClub model's three ratios (PB-26).
     *
     * @return list<array{label: string, value: string, mono: bool}>
     */
    private static function ratios(Campaign $campaign): array
    {
        $features = RiskFeatures::forIndividual($campaign);

        return [
            ['label' => 'Loan to income', 'value' => number_format($features['loan_to_income'], 2).' × annual income', 'mono' => true],
            ['label' => 'Monthly principal as a share of monthly income', 'value' => number_format($features['repayment_burden'] * 100, 1).'%', 'mono' => true],
            ['label' => 'Existing debt repayments as a share of income', 'value' => number_format($features['dti'], 1).'%', 'mono' => true],
        ];
    }

    /**
     * The business-loan model's five inputs, in words (PB-67).
     *
     * @return list<array{label: string, value: string, mono: bool}>
     */
    private static function smeInputs(Campaign $campaign): array
    {
        $features = RiskFeatures::forSme($campaign);

        return [
            ['label' => 'Sector', 'value' => BorrowerProfile::SECTORS[$features['sector']] ?? $features['sector'], 'mono' => false],
            ['label' => 'New business (trading two years or less)', 'value' => $features['new_business'] ? 'Yes' : 'No', 'mono' => false],
            ['label' => 'Amount requested, in US dollars at the fixed rate', 'value' => 'USD '.number_format($features['amount_usd']).' (MVR '.number_format((float) config('risk.sme.mvr_per_usd'), 2).' per USD)', 'mono' => true],
            ['label' => 'Employees', 'value' => KycFields::employeesLabel($features['employees']), 'mono' => true],
            ['label' => 'Part of a franchise', 'value' => $features['franchise'] ? 'Yes' : 'No', 'mono' => false],
        ];
    }
}
