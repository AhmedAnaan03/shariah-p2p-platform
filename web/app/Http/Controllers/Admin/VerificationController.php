<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\VerificationDecisionRequest;
use App\Models\KycDocument;
use App\Models\User;
use App\Services\VerificationService;
use App\Support\AccountType;
use App\Support\Age;
use App\Support\CreditReportPresenter;
use App\Support\CreditReports;
use App\Support\DocumentSlots;
use App\Support\ListFilters;
use App\Support\ProfilePresenter;
use App\Support\ReturnUrl;
use App\Support\TableQuery;
use App\Support\VerificationChecklist;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The administrator's verification queue and review page (PB-11). Every route is inside the
 * admin portal group, so only administrators reach this controller.
 */
class VerificationController extends Controller
{
    public const TYPE_FILTERS = [AccountType::INDIVIDUAL => 'Individuals', AccountType::SME => 'SMEs'];

    /**
     * Pending Individuals and SMEs who have completed and submitted every onboarding step
     * (PB-53), oldest registration first. Accounts still completing it are only counted.
     */
    public function index(Request $request): Response
    {
        // ACCOUNTS-1: one account-type filter replaces the role and borrower-type filters.
        // PB-69: and the credit report's check status.
        $filters = ListFilters::from($request, ['type' => AccountType::SELF_REGISTER, 'credit_report' => array_keys(CreditReportPresenter::QUEUE_FILTERS)]);

        $query = User::awaitingVerification()
            ->with('kycDocuments.creditReportCheck')
            ->when($filters->get('type'), fn ($q, $type) => $q->where('account_type', $type));
        $filters->applySearch($query, ['ref', 'name', 'email']);

        [$ready, $incomplete] = $query->get()
            ->partition(fn (User $user) => VerificationChecklist::for($user)->isReadyForReview());

        // PB-68: a dense, sortable table, oldest registration first by default.
        $table = TableQuery::from($request, ['ref' => 'ref', 'name' => 'name', 'email' => 'email', 'account' => 'account_type', 'registered' => 'registered_at', 'documents' => 'documents_count', 'credit_report' => 'credit_report_rank'], 'registered', 'asc');

        return Inertia::render('Admin/Verifications/Index', [
            'applicants' => $table->paginateRows($ready->map(fn (User $user) => [
                // PB-69: the current credit report's checks (an SME's; an Individual has none yet).
                'credit_report' => $report = CreditReportPresenter::forQueue($user->kycDocuments->first(
                    fn (KycDocument $document) => $document->document_type === KycDocument::TYPE_CREDIT_REPORT && $document->status !== 'rejected')),
                'credit_report_rank' => $report['rank'],
                'id' => $user->id,
                'ref' => $user->ref,
                'name' => $user->name,
                'email' => $user->email,
                'account_type' => $user->account_type,
                'registered_at' => $user->created_at->toIso8601String(),
                'documents_count' => $user->kycDocuments->where('status', 'pending')->count(),
                // PB-68: for the expanded row.
                'business_name' => $user->borrowerProfile?->business_name,
                'submitted_at' => $user->verification_submitted_at?->toIso8601String(),
                'url' => route('admin.verifications.show', $user),
            ])->when($filters->get('credit_report'), fn ($rows, $status) => $rows->where('credit_report.status', $status))->values(), $request),
            'table' => $table->toArray(),
            'incompleteCount' => $incomplete->count(),
            // PB-54: the shared search-and-filter bar.
            'filters' => $filters->toArray(),
            'filterOptions' => [
                'type' => ListFilters::options(self::TYPE_FILTERS),
                'credit_report' => ListFilters::options(CreditReportPresenter::QUEUE_FILTERS),
            ],
        ]);
    }

    public function show(Request $request, User $user): Response
    {
        // Administrators are never verified through this queue.
        abort_if($user->isAdmin(), 404);

        $user->load(['borrowerProfile', 'investorProfile', 'kycDocuments']);
        $checklist = VerificationChecklist::for($user);

        return Inertia::render('Admin/Verifications/Show', [
            'applicant' => [
                'id' => $user->id,
                'ref' => $user->ref,
                'name' => $user->name,
                'email' => $user->email,
                'account_label' => AccountType::label($user->account_type),
                // ACCOUNTS-1: the sides an Individual has switched on, for an account verified earlier.
                'sides' => self::sides($user),
                'status' => $user->status,
                'status_reason' => $user->status_reason,
                'registered_at' => $user->created_at->toIso8601String(),
                // PB-69: compared with the national ID card before approving.
                'date_of_birth' => Age::display($user->date_of_birth),
            ],
            'profile' => ProfilePresenter::details($user),
            'documents' => $user->kycDocuments->sortByDesc('id')->values()->map(fn (KycDocument $document) => [
                ...$document->toListItem(),
                'type_label' => DocumentSlots::labelFor($user, $document->document_type),
            ]),
            'missingDocuments' => array_map(fn ($type) => DocumentSlots::labelFor($user, $type), $checklist->missingDocumentTypes()),
            // Anything else the user hasn't finished (PB-53), so the admin knows why Approve is off.
            'missingSteps' => array_values(array_filter([
                $checklist->hasProfile() && ! $checklist->hasCompleteAddress() ? 'The address has not been completed.' : null,
                $checklist->hasProfile() && ! $checklist->hasFinancialProfile() ? 'The financial profile has not been completed.' : null,
                $user->isPending() && ! $checklist->isSubmitted() ? 'The account has not been submitted for verification.' : null,
            ])),
            'canDecide' => $user->isPending(),
            'canApprove' => $checklist->isReadyForReview(),
            'decideUrl' => route('admin.verifications.decide', $user),
            // PB-69: the account's credit report and its automatic checks (an SME gives one in
            // onboarding; an Individual only later, with Apply for financing).
            'creditReport' => CreditReportPresenter::forAdmin(CreditReports::current($user)),
            // PB-54: back to wherever the admin came from (a campaign review, the queue, ...).
            'back' => ReturnUrl::back($request, 'admin.verifications.index'),
        ]);
    }

    public function decide(VerificationDecisionRequest $request, User $user, VerificationService $verifications): RedirectResponse
    {
        abort_if($user->isAdmin(), 404);

        if ($request->validated('decision') === 'approve') {
            DB::transaction(function () use ($request, $user, $verifications) {
                $verifications->approve($user, $request->user(), ['date_of_birth_checked' => true]);
                // PB-69: approved although the credit report needed manual review.
                if (CreditReports::needsNote($check = $request->creditReportCheck())) {
                    CreditReports::recordOverride($check, $user, $request->user(), $request->validated('credit_report_note'));
                }
            });
            $message = "{$user->name} has been verified and notified.";
        } else {
            $verifications->reject($user, $request->user(), $request->validated('reason'));
            $message = "{$user->name} has been rejected and notified of the reason.";
        }

        // Back to the page the review was opened from, if it came with a safe return_to.
        $returnTo = ReturnUrl::sanitize($request->input(ReturnUrl::PARAM));

        return ($returnTo ? redirect($returnTo) : to_route('admin.verifications.index'))->with('status', $message);
    }

    /**
     * "Investing on since 3 Dec 2026", "Borrowing on since ..." for each side that is on.
     *
     * @return list<string>
     */
    private static function sides(User $user): array
    {
        return array_values(array_filter([
            $user->canInvest() ? 'Investing on since '.$user->investing_enabled_at->format('j M Y') : null,
            $user->canBorrow() ? 'Borrowing on since '.$user->borrowing_enabled_at->format('j M Y') : null,
        ]));
    }
}
