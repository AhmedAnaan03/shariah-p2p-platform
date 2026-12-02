<?php

namespace Tests\Feature\Investor;

use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\KycUpdate;
use App\Models\RiskScore;
use App\Models\ShariahRuleVersion;
use App\Models\User;
use App\Services\PledgeService;
use App\Services\ShariahRules;
use App\Services\WalletLedger;
use App\Support\KycReview;
use App\Support\LedgerReconciler;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ScreenshotSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The demo accounts can show PB-16, PB-17 and PB-31 in the browser: more than a page of open
 * campaigns, a Shariah-only investor, and a campaign with a repayment history.
 */
class MarketplaceDemoDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_data_fills_the_marketplace(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(15, Campaign::listed()->count());

        $this->actingAs(User::where('email', 'investor@example.com')->first())->get('/investor/campaigns')
            ->assertInertia(fn (Assert $page) => $page->where('campaigns.total', 15)->where('campaigns.last_page', 2)->where('shariahOnly', false));

        $this->actingAs(User::where('email', 'shariah-investor@example.com')->first())->get('/investor/campaigns')
            ->assertInertia(fn (Assert $page) => $page->where('campaigns.total', 9)->where('shariahOnly', true));

        // PB-32: the demo data follows Shariah rules version 1. No Shariah request is from a
        // prohibited sector, and one prohibited-sector SME has a conventional request.
        $rules = ShariahRuleVersion::current();
        $this->assertSame(1, $rules->version);
        $this->assertCount(0, ShariahRules::affectedRequests($rules->prohibited_sectors));
        $broker = Campaign::listed()->where('title', 'Office fit-out for the insurance brokerage')->firstOrFail();
        $this->assertSame([Campaign::CONTRACT_CONVENTIONAL, 'conventional_finance'], [$broker->contract_type, $broker->borrower->borrowerProfile->sector]);

        $bakery = Campaign::listed()->where('title', 'Bakery deck oven and mixer')->firstOrFail();
        $this->actingAs(User::where('email', 'investor@example.com')->first())->get("/investor/campaigns/{$bakery->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('repaymentHistory.instalmentsDue', 8)
                ->where('repaymentHistory.paidOnTime', 7)
                ->where('repaymentHistory.paidLate', 1));
    }

    public function test_the_demo_wallets_and_the_two_watchable_deadlines(): void
    {
        $this->seed(DatabaseSeeder::class);

        // PB-18: seeded through the ledger, so it reconciles.
        $this->assertSame([], LedgerReconciler::problems());
        $investor = User::where('email', 'investor@example.com')->first();
        $this->assertSame(34_000_00, app(WalletLedger::class)->balanceFor($investor), 'MVR 50,000 less the MVR 1,000 pledge and MVR 15,000 in paid-out campaigns.');
        $this->assertSame(35_000_00, app(WalletLedger::class)->balanceFor(User::where('email', 'shariah-investor@example.com')->first()));

        // PB-20: one campaign to fund by pledging the last MVR 4,000, one that will miss its target.
        $nearly = Campaign::where('title', 'Solar water heaters for the guest house')->sole();
        $short = Campaign::where('title', 'Coconut oil press')->sole();
        $this->assertSame(4_000_00, PledgeService::remainingCents($nearly));
        $this->assertTrue($nearly->funding_deadline->between(now()->addMinutes(9), now()->addMinutes(11)));
        $this->assertTrue($short->funding_deadline->between(now()->addMinutes(4), now()->addMinutes(6)));
        $this->assertSame(50_000_00, PledgeService::remainingCents($short));
        $sme = User::where('email', 'sme@example.com')->first();
        $this->assertTrue($nearly->borrower->is($sme), 'A demo borrower login owns the nearly funded campaign.');
        $this->actingAs($sme)->get("/borrower/campaigns/{$nearly->id}")
            ->assertInertia(fn (Assert $page) => $page->where('funding.raised', 36_000)->where('funding.investors', 3)->where('funding.remaining', '4000.00'));

        // After its deadline the job refunds it, including the demo investor's pledge.
        $this->travel(6)->minutes();
        $this->artisan('campaigns:settle-deadlines')->assertSuccessful();
        $this->assertSame(Campaign::STATUS_FAILED, $short->fresh()->status);
        $this->assertSame(35_000_00, app(WalletLedger::class)->balanceFor($investor), 'The MVR 1,000 came back.');
        $this->assertSame(Campaign::STATUS_LIVE, $nearly->fresh()->status, 'Still open for another few minutes.');
        $this->assertSame([], LedgerReconciler::problems());
    }

    public function test_two_demo_campaigns_are_already_paid_out_with_schedules(): void
    {
        $this->seed(DatabaseSeeder::class);

        $laundry = Campaign::where('title', 'Laundry machines for the guest house')->sole();
        $truck = Campaign::where('title', 'Food truck for Malé evenings')->sole();
        $this->assertSame([Campaign::STATUS_REPAYING, 12], [$laundry->status, $laundry->repaymentSchedules()->count()]);
        $this->assertSame([Campaign::STATUS_REPAYING, 6], [$truck->status, $truck->repaymentSchedules()->count()]);
        $this->assertSame(25_000_00, app(WalletLedger::class)->balanceFor(User::where('email', 'sme@example.com')->first()), 'MVR 5,000 top-up + MVR 20,000 paid out.');
        $this->assertSame(30_000_00, app(WalletLedger::class)->balanceFor(User::where('email', 'borrower@example.com')->first()));

        $this->actingAs(User::where('email', 'investor@example.com')->first())->get("/investor/campaigns/{$truck->id}")
            ->assertInertia(fn (Assert $page) => $page->where('schedule.labels.row', 'Planned capital return')->where('schedule.yourPledged', '10000.00'));
        $this->actingAs(User::where('email', 'sme@example.com')->first())->get("/borrower/campaigns/{$laundry->id}")
            ->assertInertia(fn (Assert $page) => $page->where('schedule.total', '21600.00'));
        $this->assertSame([], LedgerReconciler::problems());
    }

    public function test_the_demo_has_sme_business_figures_and_two_requests_waiting_for_review(): void
    {
        // PB-25, PB-61: nothing is scored at seed time (risk:rescore --sync does that), every SME
        // request has its business figures, and the admin queue has two requests in it.
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(0, RiskScore::count());
        $this->assertSame(
            ['A second wing for the guest house', 'Laptop and course fees for an accounting diploma'],
            Campaign::where('status', Campaign::STATUS_SUBMITTED)->orderBy('id')->pluck('title')->all(),
        );

        $sme = Campaign::with(['borrower.borrowerProfile', 'businessDetails'])->get()
            ->filter(fn (Campaign $campaign) => $campaign->borrower->borrowerProfile?->isSme());
        $this->assertNotEmpty($sme);
        foreach ($sme as $campaign) {
            $this->assertNotNull($campaign->businessDetails, $campaign->title);
            $this->assertSame($campaign->borrower->borrowerProfile->sector, $campaign->businessDetails->sector);
            // PB-62: worked out from the profile and saved with its result.
            $this->assertNotNull($campaign->businessDetails->result, $campaign->title);
        }
        $this->assertNull(Campaign::where('title', 'Laptop and course fees for an accounting diploma')->sole()->businessDetails);
    }

    public function test_the_screenshot_data_has_a_sample_score_for_every_request(): void
    {
        $this->seed(ScreenshotSeeder::class);

        $this->assertSame(0, Campaign::whereHas('financials')->whereDoesntHave('riskScores')->count());
        $this->assertSame(0, RiskScore::where('status', '!=', RiskScore::STATUS_SCORED)->count());
    }

    public function test_the_demo_accounts_have_sensible_kyc_review_dates(): void
    {
        // PB-62: borrower@ is overdue on purpose (with a Mudarabah still being paid), sme@ is due
        // soon, the investors are current, and one update waits in the admin's queue.
        $this->seed(DatabaseSeeder::class);
        $state = fn (string $email) => KycReview::state(User::where('email', $email)->sole());

        $this->assertSame(KycReview::OVERDUE, $state('borrower@example.com'));
        $this->assertTrue(Campaign::where('status', Campaign::STATUS_REPAYING)->whereHas('borrower', fn ($q) => $q->where('email', 'borrower@example.com'))->exists());
        $this->assertSame(KycReview::DUE_SOON, $state('sme@example.com'));
        $this->assertSame(KycReview::CURRENT, $state('investor@example.com'));
        $this->assertSame(KycReview::UNDER_REVIEW, $state('shariah-investor@example.com'));
        $this->assertSame(1, KycUpdate::where('status', KycUpdate::STATUS_PENDING)->count());
        $this->assertSame(0, User::where('status', 'verified')->whereHas('role', fn ($q) => $q->whereIn('name', ['borrower', 'investor']))->whereNull('kyc_reviewed_at')->count());

        // Every SME profile has its business figures, so it can submit requests.
        $this->assertTrue(BorrowerProfile::where('borrower_type', 'sme')->get()->every->hasBusinessFigures());
    }

    public function test_the_screenshot_data_has_a_kyc_update_to_review_and_a_current_sme(): void
    {
        $this->seed(ScreenshotSeeder::class);

        $this->assertSame(1, KycUpdate::where('status', KycUpdate::STATUS_PENDING)->count());
        $faiz = User::where('email', 'verified-borrower@example.com')->sole();
        $this->assertSame(KycReview::CURRENT, KycReview::state($faiz));
        $this->assertTrue($faiz->borrowerProfile->hasBusinessFigures());
    }

    public function test_the_screenshot_data_has_an_sme_in_a_prohibited_sector(): void
    {
        // PB-32: the request form with both Shariah contracts switched off, for the a11y check.
        $this->seed(ScreenshotSeeder::class);

        $cellar = User::where('email', 'prohibited-sector-borrower@example.com')->sole();
        $this->assertTrue($cellar->can('create', Campaign::class));
        $this->assertSame(['murabahah', 'mudarabah'], array_keys(ShariahRuleVersion::current()->unavailableContractsFor($cellar->borrowerProfile)));
    }
}
