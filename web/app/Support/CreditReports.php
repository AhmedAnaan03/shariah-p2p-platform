<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\CreditReportCheck;
use App\Models\KycDocument;
use App\Models\KycUpdate;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * PB-69: the MMA credit report kept on a borrower's profile, and whether a financing request
 * can use it.
 *
 * The report is a document slot (DocumentSlots): an SME gives it in onboarding, an Individual
 * with Apply for financing, and either replaces it through Update KYC, where the new one waits
 * for an administrator like any other document. It is checked once, when it is uploaded
 * (CreditReportChecker), and each request records the report that was current when it was
 * submitted (campaigns.credit_report_document_id).
 *
 * A request can use the current report only if the report was generated within 90 days of
 * the request's submission. When the generated date couldn't be read (the report is still
 * being checked, or couldn't be read), the upload date stands in for it: the administrator
 * sees the failed check on the request either way.
 */
final class CreditReports
{
    /** How old (by its generated date) a report a new request uses may be. */
    public const REQUEST_MAX_AGE_DAYS = 90;

    public const MISSING = 'missing';

    public const WAITING = 'waiting';

    public const STALE = 'stale';

    public const USABLE = 'usable';

    public const UPLOAD_REQUIRED = 'Upload required: your MMA credit report. Every borrower now gives one, and it is reused by your financing requests.';

    /** PB-69: all a borrower is told about their report; the checks are for administrators only. */
    public const RECEIVED = 'Credit report received';

    public const WAITING_MESSAGE = 'Your new MMA credit report is waiting for an administrator. You can submit a financing request once it is approved.';

    /** Borrowers keep a credit report: an SME, and an Individual once borrowing is on. */
    public static function required(User $user): bool
    {
        return $user->canBorrow();
    }

    /** The current, verified report on the profile, or null. */
    public static function current(User $user): ?KycDocument
    {
        // kycDocuments() is the current document in each slot, never one attached to a request.
        return $user->kycDocuments()
            ->where('document_type', KycDocument::TYPE_CREDIT_REPORT)
            ->where('status', '!=', 'rejected')
            ->with('creditReportCheck')
            ->latest('id')->first();
    }

    /** A new report waiting with a KYC update or financing application, or null. */
    public static function waiting(User $user): ?KycDocument
    {
        // Not through kycDocuments(): that relation leaves out documents waiting with an update.
        return KycDocument::where('user_id', $user->id)
            ->where('document_type', KycDocument::TYPE_CREDIT_REPORT)
            ->whereNull('campaign_id')->whereNull('replaced_at')->whereNotNull('kyc_update_id')
            ->whereHas('kycUpdate', fn ($q) => $q->where('status', 'pending'))
            ->latest('id')->first();
    }

    /**
     * Whether a borrower must still upload a report: none on the profile and none waiting.
     * Shown as "Upload required" rather than an error.
     */
    public static function needsUpload(User $user): bool
    {
        return self::required($user) && self::current($user) === null && self::waiting($user) === null;
    }

    /**
     * Whether a request submitted on $on can use the current report.
     *
     * @return array{state: string, document: ?KycDocument, generated_on: ?CarbonImmutable}
     */
    public static function forRequest(User $user, ?CarbonImmutable $on = null): array
    {
        $on ??= CarbonImmutable::now();
        $document = self::current($user);
        if ($document === null) {
            return ['state' => self::waiting($user) ? self::WAITING : self::MISSING, 'document' => null, 'generated_on' => null];
        }

        $generated = self::generatedOn($document);
        $state = $generated->lt($on->startOfDay()->subDays(self::REQUEST_MAX_AGE_DAYS)) ? self::STALE : self::USABLE;
        if ($state === self::STALE && self::waiting($user)) {
            $state = self::WAITING;
        }

        return ['state' => $state, 'document' => $document, 'generated_on' => $generated];
    }

    /** The report's generated date as read from it, or its upload date when it couldn't be read. */
    public static function generatedOn(KycDocument $document): CarbonImmutable
    {
        $check = $document->creditReportCheck;

        return $check?->generated_on !== null
            ? CarbonImmutable::parse($check->generated_on)
            : CarbonImmutable::parse($document->created_at)->startOfDay();
    }

    public static function staleMessage(CarbonImmutable $generated): string
    {
        return 'Upload a recent credit report. Your report was generated on '.$generated->format('j M Y')
            .', more than '.self::REQUEST_MAX_AGE_DAYS.' days ago, and a financing request needs one from the last '.self::REQUEST_MAX_AGE_DAYS.' days.';
    }
    // ---- Approving despite flags --------------------------------------------------------------

    public const NOTE_REQUIRED = 'The credit report needs manual review. Write a short note on what you checked before approving.';

    public const NOTE_TOO_SHORT = 'Write at least 10 characters about what you checked.';

    public const NOTE_TOO_LONG = 'The note must be 500 characters or fewer.';

    /** The check on the account's current credit report, for verifying the account. */
    public static function checkForAccount(User $user): ?CreditReportCheck
    {
        return self::current($user)?->creditReportCheck;
    }

    /** The check on a credit report sent with a KYC update or financing application, if any. */
    public static function checkForUpdate(KycUpdate $update): ?CreditReportCheck
    {
        return KycDocument::whereIn('id', $update->documentIds())
            ->where('document_type', KycDocument::TYPE_CREDIT_REPORT)
            ->with('creditReportCheck')->first()?->creditReportCheck;
    }

    /** The check on the report a request was submitted with (none for requests before PB-69). */
    public static function checkForCampaign(Campaign $campaign): ?CreditReportCheck
    {
        return $campaign->usedCreditReport?->creditReportCheck;
    }

    /**
     * Whether approving needs a note: the report's checks didn't all pass (or are still running,
     * or couldn't run). Nothing is approved automatically either way.
     */
    public static function needsNote(?CreditReportCheck $check): bool
    {
        return $check !== null && $check->status !== CreditReportCheck::STATUS_CLEAR;
    }

    /**
     * The rule for the note on a decision form whose approve value is $approve.
     *
     * @return array<string, list<string>>
     */
    public static function noteRules(?CreditReportCheck $check, string $approve = 'approve'): array
    {
        return ['credit_report_note' => [self::needsNote($check) ? "exclude_unless:decision,{$approve}" : 'exclude', 'required', 'string', 'min:10', 'max:500']];
    }

    /** @return array<string, string> */
    public static function noteMessages(): array
    {
        return [
            'credit_report_note.required' => self::NOTE_REQUIRED,
            'credit_report_note.string' => self::NOTE_REQUIRED,
            'credit_report_note.min' => self::NOTE_TOO_SHORT,
            'credit_report_note.max' => self::NOTE_TOO_LONG,
        ];
    }

    /**
     * Logs an approval given although the report needed manual review: which checks had failed
     * (by name, never their values) and the administrator's note.
     */
    public static function recordOverride(CreditReportCheck $check, Model $approved, User $admin, string $note): void
    {
        AuditLog::record('credit_report.override', $approved, [
            'check_id' => $check->id,
            'status' => $check->status,
            'failed' => array_column($check->failures(), 'key'),
            'note' => $note,
        ], $admin);
    }
}
