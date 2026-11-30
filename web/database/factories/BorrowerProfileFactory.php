<?php

namespace Database\Factories;

use App\Models\BorrowerProfile;
use App\Models\Island;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BorrowerProfile>
 */
class BorrowerProfileFactory extends Factory
{
    /**
     * Default: an SME borrower.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->borrower(),
            'borrower_type' => 'sme',
            'phone' => '+960 7'.fake()->numerify('######'),
            'national_id_no' => 'A'.fake()->unique()->numerify('######'),
            'address_house' => 'H. '.fake()->lastName(),
            'address_road' => fake()->randomElement(['Majeedhee Magu', 'Ameenee Magu', 'Orchid Magu', 'Lily Magu']),
            'island_id' => fn () => Island::idFor('Malé City', 'Malé'),
            'postcode' => '2'.fake()->numerify('####'),
            'business_name' => fake()->company(),
            'business_registration_no' => 'SP-'.fake()->numerify('#####'),
            'sector' => fake()->randomElement(['retail', 'fisheries', 'tourism', 'agriculture']),
            'years_operating' => fake()->numberBetween(1, 15),
            // The financial profile (PB-58).
            'monthly_income' => fake()->numberBetween(15, 120) * 1000,
            'monthly_debt_repayments' => fake()->randomElement([0, 2500, 4000, 6000]),
            'employment_years' => fake()->numberBetween(1, 10),
            'housing' => fake()->randomElement(['rent', 'own', 'own_with_home_loan', 'family_home']),
            'open_credit_lines' => fake()->numberBetween(0, 4),
            'late_payments_2y' => 0,
            'public_records' => 0,
            // An SME's business figures (PB-62; on each request in PB-61).
            'monthly_profit' => fake()->numberBetween(10, 80) * 1000,
            'revenue_latest_year' => fake()->numberBetween(4, 20) * 100_000,
            'revenue_previous_year' => fake()->numberBetween(4, 20) * 100_000,
            'monthly_business_commitments' => fake()->randomElement([0, 2000, 5000]),
        ];
    }

    /**
     * PB-62: an SME that hasn't declared its business figures yet.
     */
    public function withoutBusinessFigures(): static
    {
        return $this->state(fn () => array_fill_keys(BorrowerProfile::BUSINESS_FIGURE_FIELDS, null));
    }

    public function individual(): static
    {
        return $this->state(fn () => [
            'borrower_type' => 'individual',
            'business_name' => null,
            'business_registration_no' => null,
            'sector' => null,
            'years_operating' => null,
            'monthly_profit' => null,
            'revenue_latest_year' => null,
            'revenue_previous_year' => null,
            'monthly_business_commitments' => null,
        ]);
    }

    /**
     * A profile whose finance step (PB-58) hasn't been done yet.
     */
    public function withoutFinances(): static
    {
        return $this->state(fn () => array_fill_keys(BorrowerProfile::FINANCIAL_FIELDS, null));
    }

    /**
     * A profile saved in onboarding step 1, before the address step.
     */
    public function withoutAddress(): static
    {
        return $this->state(fn () => [
            'address_house' => null, 'address_road' => null, 'island_id' => null, 'postcode' => null,
        ]);
    }
}
