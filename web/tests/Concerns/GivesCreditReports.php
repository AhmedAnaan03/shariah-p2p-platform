<?php

namespace Tests\Concerns;

use App\Models\CreditReportCheck;
use App\Models\KycDocument;
use App\Models\User;

/**
 * PB-69: a borrower with a checked credit report on the profile, for tests that submit financing
 * requests (a request needs one generated within 90 days). The report is a database row only:
 * no file, and nothing is parsed. It replaces any current report in the slot.
 */
trait GivesCreditReports
{
    protected static function giveCreditReport(User $user, ?string $generatedOn = null, string $status = CreditReportCheck::STATUS_CLEAR): KycDocument
    {
        KycDocument::where('user_id', $user->id)->where('document_type', KycDocument::TYPE_CREDIT_REPORT)
            ->whereNull('campaign_id')->whereNull('replaced_at')->whereNull('kyc_update_id')
            ->update(['replaced_at' => now()]);

        $document = KycDocument::factory()->ofType(KycDocument::TYPE_CREDIT_REPORT)->for($user)
            ->create(['original_name' => 'SAMPLE-credit-report.pdf']);
        $document->forceFill(['status' => 'approved', 'reviewed_at' => now()])->save();

        (new CreditReportCheck)->forceFill([
            'kyc_document_id' => $document->id,
            'user_id' => $user->id,
            'status' => $status,
            'attempts' => 1,
            'report_number' => 'W-T'.str_pad((string) $document->id, 9, '0', STR_PAD_LEFT).'/2026',
            'generated_on' => $generatedOn ?? now()->toDateString(),
            'checks' => [],
            'checked_at' => now(),
        ])->save();

        $user->unsetRelations();

        return $document;
    }
}
