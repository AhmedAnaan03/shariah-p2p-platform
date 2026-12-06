<?php

namespace Database\Factories;

use App\Models\Campaign;
use App\Models\CampaignBusinessDetails;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Default: a healthy business that passes every check against a MVR 120,000 request over 36
 * months (a first instalment of about MVR 3,800), with its bank statements attached separately.
 *
 * @extends Factory<CampaignBusinessDetails>
 */
class CampaignBusinessDetailsFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'campaign_id' => Campaign::factory(),
            'monthly_profit' => 20_000,
            'revenue_latest_year' => 900_000,
            'revenue_previous_year' => 800_000,
            'monthly_business_commitments' => 2_000,
            'years_trading' => 5,
            'sector' => 'retail',
            'employees' => 5,
            'is_franchise' => false,
        ];
    }
}
