<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\VerificationDecisionRequest;
use App\Models\KycDocument;
use App\Models\KycUpdate;
use App\Models\User;
use App\Services\KycUpdateService;
use App\Support\AccountType;
use App\Support\CreditReportPresenter;
use App\Support\CreditReports;
use App\Support\DocumentSlots;
use App\Support\KycFields;
use App\Support\KycReview;
use App\Support\ListFilters;
use App\Support\ReturnUrl;
use App\Support\TableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The administrator's queue of pending KYC updates (PB-62): verified users' changes to their
 * details and documents, oldest first, each shown as the verified value against the proposed
 * one, with approve or reject (a rejection needs a reason the user sees). Inside the admin
 * portal group, so only administrators reach it.
 */
class KycUpdateController extends Controller
{
    public function index(Request $request): Response
    {
        // ACCOUNTS-1: filtered by account type, and by the new "Financing application" kind.
        // PB-69: and the check status of a credit report sent with it.
        $filters = ListFilters::from($request, ['type' => AccountType::SELF_REGISTER, 'kind' => array_keys(KycUpdate::KIND_LABELS), 'credit_report' => array_keys(CreditReportPresenter::QUEUE_FILTERS)]);
        $query = KycUpdate::where('status', KycUpdate::STATUS_PENDING)
            ->with(['user', 'creditReport.creditReportCheck'])
            ->when($filters->get('type'), fn ($q, $type) => $q->whereHas('user', fn ($users) => $users->where('account_type', $type)))
            ->when($filters->get('kind'), fn ($q, $kind) => $q->where('kind', $kind));
        CreditReportPresenter::filter($query, 'creditReport', $filters->get('credit_report'));
        $filters->applySearch($query, ['ref', 'user.ref', 'user.name', 'user.email']);
        // PB-68: a dense, sortable table, oldest first by default.
        $user = fn (string $column) => fn ($q, $dir) => $q->orderBy(User::select($column)->whereColumn('users.id', 'kyc_updates.user_id'), $dir);
        $table = TableQuery::from($request, [
            'ref' => 'ref', 'name' => $user('name'), 'account' => $user('account_type'), 'kind' => 'kind', 'submitted' => 'submitted_at',
            'credit_report' => fn ($q, $dir) => CreditReportPresenter::orderBy($q, fn ($checks) => $checks
                ->join('kyc_documents', 'kyc_documents.id', '=', 'credit_report_checks.kyc_document_id')
                ->whereColumn('kyc_documents.kyc_update_id', 'kyc_updates.id')
                ->where('kyc_documents.document_type', KycDocument::TYPE_CREDIT_REPORT)
                ->whereNull('kyc_documents.replaced_at'), $dir),
        ], 'submitted', 'asc');

        return Inertia::render('Admin/KycUpdates/Index', [
            'updates' => $table->paginate($query, fn (KycUpdate $update) => [
                'id' => $update->id,
                'ref' => $update->ref,
                'name' => $update->user->name,
                'user_ref' => $update->user->ref,
                'email' => $update->user->email,
                'account_type' => $update->user->account_type,
                'kind' => $update->kind,
                'kind_label' => KycUpdate::KIND_LABELS[$update->kind],
                'summary' => self::summary($update),
                // PB-69: only an update that brought a credit report has one.
                'credit_report' => $update->creditReport ? CreditReportPresenter::forQueue($update->creditReport) : null,
                'submitted_at' => $update->submitted_at->toIso8601String(),
                'url' => route('admin.kyc-updates.show', $update),
            ]),
            'table' => $table->toArray(),
            'hasAny' => KycUpdate::where('status', KycUpdate::STATUS_PENDING)->exists(),
            'filters' => $filters->toArray(),
            'filterOptions' => [
                'type' => ListFilters::options(VerificationController::TYPE_FILTERS),
                'kind' => ListFilters::options(KycUpdate::KIND_LABELS),
                'credit_report' => ListFilters::options(CreditReportPresenter::QUEUE_FILTERS),
            ],
        ]);
    }

