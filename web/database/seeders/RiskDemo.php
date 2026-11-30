<?php

namespace Database\Seeders;

use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\KycDocument;
use App\Models\RiskScore;
use App\Models\User;
use App\Support\BusinessHealthInput;
use App\Support\RiskFeatures;

/**
 * Demo data for risk scoring and the business health check (PB-24 to PB-26, PB-61).
 *
 * Seeding never calls the risk service (it may not be running, and the seeder runs without
 * model events). After `php artisan migrate:fresh --seed`, run `php artisan risk:rescore --sync`
 * with Flask up and every seeded request gets its grade.
 */
final class RiskDemo
{
    /**
     * Business figures for the seeded SME profiles, in turn, so the health checks differ: a
     * healthy business, one whose profit only just covers the payments, one whose revenue fell
     * and which carries heavy commitments, and a young one. Since PB-62 they are on the
     * business profile, not each request.
     */
    private const PROFILES = [
        ['monthly_profit' => 60_000, 'revenue_latest_year' => 1_900_000, 'revenue_previous_year' => 1_700_000, 'monthly_business_commitments' => 6_000],
        ['monthly_profit' => 9_000, 'revenue_latest_year' => 640_000, 'revenue_previous_year' => 630_000, 'monthly_business_commitments' => 3_500],
        ['monthly_profit' => 14_000, 'revenue_latest_year' => 720_000, 'revenue_previous_year' => 860_000, 'monthly_business_commitments' => 8_000],
        ['monthly_profit' => 22_000, 'revenue_latest_year' => 410_000, 'revenue_previous_year' => 150_000, 'monthly_business_commitments' => 0],
    ];

    /**
     * PB-62: give every SME profile without business figures a set, make every fourth one's
     * bank statements older than a quarter (so the documents check shows both outcomes), then
     * run the health check on every SME request without one, as submission does.
     */
    public static function businessDetails(): void
    {
        $profiles = BorrowerProfile::with('user')->where('borrower_type', 'sme')->whereNull('monthly_profit')->orderBy('id')->get();
        foreach ($profiles->values() as $index => $profile) {
            $profile->update(self::PROFILES[$index % count(self::PROFILES)]);
            if ($index % 4 === 3) {
                KycDocument::where('user_id', $profile->user_id)->where('document_type', KycDocument::TYPE_BANK_STATEMENT)
                    ->whereNull('campaign_id')->update(['created_at' => now()->subDays(120)]);
            }
        }

        $campaigns = Campaign::with('borrower.borrowerProfile')->whereDoesntHave('businessDetails')->orderBy('id')->get()
            ->filter(fn (Campaign $campaign) => $campaign->borrower->borrowerProfile?->isSme());
        foreach ($campaigns as $campaign) {
            self::assess($campaign);
        }
    }

    /**
     * Two requests waiting for an administrator, to show the review page with a score, and the
     * approval waiting for one: an SME's Mudarabah and an individual's education request.
     */
    public static function awaitingReview(User $sme, User $borrower): void
    {
        $wing = Campaign::factory()->mudarabah()->submitted()->for($sme, 'borrower')->create([
            'title' => 'A second wing for the guest house',
            'purpose' => 'growth',
            'description' => 'Four more rooms on the second floor, to take bookings we turn away in the high season from December to April.',
            'business_background' => 'Reef Breeze has run in Fuvahmulah since 2018, with mostly diving guests.',
            'amount_requested' => 450_000,
            'tenure_months' => 36,
            'investor_profit_share_percent' => 55,
        ]);
        $wing->financials->update($sme->borrowerProfile->financialProfile());
        self::assess($wing);

        $course = Campaign::factory()->murabahah()->submitted()->for($borrower, 'borrower')->create([
            'title' => 'Laptop and course fees for an accounting diploma',
            'purpose' => 'education',
            'description' => 'A part-time accounting diploma at a college in Malé, with the laptop it needs, paid back from my salary.',
            'amount_requested' => 36_000,
            'tenure_months' => 24,
            'asset_description' => 'Laptop and the first year of course fees',
            'markup_amount' => 2_880,
        ]);
        $course->financials->update($borrower->borrowerProfile->financialProfile());
    }

    /**
     * Fixed sample scores for every request without one, for the accessibility and screenshot
     * run (ScreenshotSeeder), which has no risk service to call. They are a sample in the
     * shape POST /score returns, not the model's output; the real demo uses risk:rescore.
     */
    public static function sampleScores(): void
    {
        $grades = ['B', 'C', 'D', 'A', 'E'];
        $campaigns = Campaign::with('financials')->whereHas('financials')->whereDoesntHave('riskScores')->orderBy('id')->get();

        foreach ($campaigns->values() as $index => $campaign) {
            $grade = $grades[$index % count($grades)];
            RiskScore::factory()->for($campaign)->grade($grade, ['A' => 0.08, 'B' => 0.12, 'C' => 0.15, 'D' => 0.2, 'E' => 0.3][$grade], flagged: in_array($grade, ['D', 'E'], true))->create([
                'input_features' => RiskFeatures::for($campaign),
                'model_version' => '1.0.0',
            ]);
        }
    }

    /**
     * The health check on the verified business profile, saved with the request (PB-62).
     */
    private static function assess(Campaign $campaign): void
    {
        $campaign->businessDetails()->create(BusinessHealthInput::snapshot($campaign, $campaign->borrower->borrowerProfile));
    }
}
