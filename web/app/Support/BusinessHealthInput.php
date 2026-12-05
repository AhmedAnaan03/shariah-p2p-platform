<?php

namespace App\Support;

use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\KycDocument;
use App\Services\BusinessHealthCheck;
use Illuminate\Support\Carbon;

/**
 * Gathers what BusinessHealthCheck needs for an SME request (PB-61), kept apart from the check
 * itself so the rules stay pure and testable.
 *
 * PB-62: the figures come from the SME's verified business profile, plus its commitments on
 * this platform (PlatformActivity) and the new request's first monthly payment. snapshot()
 * works all of that out at submission, runs the check, and returns it to be saved in
 * campaign_business_details, so a past assessment never changes: resultFor() reads the saved
 * result. Requests from before PB-62 have no saved result and are worked out as PB-61 did.
 */
final class BusinessHealthInput
{
    /**
     * The check's result for an SME request, or null when the request has no business figures
     * (an individual's request, or an SME request made before PB-61).
     *
     * @return array{passed: int, total: int, checks: list<array<string, mixed>>}|null
     */
    public static function resultFor(Campaign $campaign): ?array
    {
        $campaign->loadMissing('businessDetails');
        if ($campaign->businessDetails?->result !== null) {
            return $campaign->businessDetails->result;
        }

        $input = self::for($campaign);

        return $input === null ? null : self::check()->run($input);
    }

    /**
     * The attributes to save in campaign_business_details for a request being submitted (or
     * still awaiting review when the profile's update is approved): the verified profile's
     * figures, what the platform knows, and the result they give.
     *
     * @return array<string, mixed>
     */
    public static function snapshot(Campaign $campaign, BorrowerProfile $profile): array
    {
        $borrower = $campaign->borrower;
        $statement = self::currentBankStatement($profile);
        $platformCents = PlatformActivity::monthlyCommitmentsCents($borrower);
        $paymentCents = self::firstPaymentCents($campaign);

        $input = [
            'mudarabah' => $campaign->isMudarabah(),
            'monthly_payment' => $paymentCents / 100,
            'monthly_profit' => (float) $profile->monthly_profit,
            'monthly_commitments' => (float) $profile->monthly_business_commitments + $platformCents / 100,
            'years_trading' => (int) $profile->years_operating,
            'revenue_latest' => (float) $profile->revenue_latest_year,
            'revenue_previous' => (float) $profile->revenue_previous_year,
            'sector' => $profile->sector,
            'documents' => [
                ...self::profileDocuments($profile),
                'bank_statement' => $statement !== null,
            ],
        ];

        return [
            ...$profile->businessFigures(),
            'years_trading' => $profile->years_operating,
            'sector' => $profile->sector,
            'platform_monthly_commitments' => Money::fromCents($platformCents),
            'monthly_payment' => Money::fromCents($paymentCents),
            'bank_statement_id' => $statement?->id,
            'result' => self::check()->run($input),
            'assessed_at' => now(),
        ];
    }

    /**
     * PB-61's input for a request with no saved result, worked out from its stored figures.
     *
     * @return array<string, mixed>|null
     */
    public static function for(Campaign $campaign): ?array
    {
        $campaign->loadMissing(['businessDetails', 'bankStatement', 'borrower']);
        $details = $campaign->businessDetails;
        if ($details === null) {
            return null;
        }

        return [
            'mudarabah' => $campaign->isMudarabah(),
            'monthly_payment' => $details->monthly_payment !== null ? (float) $details->monthly_payment : self::firstPaymentCents($campaign) / 100,
            'monthly_profit' => (float) $details->monthly_profit,
            'monthly_commitments' => (float) $details->monthly_business_commitments + (float) ($details->platform_monthly_commitments ?? 0),
            'years_trading' => (int) $details->years_trading,
            'revenue_latest' => (float) $details->revenue_latest_year,
            'revenue_previous' => (float) $details->revenue_previous_year,
            'sector' => $details->sector,
            'documents' => self::documents($campaign),
        ];
    }

    /**
     * The first row of the schedule the contract would get if it were paid out today (PB-34's
     * own arithmetic): an amortised instalment for a conventional request, (cost + markup) ÷
     * tenure for a Murabahah, and the planned capital return for a Mudarabah.
     */
    public static function firstPaymentCents(Campaign $campaign): int
    {
        $first = ScheduleGenerator::forCampaign($campaign, Carbon::now())[0];

        return $first['capital_cents'] + ($first['return_cents'] ?? 0);
    }

    /**
     * The SME's bank statements in force: the current, approved profile document, uploaded
     * within the last quarterly review period. Statements waiting with a KYC update don't
     * count until they are approved.
     */
    public static function currentBankStatement(BorrowerProfile $profile): ?KycDocument
    {
        return $profile->user->kycDocuments()
            ->where('document_type', KycDocument::TYPE_BANK_STATEMENT)
            ->where('status', 'approved')
            ->where('created_at', '>=', now()->subDays((int) config('kyc.bank_statement_max_age_days')))
            ->first();
    }

    /**
     * The bank statements the documents check counted for this request, or null: the one source
     * the request's pages show, so the statements card and the health check always agree.
     *
     * Since PB-62 that is the SME's profile statement (the last 3 months) recorded with the saved
     * result (bank_statement_id); a request with a saved result whose check found none has none.
     * A request from before PB-62 has no saved result: the statements it carried itself count,
     * unless they were rejected.
     */
    public static function bankStatementFor(Campaign $campaign): ?KycDocument
    {
        $campaign->loadMissing('businessDetails');
        $details = $campaign->businessDetails;
        if ($details === null) {
            return null;
        }

        if ($details->result !== null) {
            return $details->bankStatement;
        }

        $campaign->loadMissing('bankStatement');
        $statement = $campaign->bankStatement;

        return $statement !== null && $statement->status !== 'rejected' ? $statement : null;
    }

    private static function check(): BusinessHealthCheck
    {
        return new BusinessHealthCheck(config('business_health'));
    }

    /**
     * @return array{business_registration: bool, financial_statement: bool}
     */
    private static function profileDocuments(BorrowerProfile $profile): array
    {
        $slots = $profile->user->kycDocuments()
            ->whereIn('document_type', ['business_registration', 'financial_statement'])
            ->where('status', '!=', 'rejected')
            ->pluck('document_type')
            ->all();

        return [
            'business_registration' => in_array('business_registration', $slots, true),
            'financial_statement' => in_array('financial_statement', $slots, true),
        ];
    }

    /**
     * PB-61: the documents of a request with no saved result (its own bank statements, read
     * through bankStatementFor so the page shows the same ones).
     *
     * @return array<string, bool>
     */
    private static function documents(Campaign $campaign): array
    {
        $profile = $campaign->borrower->borrowerProfile ?? new BorrowerProfile;
        $profile->setRelation('user', $campaign->borrower);

        return [
            ...self::profileDocuments($profile),
            'bank_statement' => self::bankStatementFor($campaign) !== null,
        ];
    }
}
