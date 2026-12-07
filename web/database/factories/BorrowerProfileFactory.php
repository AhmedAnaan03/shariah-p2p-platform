<?php

namespace Database\Factories;

use App\Models\BorrowerProfile;
use App\Models\Island;
use App\Models\User;
use App\Support\AccountType;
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
            // The business-loan model's two answers (PB-67).
            'employees' => fake()->numberBetween(0, 30),
            'is_franchise' => false,
        ];
    }

    /**
     * ACCOUNTS-1: the account type follows the profile's type, so an SME profile makes an SME
     * account and an individual profile an Individual one. Only the factory does this; in the
     * app the account type is chosen at registration and the profile follows it.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (BorrowerProfile $profile) {
            $user = $profile->user;
            $type = $profile->borrower_type === 'sme' ? AccountType::SME : AccountType::INDIVIDUAL;
            if ($user->account_type === $type || $user->isAdmin()) {
                return;
            }
            $user->account_type = $type;
            if ($type === AccountType::SME) {
                $user->investing_enabled_at = null;
                $user->borrowing_enabled_at ??= now();
            }
            $user->save();
        });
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
            'employees' => null,
            'is_franchise' => null,
        ]);
    }

    /**
     * PB-67: an SME that registered before the number of employees and the franchise question
     * were asked.
     */
    public function withoutModelAnswers(): static
    {
        return $this->state(fn () => ['employees' => null, 'is_franchise' => null]);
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
