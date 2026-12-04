<?php

namespace Tests\Feature\Individual;

use App\Models\Campaign;
use App\Models\InvestorProfile;
use App\Models\RepaymentSchedule;
use App\Models\User;
use App\Services\PledgeService;
use App\Services\WalletLedger;
use App\Support\CashFlow\CashFlowCalendar;
use App\Support\Dashboard\BorrowerDashboard;
use App\Support\Money;
use App\Support\SchedulePresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MakesWallets;
use Tests\TestCase;

/**
 * ACCOUNTS-2: the Individual dashboard's composition (App\Support\Dashboard\IndividualDashboard):
 * the key figures for the sides that are on, a call-to-action in place of a side that is off,
 * the charts' figures, the cash flow and the activity history.
 */
class IndividualDashboardTest extends TestCase
{
    use MakesWallets, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-04 10:00:00');
        Notification::fake();
    }

    /**
     * [factory state, investing on, borrowing on]
     *
     * @return array<string, array{0: string, 1: bool, 2: bool}>
     */
    public static function sides(): array
    {
        return [
            'TC-A2-D01 both sides on' => ['investorAndBorrower', true, true],
            'TC-A2-D02 investing only' => ['investor', true, false],
            'TC-A2-D03 borrowing only' => ['borrower', false, true],
            'TC-A2-D04 neither side yet' => ['individual', false, false],
        ];
    }

    #[DataProvider('sides')]
    public function test_each_side_that_is_on_has_its_figures_and_a_side_that_is_off_has_its_call_to_action(string $state, bool $invest, bool $borrow): void
    {
        $user = User::factory()->{$state}()->verified()->create();
        if ($invest) {
            InvestorProfile::factory()->for($user)->create(['risk_acknowledged_at' => now()]);
        }

        $this->actingAs($user->fresh())->get('/individual')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Individual/Portal')
            ->where('dashboard.walletBalance', '0.00')
            ->where('dashboard.investing', fn ($investing) => ($investing !== null) === $invest)
            ->where('dashboard.borrowing', fn ($borrowing) => ($borrowing !== null) === $borrow)
            ->where('dashboard.start.invest', fn ($start) => $invest ? $start === null : $start['actionLabel'] === 'Start investing')
            ->where('dashboard.start.borrow', fn ($start) => $borrow ? $start === null : $start['actionLabel'] === 'Apply for financing')
            ->has('dashboard.cashFlow')
            ->has('dashboard.activity.all'));
    }

    public function test_tc_a2_d05_an_account_not_yet_verified_gets_the_setup_steps_and_no_dashboard(): void
    {
        $this->actingAs(User::factory()->individual()->create())->get('/individual')
            ->assertInertia(fn (Assert $page) => $page->where('dashboard', null)->has('onboarding.steps'));
    }

    public function test_tc_a2_d06_the_paid_ring_adds_what_is_paid_and_what_is_left_of_the_financing_being_paid(): void
    {
        $user = User::factory()->borrower()->verified()->create();
        [$campaign] = $this->paidOutCampaign('murabahah', 9_000, 3, [9_000], ['borrower_id' => $user->id]);
        $rows = RepaymentSchedule::where('campaign_id', $campaign->id)->orderBy('instalment_no')->get();
        app(WalletLedger::class)->topUp($user, 20_000_00);
        $this->actingAs($user)->post("/borrower/campaigns/{$campaign->id}/repayments", ['schedule_id' => $rows[0]->id])->assertSessionHasNoErrors();

        $cents = fn (RepaymentSchedule $row) => Money::fromDatabase($row->capital_due) + Money::fromDatabase($row->return_due);
        $paid = $cents($rows[0]);
        $total = $rows->sum($cents);

        $this->actingAs($user)->get('/individual')->assertInertia(fn (Assert $page) => $page
            ->where('dashboard.borrowing.repaid', Money::fromCents($paid))
            ->where('dashboard.borrowing.outstanding', Money::fromCents($total - $paid))
            ->where('dashboard.borrowing.repaidPercent', round($paid / $total * 100, 1))
            ->where('dashboard.borrowing.hasFunded', true)
            ->where('dashboard.borrowing.next.date', $rows[1]->due_date->toDateString()));
    }

    public function test_tc_a2_d07_with_nothing_being_paid_the_ring_has_no_percentage(): void
    {
        $this->actingAs(User::factory()->borrower()->verified()->create())->get('/individual')
            ->assertInertia(fn (Assert $page) => $page->where('dashboard.borrowing.repaidPercent', null)->where('dashboard.borrowing.repaid', '0.00'));
    }

    public function test_tc_a2_d08_the_investing_figures_are_capital_at_work_by_contract_and_grade(): void
    {
        $investor = $this->investor(topUpCents: 5_000_00);
        $campaign = $this->liveCampaign(10_000, contract: 'murabahah');
        app(PledgeService::class)->pledge($investor, $campaign, 1_000_00);

        $this->actingAs($investor)->get('/individual')->assertInertia(fn (Assert $page) => $page
            ->where('dashboard.walletBalance', '4000.00')
            ->where('dashboard.investing.atWork', '1000.00')
            ->where('dashboard.investing.hasInvestments', true)
            ->where('dashboard.investing.byContract.0.key', 'murabahah')
            ->has('dashboard.investing.byGrade'));
    }

    public function test_tc_a2_d09_the_cash_flow_items_carry_a_short_date_for_the_table(): void
    {
        $this->assertSame('5 Dec', CashFlowCalendar::shortDate('2026-12-05'));
        $this->assertSame('28 Nov 2025', CashFlowCalendar::shortDate('2025-11-28'));
        $this->assertSame('3 Jan 2027', CashFlowCalendar::shortDate('2027-01-03'));
    }

    public function test_tc_a2_d10_the_sme_portal_keeps_its_own_dashboard(): void
    {
        $this->actingAs(User::factory()->sme()->verified()->create())->get('/borrower')
            ->assertInertia(fn (Assert $page) => $page->component('Borrower/Portal')->has('dashboard.stats')->missing('dashboard.activity'));
    }

    /**
     * [contract, days past the date (0 = still to come), expected pill state, expected pill label]
     *
     * @return array<string, array{0: string, 1: int, 2: string|null, 3: string|null}>
     */
    public static function nextRowDates(): array
    {
        return [
            'TC-A2-D11 Mudarabah, planned date passed, no report' => ['mudarabah', 3, 'awaiting', SchedulePresenter::AWAITING_LABEL],
            'TC-A2-D12 Murabahah, payment past its date' => ['murabahah', 3, 'overdue', 'Overdue'],
            'TC-A2-D13 Murabahah, still to come (valid)' => ['murabahah', 0, null, null],
        ];
    }

    #[DataProvider('nextRowDates')]
    public function test_a_next_row_past_its_date_carries_the_cash_flow_tables_pill(string $contract, int $daysPast, ?string $state, ?string $label): void
    {
        $user = User::factory()->borrower()->verified()->create();
        [$campaign] = $this->paidOutCampaign($contract, 9_000, 3, [9_000], ['borrower_id' => $user->id]);
        $first = RepaymentSchedule::where('campaign_id', $campaign->id)->orderBy('instalment_no')->first();
        if ($daysPast > 0) {
            $first->forceFill(['due_date' => Carbon::parse(Campaign::today())->subDays($daysPast)->toDateString(), 'status' => $contract === 'mudarabah' ? 'due' : 'late'])->save();
        }

        $response = $this->actingAs($user)->get('/individual');
        $next = $response->viewData('page')['props']['dashboard']['borrowing']['next'];
        $this->assertSame($state === null ? null : ['state' => $state, 'label' => $label], $next['pill']);

        if ($state !== null) {
            // The same words and state as the row in the cash flow table.
            $item = collect(CashFlowCalendar::upcoming($user))->firstWhere('date', $first->fresh()->due_date->toDateString());
            $this->assertSame([$state, $label], [$item['state'], $item['stateLabel']]);
        }
        // The SME dashboard's tile gets the same pill.
        $this->assertSame($next['pill'], BorrowerDashboard::for($user)['stats']['next']['pill']);
    }
}
