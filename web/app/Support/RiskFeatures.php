<?php

namespace App\Support;

use App\Models\Campaign;
use App\Models\CampaignBusinessDetails;
use App\Models\CampaignFinancials;
use App\Models\RiskScore;

/**
 * Turns a stored financing request into the risk model's features (PB-14): the
 * "deployable + self-declared history" set from PB-12 (risk-service/ml/dataset.py,
 * FEATURE_SETS['self_declared']), with the same names, order and definitions. PB-22 sends
 * this payload to the scoring service and stores it in risk_scores.input_features.
 *
 * The Python side builds the same features from the same application with
 * ml.dataset.platform_features(). Both are checked against one shared fixture,
 * risk-service/tests/fixtures/feature_parity.json, so the two can't drift apart.
 *
 * No interest rate is used anywhere: repayment_burden is principal per month over income per
 * month, so it means the same for conventional, Murabahah and Mudarabah requests.
 *
 * Tenure: LendingClub's loans are only 36 or 60 months, but our form offers 3 to 60
 * (Campaign::TENURES). Tenures other than 36 and 60 are outside the model's training range.
 * They are still sent as plain numbers, and PB-21 must treat term_months as a numeric feature
 * (not a 36/60 category) so the model can place them; see docs/decisions.md, 18 Nov 2026.
 *
 * PB-67: two model families. An SME's request is scored by the business-loan model (PB-66) on
 * five features about the business (forSme); an individual's stays on the LendingClub model,
 * exactly as before. familyFor() decides which, and for() builds the matching features.
 */
final class RiskFeatures
{
    /**
     * The business-loan model's features, in its order (risk-service ml/sme/dataset.py,
     * FEATURE_SETS['deployable']). Malé or atoll is not one: PB-66 left it out of the model.
     */
    public const SME_NAMES = ['sector', 'new_business', 'amount_usd', 'employees', 'franchise'];

    /**
     * The feature names, in the model's order (ml/dataset.py, FEATURE_SETS['self_declared']).
     */
    public const NAMES = [
        'term_months', 'purpose_group', 'loan_to_income', 'repayment_burden', 'dti',
        'emp_length_years', 'home_ownership', 'open_acc', 'delinq_2yrs', 'pub_rec',
    ];

    /**
     * The only terms in the training data.
     */
    public const TRAINED_TENURES = [36, 60];

    /**
     * Our purposes -> the model's purpose groups (ml/dataset.py, PLATFORM_PURPOSES).
     */
    public const PURPOSE_GROUPS = [
        'start_up' => 'business',
        'growth' => 'business',
        'education' => 'education',
        'personal' => 'personal',
    ];

    /**
     * Our housing options -> LendingClub's home_ownership (ml/dataset.py, PLATFORM_HOUSING).
     */
    public const HOME_OWNERSHIP = [
        'rent' => 'RENT',
        'own' => 'OWN',
        'own_with_home_loan' => 'MORTGAGE',
        'family_home' => 'OTHER',
    ];

    /**
     * Which model scores this request (PB-67): the business-loan model for an SME's request
     * whose business snapshot has the two answers it needs, the LendingClub model otherwise.
     *
     * An SME can't submit a request without the answers (CampaignPolicy), so in practice every
     * SME request is "sme". The one exception is a request submitted before PB-67, whose
     * snapshot has none: if it is rescored before review it stays on the LendingClub model it
     * was scored with, rather than being scored on answers nobody gave.
     */
    public static function familyFor(Campaign $campaign): string
    {
        $campaign->loadMissing('borrower.borrowerProfile');
        // Loaded again if it was looked up before the snapshot was written (on submission).
        if ($campaign->businessDetails === null) {
            $campaign->load('businessDetails');
        }
        $details = $campaign->businessDetails;

        return $campaign->borrower?->borrowerProfile?->isSme() && $details !== null && self::hasModelAnswers($details)
            ? RiskScore::FAMILY_SME
            : RiskScore::FAMILY_INDIVIDUAL;
    }

    public static function hasModelAnswers(CampaignBusinessDetails $details): bool
    {
        return $details->employees !== null && $details->is_franchise !== null;
    }

    /**
     * The features for the request's model family (familyFor).
     *
     * @return array<string, int|float|string>
     */
    public static function for(Campaign $campaign): array
    {
        return self::familyFor($campaign) === RiskScore::FAMILY_SME ? self::forSme($campaign) : self::forIndividual($campaign);
    }

