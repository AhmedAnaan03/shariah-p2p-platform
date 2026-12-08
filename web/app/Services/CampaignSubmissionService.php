<?php

namespace App\Services;

use App\Exceptions\ShariahViolation;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\ShariahRuleVersion;
use App\Models\User;
use App\Support\BusinessHealthInput;
use App\Support\CreditReports;
use App\Support\Money;
use App\Support\PlatformActivity;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Submits a borrower's financing request (PB-13) with a snapshot of their financial profile
 * (PB-14, from the profile since PB-58), all or nothing. PB-69: it records the credit report on
 * the profile it was submitted with (generated within 90 days), instead of an optional upload.
 *
 * An SME request also gets its business health check (PB-61): since PB-62 worked out from the
 * verified business profile, the platform commitments and the new monthly payment, and saved
 * with its inputs and result, so the assessment never changes afterwards. And every request
 * gets a pending risk score whose call to Flask is queued for after the commit (PB-25), so
 * the borrower never waits for, or depends on, the risk service.
 *
 * PB-32: a Murabahah or Mudarabah request is checked against the Shariah rules in force and
 * keeps the version it was checked against (campaigns.shariah_rule_version_id).
 */
class CampaignSubmissionService
{
    public function __construct(private readonly RiskScorer $scorer) {}

    /**
     * @param  array<string, mixed>  $data  StoreCampaignRequest::validated()
     */
    public function submit(User $borrower, array $data): Campaign
    {
        try {
            return DB::transaction(function () use ($borrower, $data) {
                $campaign = new Campaign($data);

                // PB-69: the profile's credit report, if it was generated within 90 days. The
                // policy checked it for the form; this checks again at the moment of submission.
                $report = CreditReports::forRequest($borrower);
                if ($report['state'] !== CreditReports::USABLE) {
                    throw ValidationException::withMessages(['credit_report' => match ($report['state']) {
                        CreditReports::STALE => CreditReports::staleMessage($report['generated_on']),
                        CreditReports::WAITING => CreditReports::WAITING_MESSAGE,
                        default => CreditReports::UPLOAD_REQUIRED,
                    }]);
                }
                $campaign->usedCreditReport()->associate($report['document']);

                // PB-32: the Shariah rules again, inside the transaction and locked until it
                // commits, so rules saved since the form was validated still apply and can't
                // change half-way. A Shariah request records the version it was checked against.
                $rules = null;
                if ($campaign->isShariah()) {
                    $rules = ShariahRuleVersion::current('shared');
                    // PB-30: the compliance engine's creation check, thrown so it is logged
                    // after this transaction has rolled back.
                    $violation = ShariahCompliance::contractRefusal($borrower, $campaign->contract_type, $rules);
                    if ($violation !== null) {
                        throw $violation;
                    }
                    $campaign->shariahRuleVersion()->associate($rules);
                }

                // Workflow fields are not mass-assignable: set them one by one.
                $campaign->borrower()->associate($borrower);
                $campaign->status = Campaign::STATUS_SUBMITTED;
                $campaign->submitted_at = now();
                $campaign->save();

                // PB-58: a snapshot of the verified financial profile, so this request is scored
                // on what was true when it was made, even if the profile changes later. PB-62:
                // with the borrower's commitments on this platform, worked out from their
                // schedules. A KYC update still waiting for approval is never used: the profile
                // only changes when an administrator approves it.
                $profile = $borrower->borrowerProfile;
                $campaign->financials()->create([
                    ...$profile->financialProfile(),
                    'platform_monthly_commitments' => Money::fromCents(PlatformActivity::monthlyCommitmentsCents($borrower)),
                ]);

                if ($profile->isSme()) {
                    // PB-61 / PB-62: the health check on the verified business profile, saved
                    // with what it used and what it found.
                    $campaign->setRelation('borrower', $borrower);
                    $campaign->businessDetails()->create(BusinessHealthInput::snapshot($campaign, $profile));
                }

                AuditLog::record('campaign.submitted', $campaign, [
                    'contract_type' => $campaign->contract_type,
                    'shariah_rule_version' => $rules?->version,
                    'amount_requested' => $campaign->amount_requested,
                    'tenure_months' => $campaign->tenure_months,
                    'credit_report_id' => $report['document']->id,
                ], $borrower);

                // PB-25: the pending row is part of the submission; the call to Flask is queued
                // and only runs once this transaction has committed.
                $this->scorer->start($campaign);

                return $campaign;
            });
        } catch (ShariahViolation $e) {
            ShariahCompliance::log($e, $borrower);

            throw ValidationException::withMessages(['contract_type' => $e->getMessage()]);
        }
    }
}
