<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\CampaignBusinessDetails;
use App\Models\KycDocument;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Submits a borrower's financing request (PB-13) with a snapshot of their financial profile
 * (PB-14, from the profile since PB-58) and optional credit report, all or nothing.
 *
 * An SME request also gets its business figures and bank statements for the health check
 * (PB-61), with years trading and sector copied from the verified profile. And every request
 * gets a pending risk score whose call to Flask is queued for after the commit (PB-25), so
 * the borrower never waits for, or depends on, the risk service.
 */
class CampaignSubmissionService
{
    public function __construct(
        private readonly KycDocumentStore $documents,
        private readonly RiskScorer $scorer,
    ) {}

    /**
     * @param  array<string, mixed>  $data  StoreCampaignRequest::validated()
     */
    public function submit(User $borrower, array $data, ?UploadedFile $creditReport = null, ?UploadedFile $bankStatement = null): Campaign
    {
        // Files are written to disk inside the transaction; if anything after them fails, the
        // rows roll back and this deletes the files, so nothing is left half-saved.
        $stored = [];

        try {
            return DB::transaction(function () use ($borrower, $data, $creditReport, $bankStatement, &$stored) {
                $campaign = new Campaign(Arr::except($data, CampaignBusinessDetails::FORM_FIELDS));
                // Workflow fields are not mass-assignable: set them one by one.
                $campaign->borrower()->associate($borrower);
                $campaign->status = Campaign::STATUS_SUBMITTED;
                $campaign->submitted_at = now();
                $campaign->save();

                // PB-58: a snapshot of the verified financial profile, so this request is scored
                // on what was true when it was made, even if the profile changes later.
                $campaign->financials()->create($borrower->borrowerProfile->financialProfile());

                $profile = $borrower->borrowerProfile;
                if ($profile->isSme()) {
                    // PB-61: the figures from the form, plus years trading and sector as they
                    // stand on the verified profile today.
                    $campaign->businessDetails()->create([
                        ...Arr::only($data, CampaignBusinessDetails::FORM_FIELDS),
                        'years_trading' => $profile->years_operating,
                        'sector' => $profile->sector,
                    ]);
                }

                if ($creditReport !== null) {
                    $stored['credit_report'] = $this->documents->store($borrower, $creditReport, KycDocument::TYPE_CREDIT_REPORT, $campaign);
                }
                if ($bankStatement !== null) {
                    $stored['bank_statement'] = $this->documents->store($borrower, $bankStatement, KycDocument::TYPE_BANK_STATEMENT, $campaign);
                }

                AuditLog::record('campaign.submitted', $campaign, [
                    'contract_type' => $campaign->contract_type,
                    'amount_requested' => $campaign->amount_requested,
                    'tenure_months' => $campaign->tenure_months,
                    'credit_report_id' => ($stored['credit_report'] ?? null)?->id,
                    'bank_statement_id' => ($stored['bank_statement'] ?? null)?->id,
                ], $borrower);

                // PB-25: the pending row is part of the submission; the call to Flask is queued
                // and only runs once this transaction has committed.
                $this->scorer->start($campaign);

                return $campaign;
            });
        } catch (Throwable $e) {
            foreach ($stored as $document) {
                $this->documents->discard($document);
            }

            throw $e;
        }
    }
}
