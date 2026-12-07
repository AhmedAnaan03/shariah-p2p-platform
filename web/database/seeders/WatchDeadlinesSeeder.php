<?php

namespace Database\Seeders;

use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\User;
use App\Services\CampaignReviewService;
use App\Services\CampaignSubmissionService;
use App\Services\PledgeService;
use Database\Seeders\Demo\Cast;
use Database\Seeders\Demo\Environment;
use Database\Seeders\Demo\Timeline;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * DEMO TOOL, for live demos only (PB-46): two campaigns whose deadlines pass a few minutes after
 * seeding, so both outcomes of the deadline job (PB-20) can be watched. Not part of the default
 * seed, because by a UAT session they would long since have settled. Added by
 * `php artisan demo:reset --watch-deadlines`, after the demo seed:
 *
 *  - "Solar water heaters for the guest house" closes in 10 minutes with MVR 4,000 left: pledge
 *    the rest as investor@example.com and it is funded and paid out at once.
 *  - "Ironing press for the laundry" closes in 5 minutes far short of its target, with MVR 1,000
 *    from investor@example.com: at the deadline every pledge is refunded.
 *
 * Both are submitted, scored and approved through the real services. Approval always gives 30
 * days, so the deadline is then moved to minutes away, like `demo:advance-schedule` moves schedule
 * dates, and the move is audit-logged as a demo action. `composer run dev` runs the deadline job
 * every minute; or run `php artisan campaigns:settle-deadlines` once the deadline has passed.
 */
class WatchDeadlinesSeeder extends Seeder
{
    public function run(): void
    {
        Environment::prepare();
        $cast = new Cast(new Timeline, DatabaseSeeder::DEMO_PASSWORD, serial: 900);
        $pledges = app(PledgeService::class);
        $investor = fn (string $email) => User::where('email', $email)->sole();

        $lodge = $this->business($cast, 'Ibrahim Shareef', ['Sunrise Lodge Thoddoo', 'SP-1150/2019', 'tourism', 7, 21_000, 520_000, 495_000, 1_500, 4, false]);
        $heaters = $this->campaign($lodge, 10, [
            'title' => 'Solar water heaters for the guest house', 'purpose' => 'growth', 'amount_requested' => 40_000, 'tenure_months' => 24,
            'contract_type' => Campaign::CONTRACT_MURABAHAH, 'asset_description' => 'Solar water heaters for 12 rooms', 'markup_amount' => 3_200,
            'description' => 'Solar water heaters for all twelve rooms, so hot water no longer runs on the island’s diesel power.',
            'business_background' => 'Sunrise Lodge has welcomed guests in Thoddoo since 2019.',
        ]);
        foreach (['naail.hameed@example.com' => 14_000, 'shirufa.ali@example.com' => 12_000, 'raufa.saeed@example.com' => 10_000] as $email => $mvr) {
            $pledges->pledge($investor($email), $heaters, $mvr * 100);
        }

        $laundry = $this->business($cast, 'Aishath Shamna', ['Hulhumalé Laundry Express', 'SP-1151/2021', 'other_services', 5, 14_000, 330_000, 310_000, 1_000, 3, false]);
        $press = $this->campaign($laundry, 5, [
            'title' => 'Ironing press for the laundry', 'purpose' => 'growth', 'amount_requested' => 60_000, 'tenure_months' => 18,
            'contract_type' => Campaign::CONTRACT_MUDARABAH, 'investor_profit_share_percent' => 55,
            'description' => 'A flatwork ironing press, so we can take sheets and table linen from guest houses as well as clothes.',
            'business_background' => 'Hulhumalé Laundry Express washes and irons for families and guest houses.',
        ]);
        foreach (['hassan.rasheed@example.com' => 5_000, 'azim.latheef@example.com' => 4_000, 'investor@example.com' => 1_000] as $email => $mvr) {
            $pledges->pledge($investor($email), $press, $mvr * 100);
        }
    }

    /**
     * @param  array{0: string, 1: string, 2: string, 3: int, 4: int, 5: int, 6: int, 7: int, 8: int, 9: bool}  $business
     */
    private function business(Cast $cast, string $name, array $business): User
    {
        $user = $cast->user('borrower', $name, null, 200, 20);
        $cast->borrowerProfile($user, 'maafushi', [45_000, 3_000, 7, 'own', 3, 0], $business);
        $cast->documents($user, 200, 15);

        return $user;
    }

    private function campaign(User $borrower, int $minutes, array $data): Campaign
    {
        $admin = User::where('email', 'admin@example.com')->sole();
        // PB-69: a request needs a credit report generated in the last 90 days.
        DemoData::freshCreditReport($borrower->fresh());
        $campaign = app(CampaignSubmissionService::class)->submit($borrower->fresh(), $data);
        $campaign = app(CampaignReviewService::class)->approve($campaign->fresh(), $admin);

        $deadline = Carbon::now()->addMinutes($minutes);
        AuditLog::record('demo.deadline_moved', $campaign, [
            'from' => $campaign->funding_deadline->toIso8601String(),
            'to' => $deadline->toIso8601String(),
            'note' => 'DEMO TOOL: deadline moved to watch the deadline job.',
        ], $admin);
        $campaign->forceFill(['funding_deadline' => $deadline])->save();

        return $campaign->fresh();
    }
}
