<?php

namespace Tests\Feature\Individual;

use App\Models\AuditLog;
use App\Models\BusinessReport;
use App\Models\Campaign;
use App\Models\InvestorProfile;
use App\Models\RepaymentSchedule;
use App\Models\User;
use App\Services\PledgeService;
use App\Services\WalletLedger;
use App\Support\ActivityHistory;
use App\Support\RiskWording;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MakesWallets;
use Tests\Concerns\ShariahWording;
use Tests\TestCase;

/**
 * ACCOUNTS-2: an Individual's own activity history across both sides (App\Support\ActivityHistory),
 * on the dashboard (the last 10 for All, Investing and Borrowing) and the full history page.
 * Money rows come from the ledger and add up to the wallet balance; status rows come from the
 * records' audit entries, in plain words, and suit the Shariah and Mudarabah wording rules.
 */
class ActivityHistoryTest extends TestCase
{
    use MakesWallets, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-04 10:00:00');
        Notification::fake();
    }

    /**
     * A two-sided Individual who topped up, pledged to someone else's campaign, had their own
     * Murabahah funded and paid out, made its first payment, and withdrew. Each step a minute
     * apart, so the order is certain.
     *
     * @return array{0: User, 1: Campaign, 2: Campaign}
     */
    private function busyUser(): array
    {
        $user = User::factory()->investorAndBorrower()->verified()->create(['name' => 'Ahmed Shiyam']);
        InvestorProfile::factory()->for($user)->create(['risk_acknowledged_at' => now()]);

        app(WalletLedger::class)->topUp($user, 10_000_00);
        Carbon::setTestNow(now()->addMinute());
        $other = $this->liveCampaign(10_000);
        app(PledgeService::class)->pledge($user->fresh(), $other, 2_000_00);
        Carbon::setTestNow(now()->addMinute());
        [$own] = $this->paidOutCampaign('murabahah', 5_000, 3, [5_000], ['borrower_id' => $user->id, 'title' => 'My bakery oven']);
        Carbon::setTestNow(now()->addMinute());
        $row = RepaymentSchedule::where('campaign_id', $own->id)->orderBy('instalment_no')->first();
        $this->actingAs($user)->post("/borrower/campaigns/{$own->id}/repayments", ['schedule_id' => $row->id])->assertSessionHasNoErrors();
        Carbon::setTestNow(now()->addMinute());
        app(WalletLedger::class)->withdraw($user->fresh(), 500_00);

        return [$user->fresh(), $own, $other];
    }

    // ---- Money rows: from the ledger, and they reconcile ------------------------------------------

    public function test_tc_a2_h01_the_money_rows_add_up_to_the_wallet_balance_and_the_ledger_reconciles(): void
    {
        [$user] = $this->busyUser();

        $rows = ActivityHistory::for($user);
        $this->assertSame($this->balance($user), $rows->whereNotNull('cents')->sum('cents'));
        $this->assertLedgerReconciles();
    }

    public function test_tc_a2_h02_each_money_row_is_on_its_side_signed_and_linked_to_its_campaign(): void
    {
        [$user, $own, $other] = $this->busyUser();

        $rows = ActivityHistory::for($user)->whereNotNull('cents')->map(fn (array $row) => [$row['activity'], $row['side'], $row['cents'] > 0 ? 'in' : 'out', $row['url']])->values()->all();

        $this->assertSame([
            ['Withdrawal', 'wallet', 'out', null],
            ['Payment made', 'borrow', 'out', "/borrower/campaigns/{$own->id}"],
            ['Financing paid out to your wallet', 'borrow', 'in', "/borrower/campaigns/{$own->id}"],
            ['Pledge', 'invest', 'out', "/investor/campaigns/{$other->id}"],
            ['Top-up', 'wallet', 'in', null],
        ], $rows);
    }

    public function test_tc_a2_h03_the_filters_show_all_rows_or_only_one_sides_and_top_ups_only_under_all(): void
    {
        [$user] = $this->busyUser();
        $rows = ActivityHistory::for($user);

        $this->assertCount($rows->count(), ActivityHistory::onSide($rows, 'all'));
        $this->assertSame(['invest'], ActivityHistory::onSide($rows, 'invest')->pluck('side')->unique()->values()->all());
        $this->assertSame(['borrow'], ActivityHistory::onSide($rows, 'borrow')->pluck('side')->unique()->values()->all());
        $this->assertNotContains('Top-up', ActivityHistory::onSide($rows, 'invest')->pluck('activity'));
        $this->assertNotContains('Top-up', ActivityHistory::onSide($rows, 'borrow')->pluck('activity'));
    }

    public function test_tc_a2_h04_rows_are_newest_first(): void
    {
        [$user] = $this->busyUser();
        $dates = ActivityHistory::for($user)->pluck('at')->map(fn ($at) => $at->getTimestamp())->all();

        $sorted = $dates;
        rsort($sorted);
        $this->assertSame($sorted, $dates);
    }

    public function test_tc_a2_h05_a_pledge_row_carries_the_pledges_own_status(): void
    {
        $investor = $this->investor(topUpCents: 1_000_00);
        $campaign = $this->liveCampaign(10_000);
        app(PledgeService::class)->pledge($investor, $campaign, 500_00);

        $pledge = ActivityHistory::for($investor)->firstWhere('activity', 'Pledge');
        $this->assertSame(['Held', 'info'], [$pledge['status'], $pledge['tone']]);
    }

    // ---- Status rows: from the records' audit entries, in plain words -----------------------------

    /**
     * [audit action, activity, status]
     *
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function events(): array
    {
        return [
            'TC-A2-H06 submitted' => ['campaign.submitted', 'You submitted a financing request', 'Submitted'],
            'TC-A2-H07 approved' => ['campaign.approved', 'Your financing request was approved', 'Approved'],
            'TC-A2-H08 rejected' => ['campaign.rejected', 'Your financing request was not approved', 'Rejected'],
            'TC-A2-H09 funded' => ['campaign.funded', 'Your financing request was fully funded', 'Funded'],
            'TC-A2-H10 not funded' => ['campaign.not_funded', 'Your financing request closed without full funding', 'Not funded'],
        ];
    }

    #[DataProvider('events')]
    public function test_a_financing_request_event_is_written_for_the_person(string $action, string $activity, string $status): void
    {
        $user = User::factory()->borrower()->verified()->create();
        $campaign = Campaign::factory()->for($user, 'borrower')->create(['title' => 'Delivery van']);
        AuditLog::record($action, $campaign, [], $user);

        $row = ActivityHistory::for($user)->sole();
        $this->assertSame([$activity, $status, 'borrow', 'Delivery van', "/borrower/campaigns/{$campaign->id}", null], [$row['activity'], $row['status'], $row['side'], $row['campaign'], $row['url'], $row['cents']]);
        $this->assertStringNotContainsString($action, json_encode(ActivityHistory::present($row)), 'Never the internal event name.');
    }

    public function test_tc_a2_h11_a_mudarabah_business_report_is_written_for_the_person_without_debt_words(): void
    {
        [$campaign] = $this->paidOutCampaign('mudarabah', 10_000, 3, [10_000]);
        $user = $campaign->borrower;
        $report = BusinessReport::forceCreate([
            'campaign_id' => $campaign->id,
            'repayment_schedule_id' => RepaymentSchedule::where('campaign_id', $campaign->id)->orderBy('instalment_no')->value('id'),
            'submitted_by' => $user->id,
            'revenue' => '5000.00', 'costs' => '3000.00', 'profit' => '2000.00', 'capital_returned' => '0.00',
            'submitted_at' => now(),
        ]);
        AuditLog::record('business_report.submitted', $report, [], $user);
        Carbon::setTestNow(now()->addMinute());
        AuditLog::record('business_report.approved', $report, [], $user);

        $rows = ActivityHistory::for($user)->whereNull('cents')->values();
        // Newest first: the report's two events, then the funding when the campaign settled.
        $this->assertSame(['Your business report was approved', 'You submitted a business report', 'Your financing request was fully funded'], $rows->pluck('activity')->all());
        $mudarabahMoney = ActivityHistory::for($user)->whereNotNull('cents')->pluck('activity')->all();
        foreach ([...$rows->pluck('activity'), ...$mudarabahMoney] as $text) {
            $this->assertSame([], RiskWording::bannedWordsIn($text, RiskWording::MUDARABAH_BANNED), $text);
        }
    }

    public function test_tc_a2_h12_every_activity_and_status_avoids_interest_guaranteed_and_internal_names(): void
    {
        foreach (ActivityHistory::allText() as $text) {
            $this->assertDoesNotMatchRegularExpression(ShariahWording::FORBIDDEN, $text);
            $this->assertDoesNotMatchRegularExpression('/[a-z]+[._][a-z_]+/', $text, "Looks like an internal name: {$text}");
        }
        foreach (ActivityHistory::mudarabahText() as $text) {
            $this->assertSame([], RiskWording::bannedWordsIn($text, RiskWording::MUDARABAH_BANNED), $text);
        }
    }

    // ---- Only your own history -------------------------------------------------------------------

    public function test_tc_a2_h13_someone_elses_ledger_entries_and_events_never_appear(): void
    {
        [$user] = $this->busyUser();
        $stranger = User::factory()->borrower()->verified()->create();
        app(WalletLedger::class)->topUp($stranger, 300_00);
        AuditLog::record('campaign.approved', Campaign::factory()->for($stranger, 'borrower')->create(['title' => 'Not mine']), [], $stranger);

        $this->assertNotContains('Not mine', ActivityHistory::for($user)->pluck('campaign'));
        $this->assertSame(['Top-up', 'Your financing request was approved'], ActivityHistory::for($stranger)->pluck('activity')->sort()->values()->all());
    }

    // ---- The dashboard: the last 10 per filter ---------------------------------------------------

    public function test_tc_a2_h14_the_dashboard_has_the_last_10_rows_for_each_filter(): void
    {
        [$user] = $this->busyUser();
        foreach (range(1, 12) as $i) {
            Carbon::setTestNow(now()->addMinute());
            app(WalletLedger::class)->topUp($user, 100_00);
        }

        $this->actingAs($user)->get('/individual')->assertInertia(fn (Assert $page) => $page
            ->has('dashboard.activity.all', 10)
            ->where('dashboard.activity.all.0.activity', 'Top-up')
            ->where('dashboard.activity.all.0.amount', '100.00')
            ->where('dashboard.activity.invest', fn ($rows) => collect($rows)->pluck('side')->unique()->values()->all() === ['invest'])
            ->where('dashboard.activity.borrow', fn ($rows) => collect($rows)->pluck('side')->unique()->values()->all() === ['borrow'])
            ->where('dashboard.filters', ['all' => 'All', 'invest' => 'Investing', 'borrow' => 'Borrowing']));
    }

    // ---- The full history page -------------------------------------------------------------------

    public function test_tc_a2_h15_the_history_page_is_paginated_newest_first(): void
    {
        [$user] = $this->busyUser();
        foreach (range(1, 15) as $i) {
            Carbon::setTestNow(now()->addMinute());
            app(WalletLedger::class)->topUp($user, 100_00);
        }
        $total = ActivityHistory::for($user)->count();

        $this->actingAs($user)->get('/individual/history')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Individual/History')
            ->has('history.data', 15)
            ->where('history.total', $total)
            ->where('history.last_page', 2)
            ->where('hasAny', true)
            ->where('walletBalance', number_format($this->balance($user) / 100, 2, '.', '')));
        $this->actingAs($user)->get('/individual/history?page=2')->assertInertia(fn (Assert $page) => $page->has('history.data', $total - 15));
    }

    public function test_tc_a2_h16_the_history_page_filters_by_side_and_searches_the_activity_and_campaign(): void
    {
        [$user] = $this->busyUser();

        $this->actingAs($user)->get('/individual/history?side=borrow')->assertInertia(fn (Assert $page) => $page
            ->where('filters.side', 'borrow')
            ->where('history.data', fn ($rows) => collect($rows)->pluck('side')->unique()->values()->all() === ['borrow']));
        $this->actingAs($user)->get('/individual/history?search=bakery')->assertInertia(fn (Assert $page) => $page
            ->where('history.data', fn ($rows) => count($rows) > 0 && collect($rows)->every(fn ($row) => $row['campaign'] === 'My bakery oven')));
        $this->actingAs($user)->get('/individual/history?search=nothing-like-this')->assertInertia(fn (Assert $page) => $page->has('history.data', 0)->where('hasAny', true));
    }

    public function test_tc_a2_h17_an_unknown_side_in_the_url_is_ignored(): void
    {
        [$user] = $this->busyUser();

        $this->actingAs($user)->get('/individual/history?side=everything')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->missing('filters.side')->where('history.total', ActivityHistory::for($user)->count()));
    }

    public function test_tc_a2_h18_someone_with_no_history_sees_the_empty_state_props(): void
    {
        $user = User::factory()->investorAndBorrower()->verified()->create();

        $this->actingAs($user)->get('/individual/history')->assertInertia(fn (Assert $page) => $page->where('hasAny', false)->has('history.data', 0));
    }

    public function test_tc_a2_h19_only_individuals_open_the_history_page_and_guests_sign_in(): void
    {
        $this->get('/individual/history')->assertRedirect('/login');
        $this->actingAs(User::factory()->sme()->verified()->create())->get('/individual/history')->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get('/individual/history')->assertForbidden();
    }
}
