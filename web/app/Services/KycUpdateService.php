<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\KycDocument;
use App\Models\KycUpdate;
use App\Models\StagedUpload;
use App\Models\User;
use App\Notifications\KycUpdateDecided;
use App\Support\BusinessHealthInput;
use App\Support\KycFields;
use App\Support\Money;
use App\Support\PlatformActivity;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Update KYC (PB-62): a verified user's changes, the administrator's decision, and the
 * one-click confirmation.
 *
 * The rule throughout: one set of verified details is in force at all times. A change goes
 * into the user's one pending KycUpdate and touches nothing else; approving it applies the
 * whole update in one transaction; rejecting it leaves everything as it was. The account stays
 * `verified` all along, so nothing that needs a verified account (payments, top-ups,
 * withdrawals) ever stops because the user updated their details. PB-58 sent the account back
 * to pending instead, which stopped repayments too.
 *
 * Every step locks the user's row, so two saves (or a save and a decision) can't interleave,
 * and the unique index on kyc_updates.pending_user_id refuses a second pending update anyway.
 */
class KycUpdateService
{
    public const PENDING_BLOCKS_CONFIRM = 'You already have changes waiting for an administrator, so there is nothing to confirm yet. Your review stays on hold until they are decided.';

    public const PENDING_BLOCKS_APPLICATION = 'You have changes to your details waiting for an administrator. You can apply for financing once they are decided.';

    public function __construct(private readonly KycDocumentStore $documents) {}

    /**
     * Save one section's values. A change to the phone number applies at once; every other
     * change is added to the pending update (created if there is none). Changing a field back
     * to its verified value takes it out of the update, and an update left with nothing in it
     * is withdrawn.
     *
     * @param  array<string, mixed>  $values
     * @return array{update: ?KycUpdate, immediate: list<string>, reviewed: list<string>}
     */
    public function propose(User $user, string $section, array $values): array
    {
        return DB::transaction(function () use ($user, $section, $values) {
            $user = self::locked($user);
            $profile = KycFields::profile($user);
            $fields = KycFields::sections($user)[$section] ?? [];
            $immediate = [];
            $proposed = [];

            foreach ($fields as $field) {
                if (! array_key_exists($field, $values)) {
                    continue;
                }
                $old = KycFields::normalise($field, KycFields::current($user, $field, $profile));
                $new = KycFields::normalise($field, $values[$field]);
                if (in_array($field, KycFields::IMMEDIATE, true)) {
                    if ($old !== $new) {
                        $profile->{$field} = $values[$field];
                        $immediate[] = $field;
                    }

                    continue;
                }
                $proposed[$field] = ['old' => $old, 'new' => $new];
            }

            if ($immediate !== []) {
                $profile->save();
                AuditLog::record('kyc.contact_changed', $user, ['fields' => $immediate], $user);
            }

            $update = $user->pendingKycUpdate;
            $changes = $update?->changeList() ?? [];
            foreach ($proposed as $field => $change) {
                if ($change['old'] === $change['new']) {
                    unset($changes[$field]);
                } else {
                    // The old value is always what is verified now, however often it is edited.
                    $changes[$field] = ['old' => $changes[$field]['old'] ?? $change['old'], 'new' => $change['new']];
                }
            }

            if ($update === null && $changes === []) {
                return ['update' => null, 'immediate' => $immediate, 'reviewed' => []];
            }
            if ($update !== null && $changes === [] && $update->documentIds() === []) {
                $update->delete();
                AuditLog::record('kyc.update_withdrawn', $user, [], $user);

                return ['update' => null, 'immediate' => $immediate, 'reviewed' => []];
            }

            $update ??= self::newUpdate($user);
            $update->proposed_changes = $changes === [] ? null : $changes;
            if ($changes !== []) {
                $update->kind = KycUpdate::KIND_UPDATE;
            }
            $update->save();

            AuditLog::record('kyc.update_submitted', $user, ['update_id' => $update->id, 'fields' => array_keys($changes)], $user);

            return ['update' => $update, 'immediate' => $immediate, 'reviewed' => array_keys(array_intersect_key($changes, $proposed))];
        });
    }

