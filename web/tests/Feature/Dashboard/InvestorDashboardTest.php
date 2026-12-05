<?php

namespace Tests\Feature\Dashboard;

use App\Models\BusinessReport;
use App\Models\Campaign;
use App\Models\InvestorPayout;
use App\Models\RepaymentSchedule;
use App\Models\RiskScore;
use App\Models\User;
use App\Models\WalletAccount;
use App\Models\WalletTransaction;
use App\Services\BusinessReportService;
use App\Services\PledgeService;
use App\Services\RepaymentService;
use App\Services\SettlementService;
use App\Services\WalletLedger;
use App\Support\Dashboard\InvestorDashboard;
use App\Support\InstalmentSplit;
use App\Support\Money;
use App\Support\PlatformActivity;
use App\Support\RiskWording;
use App\Support\SchedulePresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MakesWallets;
use Tests\TestCase;

/**
 * PB-37: the investor dashboard. Every figure comes from the ledger and PortfolioPositions, so
 * the totals reconcile with the wallet ledger; investors see campaign-level details only; new
 * investors get a next step rather than a page of zeros; Shariah wording holds.
 */
class InvestorDashboardTest extends TestCase
{
    use MakesWallets, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-26 10:00:00');
        Notification::fake();
        Storage::fake('kyc');
    }

    // ---- Access -------------------------------------------------------------------------------------

    /**
     * @return array<string, array{string, string, int}>
     */
    public static function access(): array
    {
        return [
            // ACCOUNTS-1: the investing figures are a section of the Individual's dashboard.
            'TC-3738-D01 investor opens their dashboard' => ['investor', '/individual', 200],
            'TC-3738-D02 an SME is sent to its own portal' => ['sme', '/individual', 302],
            'TC-3738-D03 admin is refused the Individual dashboard' => ['admin', '/individual', 403],
            'TC-3738-D04 investor opens Investments' => ['investor', '/investor/investments', 200],
            'TC-3738-D05 an SME is refused Investments' => ['sme', '/investor/investments', 403],
            'TC-3738-D06 admin is refused Investments' => ['admin', '/investor/investments', 403],
        ];
    }

    #[DataProvider('access')]
    public function test_only_investors_open_the_investor_dashboard_and_investments(string $role, string $url, int $status): void
    {
        $user = $role === 'investor' ? $this->investor() : User::factory()->{$role}()->verified()->create();

        $this->actingAs($user)->get($url)->assertStatus($status);
    }

    public function test_tc_3738_d07_guests_are_sent_to_sign_in(): void
    {
        $this->get('/individual')->assertRedirect('/login');
        $this->get('/investor/investments')->assertRedirect('/login');
    }

    // ---- New users ----------------------------------------------------------------------------------

    public function test_tc_3738_d08_an_investor_who_is_not_verified_gets_the_setup_steps_not_a_dashboard(): void
    {
        $investor = User::factory()->investor()->create();

        $this->actingAs($investor)->get('/individual')
            ->assertInertia(fn (Assert $page) => $page->component('Individual/Portal')->where('dashboard', null)->has('onboarding.steps'));
    }

    public function test_tc_3738_d09_a_verified_investor_with_no_investments_gets_a_next_step(): void
    {
        $investor = $this->investor();

        $this->actingAs($investor)->get('/individual')
            ->assertInertia(fn (Assert $page) => $page
                ->where('dashboard.investing.hasInvestments', false)
                ->where('dashboard.walletBalance', '0.00')
                ->where('dashboard.investing.atWork', '0.00')
                ->where('dashboard.cashFlow', [])
                ->where('dashboard.investing.byContract', []));
    }

    // ---- Figures ------------------------------------------------------------------------------------

    public function test_tc_3738_d10_the_figures_come_from_pledges_payouts_and_the_ledger(): void
    {
        // A MVR 10,000 Murabahah over 3 months with a MVR 1,000 markup, funded 6,000 + 4,000, and
        // the first instalment repaid. Aisha also has MVR 2,000 held in another campaign's escrow.
        [$campaign, [$aisha, $badr]] = $this->paidOutCampaign('murabahah', 10_000, 3, [6_000, 4_000], ['markup_amount' => 1_000]);
        $this->payNextInstalment($campaign);
        app(WalletLedger::class)->topUp($aisha, 2_500_00);
        $this->heldPledge($aisha, $this->liveCampaign(5_000), 2_000_00);

        $first = RepaymentSchedule::where('campaign_id', $campaign->id)->orderBy('instalment_no')->first();
        $weights = [$aisha->id => 6_000_00, $badr->id => 4_000_00];
        $capitalShare = InstalmentSplit::shares(Money::fromDatabase($first->capital_due), $weights)[$aisha->id];
        $returnShare = InstalmentSplit::shares(Money::fromDatabase($first->return_due), $weights)[$aisha->id];

        $stats = InvestorDashboard::for($aisha)['stats'];

        $this->assertSame(Money::fromCents($this->balance($aisha)), $stats['walletBalance']);
        $this->assertSame(Money::fromCents(500_00 + $capitalShare + $returnShare), $stats['walletBalance'], 'MVR 500 left after the second pledge, plus the first payout.');
        $this->assertSame('8000.00', $stats['invested']);
        $this->assertSame('2000.00', $stats['held']);
        $this->assertSame(Money::fromCents(6_000_00 - $capitalShare), $stats['capitalOut']);
        $this->assertSame(Money::fromCents($returnShare), $stats['returnsReceived']);
    }

    public function test_tc_3738_d11_the_totals_reconcile_with_the_wallet_ledger(): void
    {
        // Every kind of movement: a repaid Murabahah, a conventional loan paid off early, a
        // Mudarabah with an approved profit and an approved loss, a refunded pledge, a pledge
        // still in escrow, top-ups and a withdrawal.
        $aisha = $this->investor(topUpCents: 40_000_00);
        $pledge = fn (Campaign $campaign, int $mvr) => app(PledgeService::class)->pledge($aisha, $campaign, $mvr * 100);

        $murabahah = Campaign::factory()->murabahah()->live(now()->addDays(10))->create(['amount_requested' => 10_000, 'tenure_months' => 3, 'markup_amount' => 1_000]);
        $other = $this->investor(topUpCents: 4_000_00);
        app(PledgeService::class)->pledge($other, $murabahah, 4_000_00);
        $pledge($murabahah, 6_000);
        $this->payNextInstalment($murabahah->refresh());

        $conventional = Campaign::factory()->conventional()->live(now()->addDays(10))->create(['amount_requested' => 10_000, 'tenure_months' => 3]);
        $pledge($conventional, 10_000);
        $conventional->refresh();
        app(WalletLedger::class)->topUp($conventional->borrower, 2_000_00);
        $quote = RepaymentService::quote($conventional, RepaymentSchedule::where('campaign_id', $conventional->id)->orderBy('instalment_no')->get());
        app(RepaymentService::class)->payOff($conventional->borrower, $conventional, $quote['total']);

        $mudarabah = Campaign::factory()->mudarabah()->live(now()->addDays(10))->create(['amount_requested' => 10_000, 'tenure_months' => 3]);
        $pledge($mudarabah, 10_000);
        $mudarabah->refresh();
        app(WalletLedger::class)->topUp($mudarabah->borrower, 5_000_00);
        $admin = User::factory()->admin()->create();
        $reports = app(BusinessReportService::class);
        $reports->approve($admin, $this->submitReport($mudarabah, 5_000_00, 3_000_00, 3_333_33));
        $reports->approve($admin, $this->submitReport($mudarabah, 2_000_00, 3_000_00, 0), BusinessReport::CAUSE_BUSINESS);

        $failed = Campaign::factory()->murabahah()->live(now()->addDays(1))->create(['amount_requested' => 50_000]);
        $pledge($failed, 1_000);
        Carbon::setTestNow(now()->addDays(2));
        app(SettlementService::class)->settle($failed->id);

        $held = $this->liveCampaign(20_000, now()->addDays(30));
        $pledge($held, 2_000);
        app(WalletLedger::class)->withdraw($aisha, 500_00);

        $dashboard = InvestorDashboard::for($aisha);
        $stats = $dashboard['stats'];
        $cents = fn (string $money) => Money::toCents($money);
        $ledger = fn (array $types, string $direction) => Money::fromDatabase(WalletTransaction::where('wallet_account_id', WalletAccount::forUser($aisha)->id)
            ->whereIn('type', $types)->where('direction', $direction)->sum('amount'));
        $capitalBack = Money::fromDatabase(InvestorPayout::where('investor_id', $aisha->id)->sum('capital_amount'))
            + Money::fromDatabase(InvestorPayout::where('investor_id', $aisha->id)->sum('loss_restored_amount'));

        $this->assertSame($this->balance($aisha), $cents($stats['walletBalance']), 'Wallet balance is the ledger balance.');
        $this->assertSame(
            $ledger([WalletTransaction::PLEDGE], WalletTransaction::DEBIT) - $ledger([WalletTransaction::PLEDGE_REFUND], WalletTransaction::CREDIT),
            $cents($stats['invested']),
            'Invested is every pledge out of the wallet less the refunds.',
        );
        $this->assertSame(
            $ledger([WalletTransaction::RETURN_PAYOUT, WalletTransaction::MUDARABAH_PAYOUT], WalletTransaction::CREDIT),
            $capitalBack + $cents($stats['returnsReceived']),
            'Capital back plus returns is every payout into the wallet.',
        );
        $this->assertSame(
            $ledger([WalletTransaction::TOP_UP], WalletTransaction::CREDIT) - $ledger([WalletTransaction::WITHDRAWAL], WalletTransaction::DEBIT)
                - $cents($stats['invested']) + $capitalBack + $cents($stats['returnsReceived']),
            $cents($stats['walletBalance']),
            'The balance is what came in, less what is invested, plus what came back.',
        );
        $this->assertSame(Money::fromCents(Money::fromDatabase($held->pledges()->where('investor_id', $aisha->id)->sum('amount'))), $stats['held']);
        $this->assertSame(
            array_intersect_key(PlatformActivity::forInvestor($aisha), array_flip(['totalInvested', 'heldInEscrow', 'capitalOut', 'returnsReceived'])),
            ['totalInvested' => $stats['invested'], 'heldInEscrow' => $stats['held'], 'capitalOut' => $stats['capitalOut'], 'returnsReceived' => $stats['returnsReceived']],
            'Update KYC shows the same figures.',
        );
        $this->assertSame($cents($stats['held']) + $cents($stats['capitalOut']), $cents($dashboard['atWork']));
        $this->assertSame($cents($dashboard['atWork']), array_sum(array_map(fn (array $row) => $cents($row['value']), $dashboard['byContract'])));
        $this->assertSame($cents($dashboard['atWork']), array_sum(array_map(fn (array $row) => $cents($row['value']), $dashboard['byGrade'])));
        $this->assertSame(5, $dashboard['investmentCount']);
        // The scenario really has each kind of movement.
        $this->assertGreaterThan(0, Money::fromDatabase(InvestorPayout::where('investor_id', $aisha->id)->sum('loss_amount')), 'A Mudarabah loss was allocated.');
        $this->assertGreaterThan(0, $ledger([WalletTransaction::PLEDGE_REFUND], WalletTransaction::CREDIT), 'A pledge was refunded.');
        $this->assertSame(Campaign::STATUS_COMPLETED, $conventional->refresh()->status, 'The conventional loan was paid off.');
        $this->assertLedgerReconciles();
    }

    public function test_tc_3738_d12_the_portfolio_is_split_by_contract_and_grade_with_shares(): void
    {
        $aisha = $this->investor(topUpCents: 10_000_00);
        $a = $this->liveCampaign(20_000, contract: 'murabahah');
        RiskScore::factory()->for($a)->grade('A')->create();
        $b = $this->liveCampaign(20_000, contract: 'mudarabah');
        RiskScore::factory()->for($b)->grade('C')->create();
        $c = $this->liveCampaign(20_000, contract: 'murabahah');
        $this->heldPledge($aisha, $a, 3_000_00);
        $this->heldPledge($aisha, $b, 1_000_00);
        $this->heldPledge($aisha, $c, 1_000_00);

        $dashboard = InvestorDashboard::for($aisha);

        $this->assertSame([
            ['key' => 'murabahah', 'label' => 'Murabahah', 'value' => '4000.00', 'percent' => 80.0, 'url' => '/investor/investments?contract=murabahah'],
            ['key' => 'mudarabah', 'label' => 'Mudarabah', 'value' => '1000.00', 'percent' => 20.0, 'url' => '/investor/investments?contract=mudarabah'],
        ], $dashboard['byContract']);
        $this->assertSame(
            [['A', '3000.00', 60.0], ['B', '0.00', 0.0], ['C', '1000.00', 20.0], ['D', '0.00', 0.0], ['E', '0.00', 0.0], [null, '1000.00', 20.0]],
            array_map(fn (array $row) => [$row['grade'], $row['value'], $row['percent']], $dashboard['byGrade']),
            'Every grade A to E, then "Not graded" when anything is.',
        );
    }

    public function test_tc_3738_d13_upcoming_cash_flow_is_the_investors_share_of_each_row_in_the_next_14_days(): void
    {
        // PB-63: the "Upcoming cash flow" widget replaced the PB-37 "Upcoming distributions" list.
        [$murabahah, [$aisha]] = $this->paidOutCampaign('murabahah', 10_000, 3, [6_000, 4_000], ['markup_amount' => 1_000]);
        Carbon::setTestNow(now()->addDays(5));
        $mudarabah = Campaign::factory()->mudarabah()->live(now()->addDays(10))->create(['amount_requested' => 5_000, 'tenure_months' => 3]);
        app(WalletLedger::class)->topUp($aisha, 5_000_00);
        app(PledgeService::class)->pledge($aisha, $mudarabah, 5_000_00);
        $first = RepaymentSchedule::where('campaign_id', $murabahah->id)->orderBy('instalment_no')->first();
        Carbon::setTestNow($first->due_date->copy()->subDays(2)->setTime(10, 0));

        $upcoming = InvestorDashboard::for($aisha)['cashFlow'];
        $scheduleShare = SchedulePresenter::forInvestor($murabahah, $aisha)['rows'][0]['share'];

        $this->assertSame([$murabahah->title, $mudarabah->refresh()->title], array_column($upcoming, 'campaign'));
        $this->assertSame('Instalment 1', $upcoming[0]['title']);
        $this->assertSame($scheduleShare, $upcoming[0]['amount'], 'The same share the campaign page shows.');
        $this->assertSame('Planned capital return 1', $upcoming[1]['title']);
        $this->assertSame(Money::fromCents(Money::fromDatabase(RepaymentSchedule::where('campaign_id', $mudarabah->id)->orderBy('instalment_no')->value('capital_due'))), $upcoming[1]['amount'], 'A Mudarabah share is its planned capital only.');
        foreach ([$upcoming[1]['title'], $upcoming[1]['stateLabel'], $upcoming[1]['note']] as $text) {
            $this->assertSame([], RiskWording::bannedWordsIn($text, RiskWording::MUDARABAH_BANNED), $text);
        }
    }

    public function test_tc_3738_d14_expected_returns_cover_fixed_return_contracts_only(): void
    {
        [$murabahah, [$aisha]] = $this->paidOutCampaign('murabahah', 10_000, 3, [10_000], ['markup_amount' => 900]);
        $this->assertSame('900.00', InvestorDashboard::for($aisha)['stats']['expectedReturns']);
        $this->assertNull(InvestorDashboard::for($aisha)['stats']['mudarabahNote']);

        $this->payNextInstalment($murabahah);
        $this->assertSame('600.00', InvestorDashboard::for($aisha)['stats']['expectedReturns'], 'What is already received is no longer expected.');

        [, [$badr]] = $this->paidOutCampaign('mudarabah', 10_000, 3, [10_000]);
        $stats = InvestorDashboard::for($badr)['stats'];
        $this->assertNull($stats['expectedReturns'], 'A Mudarabah profit is never forecast.');
        $this->assertSame(InvestorDashboard::MUDARABAH_NOTE, $stats['mudarabahNote']);
    }

    public function test_tc_3738_d15_recent_activity_is_the_latest_five_wallet_entries_newest_first(): void
    {
        $aisha = $this->investor();
        foreach ([100, 200, 300, 400, 500, 600] as $mvr) {
            app(WalletLedger::class)->topUp($aisha, $mvr * 100);
        }

        $activity = InvestorDashboard::for($aisha)['activity'];

        $this->assertSame(['600.00', '500.00', '400.00', '300.00', '200.00'], array_column($activity, 'amount'));
    }

    // ---- Privacy and wording ------------------------------------------------------------------------

    public function test_tc_3738_d16_the_dashboard_never_carries_a_borrowers_personal_or_credit_details(): void
    {
        [$campaign, [$aisha]] = $this->paidOutCampaign('murabahah', 10_000, 3, [10_000]);
        $borrower = $campaign->borrower;

        $response = $this->actingAs($aisha)->get('/individual');
        $props = json_encode($response->viewData('page')['props']['dashboard']);

        foreach (['finances', 'creditHistory', 'creditReport', 'monthly_income', 'national_id', 'borrower_id', $borrower->name, $borrower->email] as $private) {
            $this->assertStringNotContainsString($private, $props, "The dashboard must not carry {$private}.");
        }
        $this->assertSame(
            ['id', 'pledgeRefs', 'title', 'contract_type', 'contract_label', 'grade', 'badge_status', 'invested', 'held', 'capitalBack', 'returns', 'losses', 'url'],
            array_keys(InvestorDashboard::for($aisha)['investments'][0]),
            'Only campaign-level details and the investor\'s own figures.',
        );
    }

    public function test_tc_3738_d17_a_shariah_only_investors_dashboard_never_says_interest_or_guaranteed(): void
    {
        [$murabahah, [$aisha]] = $this->paidOutCampaign('murabahah', 10_000, 3, [10_000], ['markup_amount' => 1_000]);
        $aisha->forceFill(['shariah_mode' => true])->save();
        app(WalletLedger::class)->topUp($aisha, 5_000_00);
        $mudarabah = Campaign::factory()->mudarabah()->live(now()->addDays(10))->create(['amount_requested' => 5_000, 'tenure_months' => 3]);
        app(PledgeService::class)->pledge($aisha, $mudarabah, 5_000_00);
        $this->payNextInstalment($murabahah);

        $text = $this->strings(InvestorDashboard::for($aisha));

        $this->assertNotEmpty($text);
        foreach ($text as $string) {
            $this->assertSame([], RiskWording::bannedWordsIn($string, RiskWording::SHARIAH_BANNED), $string);
        }
    }

    // ---- Helpers ------------------------------------------------------------------------------------

    private function payNextInstalment(Campaign $campaign): void
    {
        $row = RepaymentSchedule::where('campaign_id', $campaign->id)->where('status', '!=', 'paid')->orderBy('instalment_no')->first();
        app(WalletLedger::class)->topUp($campaign->borrower, Money::fromDatabase($row->capital_due) + Money::fromDatabase($row->return_due));
        app(RepaymentService::class)->payNext($campaign->borrower, $campaign, $row->id);
    }

    private function submitReport(Campaign $campaign, int $revenue, int $costs, int $capital): BusinessReport
    {
        $schedule = RepaymentSchedule::where('campaign_id', $campaign->id)->where('status', '!=', 'paid')->orderBy('instalment_no')->first();
        Carbon::setTestNow($schedule->due_date->copy()->setTime(10, 0));

        return app(BusinessReportService::class)->submit($campaign->borrower, $campaign, ['revenue' => $revenue, 'costs' => $costs, 'capital_returned' => $capital]);
    }

    /**
     * Every string in the props that a person reads (labels and sentences, not ids or URLs).
     *
     * @param  array<mixed>  $props
     * @return list<string>
     */
    private function strings(array $props): array
    {
        $found = [];
        array_walk_recursive($props, function ($value, $key) use (&$found) {
            if (is_string($value) && ! in_array($key, ['url', 'date', 'created_at', 'contract_type', 'key', 'badge_status', 'state'], true) && ! is_numeric($value)) {
                $found[] = $value;
            }
        });

        return $found;
    }
}
