<?php

namespace Tests\Feature\Individual;

use App\Models\Campaign;
use App\Models\InvestorProfile;
use App\Models\RepaymentSchedule;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Services\PledgeService;
use App\Services\WalletLedger;
use App\Support\KycReview;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MakesWallets;
use Tests\TestCase;

/**
 * ACCOUNTS-1: the rules for an Individual who both invests and borrows.
 *
 * - No investing in your own financing request: hidden from the marketplace, the investor URL
 *   goes to the request's own page, and the pledge is refused on the server.
 * - No new pledges while an instalment of your own financing is overdue; repayments, top-ups
 *   and withdrawals are never blocked.
 * - The KYC review period is the stricter of the sides switched on.
 * - One wallet per user, and the ledger still reconciles.
 * - Other investors never see the borrower's personal details, even when the borrower invests.
 */
class TwoSidedAccountTest extends TestCase
{
    use MakesWallets, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-04 10:00:00');
        Notification::fake();
    }

    /** A verified Individual with both sides on and money in the wallet. */
    private function bothSides(int $topUpCents = 20_000_00): User
    {
        $user = User::factory()->investorAndBorrower()->verified()->create(['name' => 'Ahmed Shiyam', 'email' => 'shiyam@example.com']);
        InvestorProfile::factory()->for($user)->create(['risk_acknowledged_at' => now()]);
        app(WalletLedger::class)->topUp($user, $topUpCents);

        return $user->fresh();
    }

    // ---- Your own request ----------------------------------------------------------------------

    public function test_tc_a1_s01_your_own_request_is_not_in_your_marketplace(): void
    {
        $user = $this->bothSides();
        $own = Campaign::factory()->live()->for($user, 'borrower')->create(['title' => 'My own request']);
        $other = Campaign::factory()->live()->create(['title' => 'Someone else’s request']);

        $this->actingAs($user)->get('/investor/campaigns')
            ->assertInertia(fn (Assert $page) => $page
                ->where('campaigns.data', fn ($cards) => collect($cards)->pluck('id')->all() === [$other->id]));
        $this->assertSame([$other->id], Campaign::visibleTo($user)->pluck('id')->all());
        $this->assertNotContains($own->id, Campaign::visibleTo($user)->pluck('id')->all());
    }

    public function test_tc_a1_s02_opening_your_own_request_as_an_investor_goes_to_its_own_page(): void
    {
        $user = $this->bothSides();
        $own = Campaign::factory()->live()->for($user, 'borrower')->create();

        $this->actingAs($user)->get("/investor/campaigns/{$own->id}")->assertRedirect("/borrower/campaigns/{$own->id}");
        $this->actingAs($user)->get("/borrower/campaigns/{$own->id}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Borrower/Campaigns/Show'));
    }

    public function test_tc_a1_s03_a_pledge_to_your_own_request_is_refused_on_the_server(): void
    {
        $user = $this->bothSides();
        $own = Campaign::factory()->live()->for($user, 'borrower')->create();

        $answer = Gate::forUser($user)->inspect('pledge', $own);
        $this->assertTrue($answer->denied());
        $this->assertSame(AppServiceProvider::PLEDGE_OWN_REQUEST, $answer->message());

        $this->actingAs($user)->post("/investor/campaigns/{$own->id}/pledges", ['amount' => '1000'])->assertForbidden();
        $this->assertSame(0, $own->pledges()->count());
        $this->assertSame(20_000_00, $this->balance($user), 'Nothing left the wallet.');
    }

    public function test_tc_a1_s04_someone_elses_request_can_still_be_pledged_to(): void
    {
        $user = $this->bothSides();
        Campaign::factory()->live()->for($user, 'borrower')->create();
        $other = $this->liveCampaign(10_000);

        $this->assertTrue(Gate::forUser($user)->allows('pledge', $other));
        $this->actingAs($user)->post("/investor/campaigns/{$other->id}/pledges", ['amount' => '1000'])->assertSessionHasNoErrors();
        $this->assertSame(1, $other->pledges()->where('investor_id', $user->id)->count());
    }

    // ---- Overdue payments on your own financing --------------------------------------------------

    /**
     * A paid-out Murabahah of the user's whose first instalment is overdue (or, with $mudarabah,
     * a Mudarabah whose first planned capital return date has passed).
     */
    private function overdueFinancing(User $user, string $contract = 'murabahah'): Campaign
    {
        [$campaign] = $this->paidOutCampaign($contract, 10_000, 3, [10_000], ['borrower_id' => $user->id]);
        RepaymentSchedule::where('campaign_id', $campaign->id)->orderBy('instalment_no')->first()
            ->forceFill(['due_date' => Carbon::parse(Campaign::today())->subDays(3)->toDateString(), 'status' => 'late'])->save();

        return $campaign;
    }

    public function test_tc_a1_o01_an_overdue_instalment_blocks_new_pledges(): void
    {
        $user = $this->bothSides();
        $this->overdueFinancing($user);
        $other = $this->liveCampaign(10_000);

        $this->assertTrue($user->hasOverdueInstalments());
        $answer = Gate::forUser($user)->inspect('pledge', $other);
        $this->assertSame(AppServiceProvider::PLEDGE_OVERDUE, $answer->message());
        $this->actingAs($user)->post("/investor/campaigns/{$other->id}/pledges", ['amount' => '1000'])->assertForbidden();
        // The marketplace says why.
        $this->actingAs($user)->get('/investor/campaigns')
            ->assertInertia(fn (Assert $page) => $page->where('pledge.allowed', false)->where('pledge.reason', AppServiceProvider::PLEDGE_OVERDUE));
    }

    public function test_tc_a1_o02_repayments_top_ups_and_withdrawals_are_never_blocked_and_paying_unblocks_pledging(): void
    {
        $user = $this->bothSides();
        $campaign = $this->overdueFinancing($user);
        $row = RepaymentSchedule::where('campaign_id', $campaign->id)->orderBy('instalment_no')->first();

        $this->actingAs($user)->post('/individual/wallet/top-up', ['amount' => '500'])->assertSessionHasNoErrors();
        $this->actingAs($user)->post('/individual/wallet/withdraw', ['amount' => '200'])->assertSessionHasNoErrors();
        $this->actingAs($user)->post("/borrower/campaigns/{$campaign->id}/repayments", ['schedule_id' => $row->id])
            ->assertSessionHasNoErrors()->assertSessionMissing('notice');

        $this->assertSame('paid', $row->fresh()->status);
        $this->assertFalse($user->fresh()->hasOverdueInstalments());
        $this->assertTrue(Gate::forUser($user->fresh())->allows('pledge', $this->liveCampaign(10_000)));
        $this->assertLedgerReconciles();
    }

    public function test_tc_a1_o03_an_instalment_due_today_or_later_is_not_overdue(): void
    {
        $user = $this->bothSides();
        [$campaign] = $this->paidOutCampaign('murabahah', 10_000, 3, [10_000], ['borrower_id' => $user->id]);
        RepaymentSchedule::where('campaign_id', $campaign->id)->orderBy('instalment_no')->first()
            ->forceFill(['due_date' => Campaign::today(), 'status' => 'due'])->save();

        $this->assertFalse($user->hasOverdueInstalments());
    }

    public function test_tc_a1_o04_a_mudarabah_capital_return_is_never_overdue(): void
    {
        // PB-35: a Mudarabah's planned capital return is never late, so it blocks nothing.
        $user = $this->bothSides();
        $this->overdueFinancing($user, 'mudarabah');

        $this->assertFalse($user->hasOverdueInstalments());
    }

    public function test_tc_a1_o05_someone_elses_overdue_financing_does_not_block_you(): void
    {
        $user = $this->bothSides();
        $this->overdueFinancing(User::factory()->borrower()->verified()->create());

        $this->assertFalse($user->hasOverdueInstalments());
        $this->assertTrue(Gate::forUser($user)->allows('pledge', $this->liveCampaign(10_000)));
    }

    // ---- The KYC review period -------------------------------------------------------------------

    /**
     * [factory state, period in days]
     *
     * @return array<string, array{0: string, 1: int}>
     */
    public static function periods(): array
    {
        return [
            'TC-A1-K01 investing only' => ['investor', 365],
            'TC-A1-K02 borrowing only' => ['borrower', 90],
            'TC-A1-K03 both sides: the stricter' => ['investorAndBorrower', 90],
            'TC-A1-K04 neither side yet' => ['individual', 365],
            'TC-A1-K05 an SME' => ['sme', 90],
        ];
    }

    #[DataProvider('periods')]
    public function test_the_review_period_is_the_stricter_of_the_sides_switched_on(string $state, int $days): void
    {
        $user = User::factory()->{$state}()->verified()->create();

        $this->assertSame($days, KycReview::periodDays($user));
    }

    public function test_tc_a1_k06_an_admin_has_no_review(): void
    {
        $this->assertFalse(KycReview::applies(User::factory()->admin()->create()));
        $this->assertNull(KycReview::toArray(User::factory()->admin()->create()));
    }

    // ---- One wallet, one ledger, and privacy -----------------------------------------------------

    public function test_tc_a1_l01_a_two_sided_user_invests_borrows_and_repays_from_one_wallet_and_the_ledger_reconciles(): void
    {
        $user = $this->bothSides(10_000_00);

        // Investing: a pledge out of the wallet.
        $other = $this->liveCampaign(10_000);
        app(PledgeService::class)->pledge($user, $other, 2_000_00);
        $this->assertSame(8_000_00, $this->balance($user));

        // Borrowing: their own request funded by someone else and paid out into the same wallet.
        [$own] = $this->paidOutCampaign('murabahah', 5_000, 3, [5_000], ['borrower_id' => $user->id]);
        $this->assertSame(13_000_00, $this->balance($user));

        // Repaying the first instalment from the same wallet.
        $row = RepaymentSchedule::where('campaign_id', $own->id)->orderBy('instalment_no')->first();
        $this->actingAs($user)->post("/borrower/campaigns/{$own->id}/repayments", ['schedule_id' => $row->id])->assertSessionHasNoErrors();
        $due = Money::fromDatabase($row->capital_due) + Money::fromDatabase($row->return_due);
        $this->assertSame(13_000_00 - $due, $this->balance($user));

        // The wallet page shows the held pledge and both kinds of movement.
        $this->actingAs($user)->get('/individual/wallet')
            ->assertInertia(fn (Assert $page) => $page->where('held', '2000.00')->has('transactions.data', 4));
        $this->assertLedgerReconciles();
    }

    public function test_tc_a1_p01_other_investors_never_see_the_borrowers_personal_details_when_the_borrower_also_invests(): void
    {
        $user = $this->bothSides();
        $own = Campaign::factory()->live()->for($user, 'borrower')->create();
        $investor = $this->investor(topUpCents: 1_000_00);

        $response = $this->actingAs($investor)->get("/investor/campaigns/{$own->id}")->assertOk();
        $props = json_encode($response->viewData('page')['props']);

        foreach (['Ahmed Shiyam', 'shiyam@example.com', 'national_id', 'monthly_income', 'risk_acknowledged_at', 'shariah_only'] as $private) {
            $this->assertStringNotContainsString($private, $props, "An investor must not see {$private}.");
        }
    }
}