    /**
     * A new document for one of the user's slots. It waits with the pending update; the
     * verified document stays current until the update is approved. Uploading the same slot
     * again replaces the earlier upload within the update. PB-69: the earlier one was never
     * decided, so it is deleted (file, row and credit report check), not kept.
     */
    public function addDocument(User $user, UploadedFile|StagedUpload $file, string $type, string $kind = KycUpdate::KIND_UPDATE): KycUpdate
    {
        $document = null;

        try {
            return DB::transaction(function () use ($user, $file, $type, $kind, &$document) {
                $user = self::locked($user);
                $update = $user->pendingKycUpdate ?? self::newUpdate($user, $kind);
                if ($update->exists && $update->changeList() !== [] || $type !== KycDocument::TYPE_BANK_STATEMENT) {
                    $update->kind = KycUpdate::KIND_UPDATE;
                }
                $update->save();

                $earlier = KycDocument::where('kyc_update_id', $update->id)->where('document_type', $type)->whereNull('replaced_at')->get();
                foreach ($earlier as $old) {
                    $this->documents->destroy($old);
                }
                $document = $this->documents->store($user, $file, $type, null, $update);

                $update->document_ids = [...array_values(array_diff($update->documentIds(), $earlier->modelKeys())), $document->id];
                $update->save();

                AuditLog::record('kyc.document_submitted', $user, ['update_id' => $update->id, 'document_id' => $document->id, 'document_type' => $type], $user);

                return $update;
            });
        } catch (Throwable $e) {
            if ($document !== null) {
                $this->documents->discard($document);
            }
            throw $e;
        }
    }

    /**
     * PB-69 (hand-test fix): Remove on a new file waiting in the user's KYC update, before an
     * administrator decides it. The file, its row and its credit report check are deleted, and
     * the update no longer lists it; an update left with nothing to review is withdrawn, as when
     * its last change is undone (propose()). A financing application or a review confirmation
     * was sent as a whole, so its files can only be replaced, not removed.
     */
    public function withdrawDocument(User $user, KycDocument $document): void
    {
        DB::transaction(function () use ($user, $document) {
            $user = self::locked($user);
            $update = $user->pendingKycUpdate;
            $document = KycDocument::whereKey($document->id)->lockForUpdate()->first();
            if ($update === null || $document === null || $document->kyc_update_id !== $update->id
                || $document->replaced_at !== null || $update->kind !== KycUpdate::KIND_UPDATE) {
                throw ValidationException::withMessages(['upload' => 'This file can no longer be removed. Replace it instead.']);
            }

            $this->documents->destroy($document);
            $update->document_ids = array_values(array_diff($update->documentIds(), [$document->id]));
            AuditLog::record('kyc.document_withdrawn', $user, ['update_id' => $update->id, 'document_type' => $document->document_type], $user);

            if ($update->changeList() === [] && $update->documentIds() === []) {
                $update->delete();
                AuditLog::record('kyc.update_withdrawn', $user, [], $user);
            } else {
                $update->save();
            }
        });
    }

    /**
     * ACCOUNTS-1, "Apply for financing": an Individual's financial profile and salary slips, sent
     * as one financing application (a KycUpdate of kind `financing`). Nothing about the account
     * changes until an administrator approves it, which applies the finances, makes the salary
     * slip current and switches borrowing on (approve()). One pending update at a time, as for
     * every KYC update, so an Individual with other changes waiting applies once those are decided.
     *
     * @param  array<string, mixed>  $finances  the validated financial profile
     */
    public function applyForFinancing(User $user, array $finances, UploadedFile|StagedUpload $salarySlip, UploadedFile|StagedUpload $creditReport): KycUpdate
    {
        $document = null;
        $report = null;

        try {
            return DB::transaction(function () use ($user, $finances, $salarySlip, $creditReport, &$document, &$report) {
                $user = self::locked($user);
                if (! $user->isIndividual() || $user->canBorrow()) {
                    throw ValidationException::withMessages(['application' => 'Borrowing is already switched on for this account.']);
                }
                if ($user->pendingKycUpdate !== null) {
                    throw ValidationException::withMessages(['application' => $user->pendingKycUpdate->kind === KycUpdate::KIND_FINANCING
                        ? 'Your financing application is already with an administrator.'
                        : self::PENDING_BLOCKS_APPLICATION]);
                }

                // Every field is proposed, even one equal to what is on file (a profile kept from
                // before account types): the administrator checks the whole financial profile.
                $profile = $user->borrowerProfile;
                $changes = [];
                foreach (BorrowerProfile::FINANCIAL_FIELDS as $field) {
                    $changes[$field] = [
                        'old' => KycFields::normalise($field, $profile?->{$field}),
                        'new' => KycFields::normalise($field, $finances[$field] ?? null),
                    ];
                }

                $update = self::newUpdate($user, KycUpdate::KIND_FINANCING);
                $update->proposed_changes = $changes;
                $update->save();

                $document = $this->documents->store($user, $salarySlip, KycDocument::TYPE_SALARY_SLIP, null, $update);
                // PB-69: the credit report goes with the application and is checked on upload.
                $report = $this->documents->store($user, $creditReport, KycDocument::TYPE_CREDIT_REPORT, null, $update);
                $update->document_ids = [$document->id, $report->id];
                $update->save();

                AuditLog::record('account.financing_applied', $user, ['update_id' => $update->id, 'document_id' => $document->id, 'credit_report_id' => $report->id], $user);

                return $update;
            });
        } catch (Throwable $e) {
            foreach ([$document, $report] as $stored) {
                if ($stored !== null) {
                    $this->documents->discard($stored);
                }
            }
            throw $e;
        }
    }

