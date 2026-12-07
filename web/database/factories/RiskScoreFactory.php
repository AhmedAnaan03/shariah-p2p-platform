<?php

namespace Database\Factories;

use App\Models\Campaign;
use App\Models\RiskScore;
use App\Support\RiskFeatures;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Default: a scored row for the first applicant of the shared parity fixture, with factors in
 * the shape the Flask service returns (PB-24).
 *
 * @extends Factory<RiskScore>
 */
class RiskScoreFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'campaign_id' => Campaign::factory()->submitted(),
            'status' => RiskScore::STATUS_SCORED,
            'input_features' => RiskFeatures::fromValues([
                'amount_requested' => '120000.00', 'tenure_months' => 36, 'purpose' => 'growth',
                'monthly_income' => '40000.00', 'monthly_debt_repayments' => '6000.00', 'employment_years' => 7,
                'housing' => 'own_with_home_loan', 'open_credit_lines' => 3, 'late_payments_2y' => 1, 'public_records' => 0,
            ]),
            'probability_of_default' => 0.1520,
            'grade' => 'C',
            'flagged' => false,
            'top_factors' => self::factors(),
            'out_of_range' => [],
            'model_version' => '1.0.0',
            'attempts' => 1,
            'scored_at' => now(),
        ];
    }

    public function grade(string $grade, float $probability = 0.15, bool $flagged = false): static
    {
        return $this->state(fn () => ['grade' => $grade, 'probability_of_default' => $probability, 'flagged' => $flagged]);
    }

    /**
     * PB-67: a score from the business-loan model, for an SME request: a retail business
     * trading 6 years with 5 employees, not a franchise, asking MVR 500,000 (PB-66's example).
     */
    public function sme(array $indicative = []): static
    {
        return $this->state(fn () => [
            'model_family' => RiskScore::FAMILY_SME,
            'input_features' => ['sector' => 'retail', 'new_business' => 0, 'amount_usd' => 500_000 / 15.42, 'employees' => 5, 'franchise' => 0],
            'probability_of_default' => 0.2073,
            'grade' => 'D',
            'flagged' => true,
            'top_factors' => self::smeFactors(),
            'out_of_range' => [],
            'indicative' => $indicative,
        ]);
    }

    /**
     * A pooled-sector SME score (fisheries): the sector is not assessed, and the grade is
     * indicative for that reason and, below MVR 123,360, for the amount too.
     */
    public function pooledSector(bool $smallAmount = false): static
    {
        return $this->sme([
            ...($smallAmount ? [['code' => RiskScore::BELOW_TRAINING_RANGE, 'min_amount_mvr' => 123_360]] : []),
            ['code' => RiskScore::SECTOR_NOT_ASSESSED],
        ])->state(fn () => [
            'input_features' => ['sector' => 'fisheries', 'new_business' => 0, 'amount_usd' => ($smallAmount ? 100_000 : 500_000) / 15.42, 'employees' => 5, 'franchise' => 0],
            'probability_of_default' => 0.1354,
            'grade' => 'C',
            'top_factors' => self::smeFactors(pooled: true),
        ]);
    }

    public function pending(): static
    {
        return $this->state(fn () => [
            'status' => RiskScore::STATUS_PENDING, 'probability_of_default' => null, 'grade' => null, 'flagged' => null,
            'top_factors' => null, 'out_of_range' => null, 'model_version' => null, 'attempts' => 0, 'scored_at' => null,
        ]);
    }

    public function failed(): static
    {
        return $this->pending()->state(fn () => [
            'status' => RiskScore::STATUS_FAILED, 'attempts' => 5, 'error_message' => 'Connection refused',
        ]);
    }

    /**
     * Factors as /score returns them, including the two that only ever get their neutral phrase.
     *
     * @return list<array<string, mixed>>
     */
    public static function factors(): array
    {
        return [
            ['feature' => 'purpose_group', 'label' => 'Purpose of financing', 'direction' => 'raises', 'phrase' => 'What the financing is for: business, education or personal use.', 'size' => 0.5365, 'share' => 0.45, 'strength' => 'strong', 'value' => 'business'],
            ['feature' => 'home_ownership', 'label' => 'Housing', 'direction' => 'raises', 'phrase' => 'Whether the borrower rents, owns, owns with a home loan, or lives in family housing.', 'size' => 0.2, 'share' => 0.17, 'strength' => 'moderate', 'value' => 'MORTGAGE'],
            ['feature' => 'pub_rec', 'label' => 'Judgments and written-off debts', 'direction' => 'raises', 'phrase' => 'The borrower has a court judgment, bankruptcy or written-off debt on record.', 'size' => 0.15, 'share' => 0.13, 'strength' => 'moderate', 'value' => 1],
            ['feature' => 'delinq_2yrs', 'label' => 'Late payments, past 2 years', 'direction' => 'raises', 'phrase' => 'The borrower has been 30 or more days late on a repayment in the past two years.', 'size' => 0.1, 'share' => 0.09, 'strength' => 'weak', 'value' => 1],
            ['feature' => 'dti', 'label' => 'Existing repayments', 'direction' => 'lowers', 'phrase' => 'The borrower spends little of their income on existing repayments.', 'size' => 0.08, 'share' => 0.07, 'strength' => 'weak', 'value' => 15.0],
        ];
    }

    /**
     * Factors as POST /score/sme returns them (PB-66's retail example; with `pooled`, a
     * fisheries request whose sector is not assessed).
     *
     * @return list<array<string, mixed>>
     */
    public static function smeFactors(bool $pooled = false): array
    {
        if ($pooled) {
            return [
                ['feature' => 'amount_usd', 'label' => 'Amount requested', 'direction' => 'lowers', 'phrase' => 'The amount requested is large, and larger business financing was repaid more often in the training data.', 'size' => 0.6, 'share' => 0.691, 'strength' => 'strong', 'value' => 6485.0843],
                ['feature' => 'new_business', 'label' => 'New business', 'direction' => 'lowers', 'phrase' => 'The business is established: it has been trading for more than two years.', 'size' => 0.14, 'share' => 0.158, 'strength' => 'moderate', 'value' => 0.0],
                ['feature' => 'employees', 'label' => 'Number of employees', 'direction' => 'raises', 'phrase' => 'The business has few employees, so it has less to fall back on.', 'size' => 0.13, 'share' => 0.15, 'strength' => 'moderate', 'value' => 5.0],
                ['feature' => 'sector', 'label' => 'Business sector', 'direction' => 'not_assessed', 'phrase' => 'Sector not assessed: too few comparable loans in the training data.', 'size' => 0.0, 'share' => 0.0, 'strength' => 'not_assessed', 'value' => 'fisheries'],
            ];
        }

        return [
            ['feature' => 'sector', 'label' => 'Business sector', 'direction' => 'raises', 'phrase' => 'Businesses in this sector repaid less often in the training data.', 'size' => 0.5, 'share' => 0.582, 'strength' => 'strong', 'value' => 'retail'],
            ['feature' => 'employees', 'label' => 'Number of employees', 'direction' => 'raises', 'phrase' => 'The business has few employees, so it has less to fall back on.', 'size' => 0.19, 'share' => 0.22, 'strength' => 'moderate', 'value' => 5.0],
            ['feature' => 'new_business', 'label' => 'New business', 'direction' => 'lowers', 'phrase' => 'The business is established: it has been trading for more than two years.', 'size' => 0.09, 'share' => 0.109, 'strength' => 'weak', 'value' => 0.0],
            ['feature' => 'amount_usd', 'label' => 'Amount requested', 'direction' => 'raises', 'phrase' => 'The amount requested is small, and smaller business financing was repaid less often in the training data.', 'size' => 0.07, 'share' => 0.08, 'strength' => 'weak', 'value' => 32425.4215],
            ['feature' => 'franchise', 'label' => 'Franchise', 'direction' => 'lowers', 'phrase' => 'The business is not part of a franchise.', 'size' => 0.01, 'share' => 0.009, 'strength' => 'weak', 'value' => 0.0],
        ];
    }
}
