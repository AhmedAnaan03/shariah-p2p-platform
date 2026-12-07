<?php

namespace App\Support;

use App\Models\KycDocument;
use App\Models\User;
use Carbon\CarbonImmutable;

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
}