    /**
     * "Nothing has changed — confirm my details". Renews the review at once, with no admin
     * review, for borrowers and investors. An SME has to send its bank statements for the last
     * 3 months, which an administrator checks first: the review renews when that is approved.
     * (Individuals and SMEs alike: "borrowers and investors" before account types.)
     *
     * Returns the pending update for an SME, null when the review was renewed.
     */
    public function confirm(User $user, UploadedFile|StagedUpload|null $bankStatement = null): ?KycUpdate
    {
        $user = User::whereKey($user->id)->firstOrFail();
        if ($user->pendingKycUpdate !== null) {
            throw ValidationException::withMessages(['confirm' => self::PENDING_BLOCKS_CONFIRM]);
        }

        if ($user->borrowerProfile?->isSme()) {
            if ($bankStatement === null) {
                throw ValidationException::withMessages(['file' => 'Upload your business bank statements for the last 3 months to confirm your details.']);
            }

            return $this->addDocument($user, $bankStatement, KycDocument::TYPE_BANK_STATEMENT, KycUpdate::KIND_CONFIRMATION);
        }

        DB::transaction(function () use ($user) {
            $user = self::locked($user);
            if ($user->pendingKycUpdate !== null) {
                throw ValidationException::withMessages(['confirm' => self::PENDING_BLOCKS_CONFIRM]);
            }
            $user->renewKycReview();
            $user->save();
            AuditLog::record('kyc.confirmed', $user, ['reviewed_at' => $user->kyc_reviewed_at->toIso8601String()], $user);
        });

        return null;
    }

    /**
     * Apply the whole update: the profile's new values, the new documents as the current ones
     * (each replacing the one in its slot), and a renewed review. Then refresh the snapshots of
     * the user's requests still awaiting review, which rescores them through RescoreOnChange.
     * An SME's review only renews when the update brings new bank statements (one per quarter).
     */
    /**
     * @param  array<string, mixed>  $checked  what the administrator confirmed, kept in the audit
     *                                         entry (PB-69: date_of_birth_checked)
     */
    public function approve(KycUpdate $update, User $admin, array $checked = []): KycUpdate
    {
        [$update, $user, $renewed] = DB::transaction(function () use ($update, $admin, $checked) {
            [$update, $user] = self::lockedPending($update);
            $profile = KycFields::profile($user);
            foreach ($update->changeList() as $field => $change) {
                KycFields::assign($user, $profile, $field, $change['new']);
            }
            $profile->save();
            // PB-69: a corrected date of birth is on the user.
            if ($user->isDirty('date_of_birth')) {
                $user->save();
            }

            $documents = KycDocument::where('kyc_update_id', $update->id)->whereNull('replaced_at')->get();
            foreach ($documents as $document) {
                $user->kycDocuments()->where('document_type', $document->document_type)->update(['replaced_at' => now()]);
                $document->forceFill([
                    'kyc_update_id' => null,
                    'status' => 'approved',
                    'reviewed_by' => $admin->id,
                    'reviewed_at' => now(),
                ])->save();
            }

            // ACCOUNTS-1: an approved financing application switches borrowing on. The review
            // renews with it, so the shorter borrowing period (90 days) starts from today rather
            // than making the account overdue at once.
            $financing = $update->kind === KycUpdate::KIND_FINANCING;
            if ($financing) {
                $user->enableBorrowing();
            }
            $renewed = self::renewsReview($user, $documents->pluck('document_type')->all());
            if ($renewed) {
                $user->renewKycReview();
            }
            if ($financing || $renewed) {
                $user->save();
            }

            $update->forceFill(['status' => KycUpdate::STATUS_APPROVED, 'reviewed_by' => $admin->id, 'reviewed_at' => now()])->save();
            $refreshed = self::refreshAwaitingReview($user->unsetRelations());

            AuditLog::record('kyc.update_approved', $update, [
                'user_id' => $user->id,
                'fields' => array_keys($update->changeList()),
                'document_ids' => $documents->pluck('id')->all(),
                'review_renewed' => $renewed,
                'requests_refreshed' => $refreshed,
                'borrowing_enabled' => $financing,
                ...$checked,
            ], $admin);

            return [$update, $user, $renewed];
        });

        // After the commit: a rolled-back decision never sends anything.
        $user->notify(new KycUpdateDecided(true, null, $renewed, $update->kind, $update->ref));

        return $update;
    }

