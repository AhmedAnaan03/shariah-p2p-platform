<?php

namespace App\Support;

use App\Models\Campaign;
use App\Services\BusinessHealthCheck;
use Illuminate\Support\Carbon;

/**
 * Gathers what BusinessHealthCheck needs from a stored SME request (PB-61): the snapshot of its
 * business figures, the first monthly payment its contract would have, and which documents
 * are on file. Kept apart from the check itself so the rules stay pure and testable.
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
        $input = self::for($campaign);

        return $input === null ? null : (new BusinessHealthCheck(config('business_health')))->run($input);
    }

    /**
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
            'monthly_payment' => self::firstPaymentCents($campaign) / 100,
            'monthly_profit' => (float) $details->monthly_profit,
            'monthly_commitments' => (float) $details->monthly_business_commitments,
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
     * @return array<string, bool>
     */
    private static function documents(Campaign $campaign): array
    {
        $slots = $campaign->borrower->kycDocuments()
            ->whereIn('document_type', ['business_registration', 'financial_statement'])
            ->where('status', '!=', 'rejected')
            ->pluck('document_type')
            ->all();

        return [
            'business_registration' => in_array('business_registration', $slots, true),
            'financial_statement' => in_array('financial_statement', $slots, true),
            'bank_statement' => $campaign->bankStatement !== null && $campaign->bankStatement->status !== 'rejected',
        ];
    }
}
