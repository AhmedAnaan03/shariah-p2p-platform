<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\KycDocument;
use App\Models\User;
use App\Models\VerificationDecision;
use App\Notifications\VerificationDecided;
use App\Support\VerificationChecklist;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * An administrator's verification decision on a borrower or investor (PB-11).
 *
 * One decision covers the account and every document still waiting for review. Everything
 * the decision changes is written in one database transaction, so a failure part-way leaves
 * nothing half-done; the user is notified only after the transaction has committed.
 */
class VerificationService
{
    /**
     * @param  array<string, mixed>  $checked  what the administrator confirmed, kept in the audit
     *                                         entry (PB-69: date_of_birth_checked)
     */
    public function approve(User $applicant, User $admin, array $checked = []): User
    {
        return $this->decide($applicant, $admin, approved: true, reason: null, checked: $checked);
    }

    public function reject(User $applicant, User $admin, string $reason): User
    {
        return $this->decide($applicant, $admin, approved: false, reason: $reason);
    }

    /**
     * @param  array<string, mixed>  $checked
     */
    private function decide(User $applicant, User $admin, bool $approved, ?string $reason, array $checked = []): User
    {
        $decisionRef = null;
        $applicant = DB::transaction(function () use ($applicant, $admin, $approved, $reason, $checked, &$decisionRef) {
            // Lock the user's row until the transaction ends: if two admins decide at the same
            // moment, the second waits, then sees the account is no longer pending.
            $applicant = User::whereKey($applicant->id)->lockForUpdate()->firstOrFail();

            if (! $applicant->isPending()) {
                throw ValidationException::withMessages([
                    'decision' => 'This account has already been decided, so it is no longer waiting for review.',
                ]);
            }

            $checklist = VerificationChecklist::for($applicant);
            if ($approved && ! $checklist->isReadyForReview()) {
                throw ValidationException::withMessages([
                    'decision' => 'This account can\'t be approved yet: it has not completed and submitted every onboarding step.',
                ]);
            }

            // PB-69: an account from before PB-69 has to add its date of birth first.
            if ($approved && $applicant->needsDateOfBirth()) {
                throw ValidationException::withMessages([
                    'decision' => 'This account can\'t be approved yet: it has no date of birth to check against the ID card.',
                ]);
            }

            $statusBefore = $applicant->status;
            $documentIds = $applicant->kycDocuments()->where('status', 'pending')->pluck('id')->all();

            // status and status_reason are not mass-assignable; set them one by one.
            $applicant->status = $approved ? 'verified' : 'rejected';
            $applicant->status_reason = $reason;
            // After a rejection the user fixes their details and submits again (PB-53).
            if (! $approved) {
                $applicant->verification_submitted_at = null;
            }
            // PB-62: verifying the account starts its periodic KYC review.
            if ($approved) {
                $applicant->renewKycReview();
            }
            $applicant->save();

            // Documents rejected in an earlier review keep that earlier decision.
            KycDocument::whereKey($documentIds)->update([
                'status' => $approved ? 'approved' : 'rejected',
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'rejection_reason' => $reason,
            ]);

            // PB-68: the decision is a record of its own (VER-...), linked to its audit entry.
            $decision = new VerificationDecision;
            $decision->user()->associate($applicant);
            $decision->admin()->associate($admin);
            $decision->decision = $approved ? 'approved' : 'rejected';
            $decision->reason = $reason;
            $decision->save();

            $entry = AuditLog::record($approved ? 'user.verified' : 'user.rejected', $applicant, [
                'reason' => $reason,
                'status_before' => $statusBefore,
                'status_after' => $applicant->status,
                'document_ids' => $documentIds,
                'decision_ref' => $decision->ref,
                ...$checked,
            ], $admin);
            DB::table('verification_decisions')->where('id', $decision->id)->update(['audit_log_id' => $entry->id]);
            $decisionRef = $decision->ref;

            return $applicant;
        });

        // After the commit: a rolled-back decision never sends an email.
        $applicant->notify(new VerificationDecided($approved, $reason, $decisionRef));

        return $applicant;
    }
}