    /**
     * Whether approving an update with these new documents renews the user's review. An
     * Individual: always. An SME: only with that quarter's bank statements.
     *
     * @param  list<string>  $documentTypes
     */
    public static function renewsReview(User $user, array $documentTypes): bool
    {
        return ! $user->isSme() || in_array(KycDocument::TYPE_BANK_STATEMENT, $documentTypes, true);
    }

    /**
     * Turn the update down. Nothing about the account changes: the verified details and
     * documents stay, and so does the review date, so a review that has passed its due date is
     * overdue again at once, with no new grace period.
     */
    public function reject(KycUpdate $update, User $admin, string $reason): KycUpdate
    {
        [$update, $user] = DB::transaction(function () use ($update, $admin, $reason) {
            [$update, $user] = self::lockedPending($update);

            KycDocument::where('kyc_update_id', $update->id)->whereNull('replaced_at')->get()
                ->each(fn (KycDocument $document) => $document->forceFill([
                    'status' => 'rejected',
                    'reviewed_by' => $admin->id,
                    'reviewed_at' => now(),
                    'rejection_reason' => $reason,
                ])->save());

            $update->forceFill([
                'status' => KycUpdate::STATUS_REJECTED,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'reason' => $reason,
            ])->save();

            AuditLog::record('kyc.update_rejected', $update, ['user_id' => $user->id, 'reason' => $reason], $admin);

            return [$update, $user];
        });

        $user->notify(new KycUpdateDecided(false, $reason, false, $update->kind, $update->ref));

        return $update;
    }

    /**
     * Copy the newly verified profile into the user's requests that are still awaiting review:
     * the financial snapshot (with the platform commitments as they are now) and an SME's
     * health check. Changing the financial snapshot rescores the request through the PB-25
     * observer, which only starts a new score if the model's features actually changed.
     *
     * Approved, listed, funded, paying and finished requests are left alone: their scores and
     * health checks belong to the decision already made on them.
     *
     * @return list<int> the ids of the requests refreshed
     */
    public static function refreshAwaitingReview(User $user): array
    {
        $profile = $user->borrowerProfile;
        if ($profile === null) {
            return [];
        }

        $refreshed = [];
        $campaigns = $user->campaigns()->where('status', Campaign::STATUS_SUBMITTED)->with(['financials', 'businessDetails'])->get();
        foreach ($campaigns as $campaign) {
            $campaign->setRelation('borrower', $user);
            $campaign->financials?->update([
                ...$profile->financialProfile(),
                'platform_monthly_commitments' => Money::fromCents(PlatformActivity::monthlyCommitmentsCents($user)),
            ]);
            if ($profile->isSme() && $profile->hasBusinessFigures()) {
                $snapshot = BusinessHealthInput::snapshot($campaign, $profile);
                $campaign->businessDetails
                    ? $campaign->businessDetails->update($snapshot)
                    : $campaign->businessDetails()->create($snapshot);
            }
            $refreshed[] = $campaign->id;
        }

        return $refreshed;
    }

    private static function locked(User $user): User
    {
        return User::whereKey($user->id)->lockForUpdate()->with(['borrowerProfile', 'investorProfile', 'pendingKycUpdate'])->firstOrFail();
    }

    private static function newUpdate(User $user, string $kind = KycUpdate::KIND_UPDATE): KycUpdate
    {
        $update = new KycUpdate(['kind' => $kind]);
        $update->user()->associate($user);
        $update->submitted_at = now();

        return $update;
    }

    /**
     * @return array{KycUpdate, User}
     */
    private static function lockedPending(KycUpdate $update): array
    {
        // The user's row first, then the update's: the order propose() takes them in, so a
        // save and a decision at the same moment wait for each other instead of deadlocking.
        $user = self::locked(User::findOrFail($update->user_id));
        $update = KycUpdate::whereKey($update->id)->lockForUpdate()->firstOrFail();
        if (! $update->isPending()) {
            throw ValidationException::withMessages(['decision' => 'This update has already been decided.']);
        }

        return [$update, $user];
    }
}