    /**
     * The business-loan model's features for an SME request, from the business snapshot taken
     * at submission (sector, years trading, employees, franchise) and the amount requested.
     *
     * @return array{sector: string, new_business: int, amount_usd: float, employees: int, franchise: int}
     */
    public static function forSme(Campaign $campaign): array
    {
        $details = $campaign->businessDetails;

        return self::smeFromValues([
            'sector' => $details->sector,
            'years_operating' => $details->years_trading,
            'amount_requested' => $campaign->amount_requested,
            'employees' => $details->employees,
            'is_franchise' => $details->is_franchise,
        ]);
    }

    /**
     * The same from plain values, named as the risk service's PLATFORM_FIELDS, so the parity
     * test can feed it the shared fixture (risk-service/tests/fixtures/sme_feature_parity.json).
     *
     * - sector: the platform's own. Which sectors the model pools is the model's business, so
     *   the service does that (a rare sector is scored sector-neutral).
     * - new_business: 1 when trading for two years or less (the SBA's definition), else 0.
     * - amount_usd: MVR at the fixed rate in config/risk.php, read from the file the service
     *   reads (risk-service/ml/sme/platform.json).
     *
     * @param  array<string, mixed>  $request
     * @return array{sector: string, new_business: int, amount_usd: float, employees: int, franchise: int}
     */
    public static function smeFromValues(array $request): array
    {
        return [
            'sector' => (string) $request['sector'],
            'new_business' => (int) $request['years_operating'] <= (int) config('risk.sme.new_business_max_years') ? 1 : 0,
            'amount_usd' => (float) $request['amount_requested'] / (float) config('risk.sme.mvr_per_usd'),
            'employees' => (int) $request['employees'],
            'franchise' => filter_var($request['is_franchise'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0,
        ];
    }

    /**
     * The model's feature names for a family, in its order.
     *
     * @return list<string>
     */
    public static function namesFor(string $family): array
    {
        return $family === RiskScore::FAMILY_SME ? self::SME_NAMES : self::NAMES;
    }

    /**
     * The LendingClub model's features (PB-14), unchanged by PB-67.
     *
     * @return array<string, int|float|string>
     */
    public static function forIndividual(Campaign $campaign): array
    {
        return self::fromValues([
            'amount_requested' => $campaign->amount_requested,
            'tenure_months' => $campaign->tenure_months,
            'purpose' => $campaign->purpose,
            ...$campaign->financials->only([
                'monthly_income', 'monthly_debt_repayments', 'platform_monthly_commitments', 'employment_years', 'housing',
                'open_credit_lines', 'late_payments_2y', 'public_records',
            ]),
        ]);
    }

    /**
     * The same calculation from plain values (the stored column names), so the parity test can
     * feed it the shared fixture without saving anything.
     *
     * @param  array<string, mixed>  $application
     * @return array<string, int|float|string>
     */
    public static function fromValues(array $application): array
    {
        $amount = (float) $application['amount_requested'];
        $tenure = (int) $application['tenure_months'];
        // Borrowers declare monthly income (PB-58); the model was trained on annual income.
        $monthlyIncome = (float) $application['monthly_income'];
        $annualIncome = CampaignFinancials::annualIncome($monthlyIncome);

        return [
            'term_months' => $tenure,
            'purpose_group' => self::PURPOSE_GROUPS[$application['purpose']],
            'loan_to_income' => $amount / $annualIncome,
            'repayment_burden' => ($amount / $tenure) / $monthlyIncome,
            // LendingClub's dti: monthly debt repayments (excluding housing and the new
            // request) as a percentage of monthly income. PB-62: the repayments are what the
            // borrower declares outside this platform plus their commitments on it, worked out
            // from their schedules; never the new request's own payment, which LendingClub's dti
            // left out too (that payment is only in the health check's cover ratio).
            'dti' => self::existingRepayments($application) / $monthlyIncome * 100,
            'emp_length_years' => min((int) $application['employment_years'], CampaignFinancials::MAX_EMPLOYMENT_YEARS),
            'home_ownership' => self::HOME_OWNERSHIP[$application['housing']],
            'open_acc' => (int) $application['open_credit_lines'],
            'delinq_2yrs' => (int) $application['late_payments_2y'],
            'pub_rec' => (int) $application['public_records'],
        ];
    }

    /**
     * Monthly repayments the model counts as existing: outside the platform plus on it.
     *
     * @param  array<string, mixed>  $application
     */
    public static function existingRepayments(array $application): float
    {
        return (float) $application['monthly_debt_repayments'] + (float) ($application['platform_monthly_commitments'] ?? 0);
    }

    /**
     * Whether the request's tenure is one the model never saw in training (anything but 36 or
     * 60 months). Shown to the administrator next to the risk grade later (PB-26).
     */
    public static function tenureOutsideTrainingRange(int $tenureMonths): bool
    {
        return ! in_array($tenureMonths, self::TRAINED_TENURES, true);
    }
}
