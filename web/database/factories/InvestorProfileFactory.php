<?php

namespace Database\Factories;

use App\Models\BorrowerProfile;
use App\Models\InvestorProfile;
use App\Models\Island;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InvestorProfile>
 */
class InvestorProfileFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->investor(),
            'risk_acknowledged_at' => null,
            'shariah_only' => false,
        ];
    }

    /**
     * ACCOUNTS-1: an Individual's identity lives on the borrower profile, so an investor made
     * here gets one (with no finances) unless the test already made it.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (InvestorProfile $profile) {
            if ($profile->user->borrowerProfile()->doesntExist()) {
                BorrowerProfile::factory()->individual()->withoutFinances()->for($profile->user)->create([
                    'phone' => '+960 9'.fake()->numerify('######'),
                    'island_id' => Island::idFor('Malé City', 'Hulhumalé'),
                ]);
            }
        });
    }

    /**
     * The identity saved in onboarding step 1, before the address step.
     */
    public function withoutAddress(): static
    {
        return $this->afterCreating(fn (InvestorProfile $profile) => $profile->user->borrowerProfile->update([
            'address_house' => null, 'address_road' => null, 'island_id' => null, 'postcode' => null,
        ]));
    }

    /**
     * Investing switched on: the risk acknowledgement accepted.
     */
    public function acknowledged(): static
    {
        return $this->state(fn () => ['risk_acknowledged_at' => now()]);
    }
}
