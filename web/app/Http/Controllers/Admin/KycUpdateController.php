<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\VerificationDecisionRequest;
use App\Models\KycDocument;
use App\Models\KycUpdate;
use App\Models\Role;
use App\Models\User;
use App\Services\KycUpdateService;
use App\Support\DocumentSlots;
use App\Support\KycFields;
use App\Support\KycReview;
use App\Support\ListFilters;
use App\Support\ReturnUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        $filters = ListFilters::from($request, ['role' => [Role::BORROWER, Role::INVESTOR], 'kind' => [KycUpdate::KIND_UPDATE, KycUpdate::KIND_CONFIRMATION]]);
        $query = KycUpdate::where('status', KycUpdate::STATUS_PENDING)
            ->with('user.role')
            ->when($filters->get('role'), fn ($q, $role) => $q->whereHas('user.role', fn ($roles) => $roles->where('name', $role)))
            ->when($filters->get('kind'), fn ($q, $kind) => $q->where('kind', $kind))
            ->orderBy('submitted_at')
            ->orderBy('id');
        $filters->applySearch($query, ['user.name', 'user.email']);

        return Inertia::render('Admin/KycUpdates/Index', [
            'updates' => $query->get()->map(fn (KycUpdate $update) => [
                'id' => $update->id,
                'name' => $update->user->name,
                'email' => $update->user->email,
                'role' => $update->user->role->name,
                'role_label' => $update->user->role->label,
                'kind' => $update->kind,
                'summary' => self::summary($update),
                'submitted_at' => $update->submitted_at->toIso8601String(),
                'url' => route('admin.kyc-updates.show', $update),
            ])->values(),
            'hasAny' => KycUpdate::where('status', KycUpdate::STATUS_PENDING)->exists(),
            'filters' => $filters->toArray(),
            'filterOptions' => [
                'role' => ListFilters::options([Role::BORROWER => 'Borrowers', Role::INVESTOR => 'Investors']),
                'kind' => ListFilters::options([KycUpdate::KIND_UPDATE => 'Changed details', KycUpdate::KIND_CONFIRMATION => 'Quarterly confirmation']),
            ],
        ]);
    }

    public function show(Request $request, KycUpdate $kycUpdate): Response
    {
        $user = $kycUpdate->user()->with(['role', 'borrowerProfile', 'investorProfile', 'kycDocuments'])->firstOrFail();
        $proposed = KycDocument::whereIn('id', $kycUpdate->documentIds())->whereNull('replaced_at')->get();

        return Inertia::render('Admin/KycUpdates/Show', [
            'update' => [
                'id' => $kycUpdate->id,
                'kind' => $kycUpdate->kind,
                'status' => $kycUpdate->status,
                'reason' => $kycUpdate->reason,
                'submitted_at' => $kycUpdate->submitted_at->toIso8601String(),
                'reviewed_at' => $kycUpdate->reviewed_at?->toIso8601String(),
            ],
            'applicant' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role_label' => $user->role->label,
                'type_label' => $user->borrowerProfile?->isSme() ? 'Business (SME)' : null,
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
            'renewsReview' => ! $user->borrowerProfile?->isSme() || $proposed->contains('document_type', KycDocument::TYPE_BANK_STATEMENT),
            'canDecide' => $kycUpdate->isPending(),
            'decideUrl' => route('admin.kyc-updates.decide', $kycUpdate),
            'back' => ReturnUrl::back($request, 'admin.kyc-updates.index'),
        ]);
    }

    public function decide(VerificationDecisionRequest $request, KycUpdate $kycUpdate, KycUpdateService $kyc): RedirectResponse
    {
        $name = $kycUpdate->user->name;
        if ($request->validated('decision') === 'approve') {
            $kyc->approve($kycUpdate, $request->user());
            $message = "{$name}’s updated details have been approved and they have been notified.";
        } else {
            $kyc->reject($kycUpdate, $request->user(), $request->validated('reason'));
            $message = "{$name}’s update has been rejected and they have been notified of the reason.";
        }

        $returnTo = ReturnUrl::sanitize($request->input(ReturnUrl::PARAM));

        return ($returnTo ? redirect($returnTo) : to_route('admin.kyc-updates.index'))->with('status', $message);
    }

    /**
     * "Address, Monthly income + 1 document" for the queue row.
     */
    private static function summary(KycUpdate $update): string
    {
        $parts = array_map(fn (string $field) => KycFields::label($field), array_keys($update->changeList()));
        $documents = count($update->documentIds());
        if ($documents > 0) {
            $parts[] = $documents === 1 ? '1 document' : "{$documents} documents";
        }

        return $parts === [] ? 'No changes' : implode(', ', $parts);
    }
}