    public function show(Request $request, KycUpdate $kycUpdate): Response
    {
        $user = $kycUpdate->user()->with(['borrowerProfile', 'investorProfile', 'kycDocuments'])->firstOrFail();
        $proposed = KycDocument::whereIn('id', $kycUpdate->documentIds())->whereNull('replaced_at')->get();

        return Inertia::render('Admin/KycUpdates/Show', [
            'update' => [
                'id' => $kycUpdate->id,
                'ref' => $kycUpdate->ref,
                'kind' => $kycUpdate->kind,
                'kind_label' => KycUpdate::KIND_LABELS[$kycUpdate->kind],
                'status' => $kycUpdate->status,
                'reason' => $kycUpdate->reason,
                'submitted_at' => $kycUpdate->submitted_at->toIso8601String(),
                'reviewed_at' => $kycUpdate->reviewed_at?->toIso8601String(),
            ],
            'applicant' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'account_label' => AccountType::label($user->account_type),
                'reviewDue' => KycReview::applies($user) ? KycReview::dueDate($user)->toDateString() : null,
                'verificationUrl' => route('admin.verifications.show', $user),
            ],
            'changes' => collect($kycUpdate->changeList())->map(fn (array $change, string $field) => [
                'field' => $field,
                'label' => KycFields::label($field),
                'old' => KycFields::display($field, $change['old']),
                'new' => KycFields::display($field, $change['new']),
                'mono' => KycFields::isMono($field),
            ])->values(),
            'documents' => $proposed->map(fn (KycDocument $document) => [
                'proposed' => [...$document->toListItem(), 'type_label' => DocumentSlots::labelFor($user, $document->document_type)],
                'current' => ($current = $user->kycDocuments->firstWhere('document_type', $document->document_type))
                    ? [...$current->toListItem(), 'type_label' => DocumentSlots::labelFor($user, $current->document_type)]
                    : null,
            ])->values(),
            'renewsReview' => KycUpdateService::renewsReview($user, $proposed->pluck('document_type')->all()),
            'canDecide' => $kycUpdate->isPending(),
            'decideUrl' => route('admin.kyc-updates.decide', $kycUpdate),
            // PB-69: a corrected date of birth needs the "matches ID" tick, and a credit report
            // sent with the update shows its automatic checks.
            'checksDateOfBirth' => array_key_exists('date_of_birth', $kycUpdate->changeList()),
            'creditReport' => CreditReportPresenter::forAdmin($proposed->firstWhere('document_type', KycDocument::TYPE_CREDIT_REPORT)?->load('creditReportCheck')),
            'back' => ReturnUrl::back($request, 'admin.kyc-updates.index'),
        ]);
    }

    public function decide(VerificationDecisionRequest $request, KycUpdate $kycUpdate, KycUpdateService $kyc): RedirectResponse
    {
        $name = $kycUpdate->user->name;
        if ($request->validated('decision') === 'approve') {
            DB::transaction(function () use ($request, $kycUpdate, $kyc) {
                $kyc->approve($kycUpdate, $request->user(), $request->checksDateOfBirth() ? ['date_of_birth_checked' => true] : []);
                // PB-69: approved although the credit report sent with it needed manual review.
                if (CreditReports::needsNote($check = $request->creditReportCheck())) {
                    CreditReports::recordOverride($check, $kycUpdate, $request->user(), $request->validated('credit_report_note'));
                }
            });
            $message = $kycUpdate->kind === KycUpdate::KIND_FINANCING
                ? "{$name}’s financing application has been approved. Borrowing is now switched on and they have been notified."
                : "{$name}’s updated details have been approved and they have been notified.";
        } else {
            $kyc->reject($kycUpdate, $request->user(), $request->validated('reason'));
            $message = $kycUpdate->kind === KycUpdate::KIND_FINANCING
                ? "{$name}’s financing application has been rejected and they have been notified of the reason."
                : "{$name}’s update has been rejected and they have been notified of the reason.";
        }

        $returnTo = ReturnUrl::sanitize($request->input(ReturnUrl::PARAM));

        return ($returnTo ? redirect($returnTo) : to_route('admin.kyc-updates.index'))->with('status', $message);
    }

    /**
     * "Address, Monthly income + 1 document" for the queue row.
     */
    private static function summary(KycUpdate $update): string
    {
        if ($update->kind === KycUpdate::KIND_FINANCING) {
            return 'Financial profile, salary slips and credit report';
        }
        $parts = array_map(fn (string $field) => KycFields::label($field), array_keys($update->changeList()));
        $documents = count($update->documentIds());
        if ($documents > 0) {
            $parts[] = $documents === 1 ? '1 document' : "{$documents} documents";
        }

        return $parts === [] ? 'No changes' : implode(', ', $parts);
    }
}
