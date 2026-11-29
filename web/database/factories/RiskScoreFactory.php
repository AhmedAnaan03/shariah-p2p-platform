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
}
