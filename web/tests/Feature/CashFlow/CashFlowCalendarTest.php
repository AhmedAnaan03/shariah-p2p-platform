<?php

namespace Tests\Feature\CashFlow;

use App\Models\BusinessReport;
use App\Models\Campaign;
use App\Models\InvestorPayout;
use App\Models\Repayment;
use App\Models\RepaymentSchedule;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\BusinessReportService;
use App\Services\DemoClock;
use App\Services\PledgeService;
use App\Services\RepaymentService;
use App\Services\SettlementService;
use App\Services\WalletLedger;
use App\Support\CampaignInvestors;
use App\Support\CashFlow\CashFlowCalendar as Calendar;
use App\Support\Dashboard\BorrowerDashboard;
use App\Support\Dashboard\InvestorDashboard;
use App\Support\InstalmentSplit;
use App\Support\Money;
use App\Support\PortfolioPositions;
use App\Support\RiskWording;
use App\Support\SchedulePresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesWallets;
use Tests\Concerns\ShariahWording;
use Tests\TestCase;

/**
 * PB-63: the cash flow calendar's events. Past items come from the ledger, upcoming ones from the
 * schedules; a paid row is never counted twice; overdue rows say so (and a Mudarabah never says
 * overdue); a Mudarabah never shows a profit amount; investors see campaign names only; the
 * totals reconcile with the dashboards and the Investments page.
 */
class CashFlowCalendarTest extends TestCase
{
    use MakesWallets, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-26 10:00:00');
        Notification::fake();
        Storage::fake('kyc');
    }

    // ---- Borrower ------------------------------------------------------------------------------------

    public function test_tc_63_c01_a_payment_due_is_expected_out_for_its_full_amount_if_paid_as_scheduled(): void
    {
        [$campaign] = $this->paidOutCampaign('murabahah', 10_000, 3, [10_000], ['markup_amount' => 900]);
        $row = $this->firstRow($campaign);

        $item = $this->only($this->month($campaign->borrower, $row->due_date), "schedule-{$row->id}");

        $this->assertSame([Calendar::KIND_PAYMENT, Calendar::OUT, Calendar::EXPECTED, 'Expected'], [$item['kind'], $item['direction'], $item['state'], $item['stateLabel']]);
        $this->assertSame(Money::fromCents(Money::fromDatabase($row->capital_due) + Money::fromDatabase($row->return_due)), $item['amount']);
        $this->assertSame('Instalment 1', $item['title']);
        $this->assertSame(Calendar::IF_PAID, $item['note']);
        $this->assertSame("/borrower/campaigns/{$campaign->id}", $item['url']);
        $this->assertTrue($item['counted']);
    }

    public function test_tc_63_c02_the_disbursement_is_actual_money_in_on_the_day_it_was_paid_out(): void
    {
        [$campaign] = $this->paidOutCampaign('murabahah', 10_000, 3, [10_000]);

        $items = $this->kinds(Calendar::forMonth($campaign->borrower, '2026-11')['items'], Calendar::KIND_DISBURSEMENT);

        $this->assertCount(1, $items);
        $this->assertSame(['2026-11-26', Calendar::IN, Calendar::ACTUAL, 'Received', '10000.00'], [$items[0]['date'], $items[0]['direction'], $items[0]['state'], $items[0]['stateLabel'], $items[0]['amount']]);
    }

    public function test_tc_63_c03_a_paid_row_shows_once_as_paid_from_the_ledger_and_no_longer_as_expected(): void
    {
        [$campaign] = $this->paidOutCampaign('murabahah', 10_000, 3, [10_000], ['markup_amount' => 900]);
        $row = $this->firstRow($campaign);
        Carbon::setTestNow($row->due_date->copy()->subDays(2)->setTime(10, 0));
        $this->pay($campaign, $row);

        $items = $this->month($campaign->borrower, $row->due_date);
        $paid = $this->kinds($items, Calendar::KIND_PAYMENT);

        $this->assertCount(1, $paid, 'Not also shown as expected on its due date.');
        $this->assertSame([Calendar::ACTUAL, 'Paid', Calendar::OUT], [$paid[0]['state'], $paid[0]['stateLabel'], $paid[0]['direction']]);
        $this->assertSame(now()->setTimezone(Campaign::LOCAL_TIMEZONE)->toDateString(), $paid[0]['date'], 'On the day it was paid, not its due date.');
        $this->assertSame(Money::fromCents(Money::fromDatabase(Repayment::sum('amount'))), $paid[0]['amount']);
    }

    public function test_tc_63_c04_an_unpaid_row_past_its_date_is_overdue_and_a_demo_clock_move_shows_at_once(): void
    {
        [$campaign] = $this->paidOutCampaign('murabahah', 10_000, 3, [10_000]);
        app(DemoClock::class)->advance($campaign, 3);
        $row = $this->firstRow($campaign);

        $item = $this->only($this->month($campaign->borrower, $row->due_date), "schedule-{$row->id}");

        $this->assertSame([Calendar::OVERDUE, 'Overdue'], [$item['state'], $item['stateLabel']]);
        $this->assertSame('3 days late. '.SchedulePresenter::NO_FEES_NOTE, $item['note']);
        $this->assertSame(now()->setTimezone(Campaign::LOCAL_TIMEZONE)->subDays(3)->toDateString(), $item['date']);
    }

    public function test_tc_63_c05_a_mudarabah_row_is_a_planned_capital_return_with_a_report_marker_and_never_overdue(): void
    {
        [$campaign] = $this->paidOutCampaign('mudarabah', 9_000, 3, [9_000]);
        $row = $this->firstRow($campaign);
        $items = $this->month($campaign->borrower, $row->due_date);

        $capital = $this->only($items, "schedule-{$row->id}");
        $this->assertSame([Calendar::KIND_CAPITAL_RETURN, Calendar::EXPECTED, 'Planned', 'Planned capital return 1'], [$capital['kind'], $capital['state'], $capital['stateLabel'], $capital['title']]);
        $this->assertSame(Money::fromCents(Money::fromDatabase($row->capital_due)), $capital['amount'], 'Capital only: no profit figure.');
        $report = $this->only($items, "report-{$row->id}");
        $this->assertSame([Calendar::MARKER, 'Report opens', false, null], [$report['state'], $report['stateLabel'], $report['counted'], $report['amount']]);

        // Once its date has passed it waits for the business report; it is never "overdue".
        Carbon::setTestNow($row->due_date->copy()->addDays(4)->setTime(10, 0));
        $passed = $this->only($this->month($campaign->borrower, $row->due_date), "schedule-{$row->id}");
        $this->assertSame([Calendar::AWAITING, SchedulePresenter::AWAITING_LABEL], [$passed['state'], $passed['stateLabel']]);
        $this->assertSame([], array_filter($this->month($campaign->borrower, $row->due_date), fn (array $item) => $item['id'] === "report-{$row->id}"), 'The marker is for a period still to open.');
        $this->assertMudarabahWording([$capital, $report, $passed]);
    }

    public function test_tc_63_c06_a_live_request_shows_its_funding_deadline_with_its_target_but_not_in_the_totals(): void
    {
        $borrower = User::factory()->borrower()->verified()->create();
        $campaign = $this->liveCampaign(20_000, Campaign::fundingDeadlineFrom(Carbon::parse('2026-11-20 09:00')));
        $campaign->forceFill(['borrower_id' => $borrower->id])->save();

        $calendar = Calendar::forMonth($borrower, '2026-12');
        $item = $this->only($calendar['items'], "deadline-{$campaign->id}");

        $this->assertSame(['2026-12-20', Calendar::MARKER, Calendar::NONE, '20000.00', false], [$item['date'], $item['state'], $item['direction'], $item['amount'], $item['counted']]);
        $this->assertSame(['0.00', '0.00'], [$calendar['summary']['in'], $calendar['summary']['out']]);
    }

    // ---- Investor ------------------------------------------------------------------------------------

    public function test_tc_63_c07_an_expected_distribution_is_the_investors_share_split_as_the_payouts_will_be(): void
    {
        [$campaign, [$aisha, $badr]] = $this->paidOutCampaign('murabahah', 10_000, 3, [6_000, 4_000], ['markup_amount' => 1_000]);
        $row = $this->firstRow($campaign);
        $weights = CampaignInvestors::weights($campaign);
        $capital = InstalmentSplit::shares(Money::fromDatabase($row->capital_due), $weights);
        $return = InstalmentSplit::shares(Money::fromDatabase($row->return_due), $weights);

        $aishas = $this->only($this->month($aisha, $row->due_date), "share-{$row->id}");
        $badrs = $this->only($this->month($badr, $row->due_date), "share-{$row->id}");

        $this->assertSame([Calendar::KIND_DISTRIBUTION, Calendar::IN, Calendar::EXPECTED, Calendar::IF_PAID], [$aishas['kind'], $aishas['direction'], $aishas['state'], $aishas['note']]);
        $this->assertSame(Money::fromCents($capital[$aisha->id] + $return[$aisha->id]), $aishas['amount']);
        $this->assertSame(Money::fromCents($capital[$badr->id] + $return[$badr->id]), $badrs['amount']);
        $this->assertSame("/investor/campaigns/{$campaign->id}", $aishas['url']);
    }

    public function test_tc_63_c08_a_mudarabah_share_is_planned_capital_only_with_a_note_that_profit_depends_on_the_business(): void
    {
        [$campaign, [$aisha]] = $this->paidOutCampaign('mudarabah', 10_000, 3, [6_000, 4_000]);
        $row = $this->firstRow($campaign);
        $capital = InstalmentSplit::shares(Money::fromDatabase($row->capital_due), CampaignInvestors::weights($campaign))[$aisha->id];

        $item = $this->only($this->month($aisha, $row->due_date), "share-{$row->id}");

        $this->assertSame(Money::fromCents($capital), $item['amount'], 'No profit amount: it isn’t known in advance.');
        $this->assertSame([Calendar::KIND_CAPITAL_RETURN, 'Planned', Calendar::MUDARABAH_INVESTOR_NOTE], [$item['kind'], $item['stateLabel'], $item['note']]);
        $this->assertStringContainsString('Profit depends on the business', $item['note']);
        $this->assertMudarabahWording([$item]);
    }

    public function test_tc_63_c09_a_held_pledge_shows_when_funding_closes_without_counting_in_the_totals(): void
    {
        $aisha = $this->investor(5_000_00);
        $campaign = $this->liveCampaign(20_000, Campaign::fundingDeadlineFrom(Carbon::parse('2026-11-20 09:00')));
        $this->heldPledge($aisha, $campaign, 2_000_00);

        $calendar = Calendar::forMonth($aisha, '2026-12');
        $item = $this->only($calendar['items'], "closes-{$campaign->id}");

        $this->assertSame(['2026-12-20', 'Funding closes', '2000.00', false], [$item['date'], $item['stateLabel'], $item['amount'], $item['counted']]);
        $this->assertSame(Calendar::FUNDING_CLOSE_NOTE, $item['note']);
        $this->assertSame('0.00', $calendar['summary']['in']);
        $this->assertSame([], $this->kinds(Calendar::forMonth($aisha, '2026-11')['items'], Calendar::KIND_REFUND), 'The pledge itself is not a cash flow item.');
    }

    public function test_tc_63_c10_once_funded_the_pledge_shows_as_released_to_the_business_on_the_payout_day(): void
    {
        [$campaign, [$aisha]] = $this->paidOutCampaign('murabahah', 10_000, 3, [6_000, 4_000]);

        $item = $this->only(Calendar::forMonth($aisha, '2026-11')['items'], "released-{$campaign->id}");

        $this->assertSame(['2026-11-26', 'Funding closed', 'Released to the business', '6000.00', false], [$item['date'], $item['title'], $item['stateLabel'], $item['amount'], $item['counted']]);
    }

    public function test_tc_63_c11_a_refund_from_a_campaign_that_did_not_fund_is_actual_money_in(): void
    {
        $aisha = $this->investor(5_000_00);
        $failed = $this->liveCampaign(50_000, now()->addDay(), 'murabahah');
        app(PledgeService::class)->pledge($aisha, $failed, 1_000_00);
        Carbon::setTestNow(now()->addDays(2));
        app(SettlementService::class)->settle($failed->id);

        $refunds = $this->kinds(Calendar::forMonth($aisha, '2026-11')['items'], Calendar::KIND_REFUND);

        $this->assertCount(1, $refunds);
        $this->assertSame([Calendar::IN, Calendar::ACTUAL, 'Refunded', '1000.00', '2026-11-28'], [$refunds[0]['direction'], $refunds[0]['state'], $refunds[0]['stateLabel'], $refunds[0]['amount'], $refunds[0]['date']]);
    }

    public function test_tc_63_c12_a_distribution_received_comes_from_the_ledger(): void
    {
        [$campaign, [$aisha]] = $this->paidOutCampaign('murabahah', 10_000, 3, [6_000, 4_000], ['markup_amount' => 1_000]);
        $row = $this->firstRow($campaign);
        Carbon::setTestNow($row->due_date->copy()->setTime(10, 0));
        $this->pay($campaign, $row);

        $received = $this->kinds($this->month($aisha, $row->due_date), Calendar::KIND_DISTRIBUTION);
        $payout = InvestorPayout::where('investor_id', $aisha->id)->first();

        $this->assertCount(1, $received, 'Shown once, as received, not also as expected.');
        $this->assertSame([Calendar::ACTUAL, 'Received'], [$received[0]['state'], $received[0]['stateLabel']]);
        $this->assertSame(Money::fromCents(Money::fromDatabase($payout->capital_amount) + Money::fromDatabase($payout->return_amount)), $received[0]['amount']);
    }

    // ---- KYC, filters and the month -----------------------------------------------------------------

    public function test_tc_63_c13_the_kyc_review_is_a_marker_that_can_be_hidden(): void
    {
        $aisha = $this->investor();
        $aisha->forceFill(['kyc_reviewed_at' => Carbon::parse('2025-12-10 09:00')])->save();

        $shown = Calendar::forMonth($aisha, '2026-12');
        $kyc = $this->only($shown['items'], 'kyc');
        $hidden = Calendar::forMonth($aisha, '2026-12', ['kyc' => 'hide']);

        $this->assertSame(['2026-12-10', Calendar::MARKER, 'Review date', '/investor/kyc', false], [$kyc['date'], $kyc['state'], $kyc['stateLabel'], $kyc['url'], $kyc['counted']]);
        $this->assertSame(1, $shown['summary']['count']);
        $this->assertSame([], $hidden['items']);
        $this->assertSame(0, $hidden['summary']['count']);
    }

    public function test_tc_63_c14_in_and_out_filter_the_items_but_not_the_month_totals(): void
    {
        [$campaign] = $this->paidOutCampaign('murabahah', 10_000, 3, [10_000]);
        $borrower = $campaign->borrower;
        $borrower->forceFill(['status' => 'verified', 'kyc_reviewed_at' => Carbon::parse('2026-08-28 09:00')])->save(); // due 26 Nov

        $all = Calendar::forMonth($borrower, '2026-11');
        $in = Calendar::forMonth($borrower, '2026-11', ['direction' => 'in']);
        $out = Calendar::forMonth($borrower, '2026-11', ['direction' => 'out']);

        $this->assertSame([Calendar::KIND_DISBURSEMENT, Calendar::KIND_KYC], array_column($all['items'], 'kind'));
        $this->assertSame([Calendar::KIND_DISBURSEMENT, Calendar::KIND_KYC], array_column($in['items'], 'kind'), 'The KYC marker has its own switch.');
        $this->assertSame([Calendar::KIND_KYC], array_column($out['items'], 'kind'));
        $this->assertSame($all['summary'], $out['summary'], 'The totals cover the whole month.');
        $this->assertSame(['10000.00', '0.00', 2], [$all['summary']['in'], $all['summary']['out'], $all['summary']['count']]);
    }

    /**
     * @return array<string, array{string|null, string}>
     */
    public static function months(): array
    {
        return [
            'TC-63-C15a no month (blank): the current month' => [null, '2026-11'],
            'TC-63-C15b a valid month' => ['2027-02', '2027-02'],
            'TC-63-C15c month 13 (invalid): the current month' => ['2026-13', '2026-11'],
            'TC-63-C15d not a date (invalid): the current month' => ['december', '2026-11'],
            'TC-63-C15e year out of range (invalid): the current month' => ['1999-12', '2026-11'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('months')]
    public function test_the_month_comes_from_the_url_or_falls_back_to_the_current_month(?string $month, string $expected): void
    {
        $calendar = Calendar::forMonth($this->investor(), $month);

        $this->assertSame($expected, $calendar['month']);
        $this->assertSame('2026-11', $calendar['current']);
        $this->assertSame('2026-11-26', $calendar['today']);
    }

    public function test_tc_63_c16_a_payment_late_in_the_evening_utc_falls_on_its_maldives_day(): void
    {
        // 20:30 UTC on 30 November is 01:30 on 1 December in the Maldives (UTC+5).
        Carbon::setTestNow('2026-11-30 20:30:00');
        [$campaign] = $this->paidOutCampaign('murabahah', 10_000, 3, [10_000]);

        $this->assertSame([], $this->kinds(Calendar::forMonth($campaign->borrower, '2026-11')['items'], Calendar::KIND_DISBURSEMENT));
        $this->assertSame('2026-12-01', $this->kinds(Calendar::forMonth($campaign->borrower, '2026-12')['items'], Calendar::KIND_DISBURSEMENT)[0]['date']);
    }

    // ---- Privacy and wording ------------------------------------------------------------------------

    public function test_tc_63_c17_investors_see_the_campaign_name_and_never_the_borrower(): void
    {
        [$campaign, [$aisha]] = $this->paidOutCampaign('murabahah', 10_000, 3, [6_000, 4_000]);
        $borrower = $campaign->borrower;
        $borrower->forceFill(['name' => 'Hawwa Zubair Distinctive'])->save();
        $row = $this->firstRow($campaign);
        Carbon::setTestNow($row->due_date->copy()->setTime(10, 0));
        $this->pay($campaign, $row);

        $json = json_encode([Calendar::forMonth($aisha, '2026-11'), Calendar::forMonth($aisha, $row->due_date->format('Y-m')), Calendar::upcoming($aisha)]);

        $this->assertStringContainsString(json_encode($campaign->title), $json);
        foreach ([$borrower->name, $borrower->email, '/borrower/'] as $private) {
            $this->assertStringNotContainsString($private, $json);
        }
    }

    public function test_tc_63_c18_no_text_says_interest_or_guaranteed_and_mudarabah_text_never_reads_as_a_debt(): void
    {
        [$murabahah, [$aisha]] = $this->paidOutCampaign('murabahah', 10_000, 3, [10_000]);
        [$mudarabah] = $this->paidOutCampaign('mudarabah', 10_000, 3, [10_000]);
        app(DemoClock::class)->advance($murabahah, 2);
        app(DemoClock::class)->advance($mudarabah, 2);

        foreach ([$murabahah->borrower, $mudarabah->borrower, $aisha] as $user) {
            foreach (['2026-11', '2026-12', '2027-01', '2027-02'] as $month) {
                $items = Calendar::forMonth($user, $month)['items'];
                foreach ($items as $item) {
                    foreach ($this->text($item) as $text) {
                        $this->assertSame([], RiskWording::bannedWordsIn($text, RiskWording::SHARIAH_BANNED), $text);
                    }
                }
                $this->assertMudarabahWording(array_filter($items, fn (array $item) => $item['contract_type'] === Campaign::CONTRACT_MUDARABAH));
            }
        }
    }

    // ---- The dashboard widget -----------------------------------------------------------------------

    public function test_tc_63_c19_the_widget_puts_overdue_first_then_the_next_14_days_at_most_5(): void
    {
        [$late] = $this->paidOutCampaign('murabahah', 10_000, 6, [10_000]);
        $borrower = $late->borrower;
        app(DemoClock::class)->advance($late, 5);
        $soon = [];
        foreach ([3, 6, 9, 12] as $i => $days) {
            [$campaign] = $this->paidOutCampaign('murabahah', 10_000, 3, [10_000]);
            $campaign->forceFill(['borrower_id' => $borrower->id])->save();
            $first = $this->firstRow($campaign);
            RepaymentSchedule::whereKey($first->id)->update(['due_date' => now()->setTimezone(Campaign::LOCAL_TIMEZONE)->addDays($days)->toDateString()]);
            $soon[] = $first->id;
        }
        $lateRow = $this->firstRow($late);

        $widget = Calendar::upcoming($borrower);

        $this->assertCount(Calendar::UPCOMING_LIMIT, $widget);
        $this->assertSame(["schedule-{$lateRow->id}", ...array_map(fn (int $id) => "schedule-{$id}", $soon)], array_column($widget, 'id'));
        $this->assertSame('Overdue', $widget[0]['stateLabel']);
        $this->assertSame([], array_filter($widget, fn (array $item) => $item['state'] === Calendar::ACTUAL), 'Nothing that already happened.');
    }

    public function test_tc_63_c20_the_widget_is_empty_when_nothing_is_overdue_or_in_the_next_14_days(): void
    {
        $this->paidOutCampaign('murabahah', 10_000, 3, [10_000]); // first row is a month away

        $this->assertSame([], Calendar::upcoming(Campaign::first()->borrower));
        $this->assertSame([], Calendar::upcoming($this->investor()));
    }

    public function test_tc_63_c21_a_mudarabah_awaiting_its_report_comes_first_in_the_widget_with_its_own_words(): void
    {
        [$campaign] = $this->paidOutCampaign('mudarabah', 9_000, 3, [9_000]);
        app(DemoClock::class)->advance($campaign, 2);

        $widget = Calendar::upcoming($campaign->borrower);

        $this->assertSame([Calendar::AWAITING, SchedulePresenter::AWAITING_LABEL], [$widget[0]['state'], $widget[0]['stateLabel']]);
        $this->assertMudarabahWording($widget);
    }

    // ---- Reconciliation -----------------------------------------------------------------------------

    public function test_tc_63_c22_investor_totals_reconcile_with_the_dashboard_and_the_investments_page(): void
    {
        [$murabahah, [$aisha]] = $this->paidOutCampaign('murabahah', 10_000, 3, [6_000, 4_000], ['markup_amount' => 1_000]);
        $mudarabah = Campaign::factory()->mudarabah()->live(now()->addDays(10))->create(['amount_requested' => 10_000, 'tenure_months' => 3]);
        app(WalletLedger::class)->topUp($aisha, 10_000_00);
        app(PledgeService::class)->pledge($aisha, $mudarabah, 10_000_00);
        $this->pay($murabahah, $this->firstRow($murabahah));
        app(WalletLedger::class)->topUp($mudarabah->refresh()->borrower, 5_000_00);
        $schedule = $this->firstRow($mudarabah);
        Carbon::setTestNow($schedule->due_date->copy()->setTime(10, 0));
        $report = app(BusinessReportService::class)->submit($mudarabah->borrower, $mudarabah, ['revenue' => 5_000_00, 'costs' => 3_000_00, 'capital_returned' => 3_333_33]);
        app(BusinessReportService::class)->approve(User::factory()->admin()->create(), $report);

        $all = Calendar::events($aisha, '2026-01-01', '2028-12-31');
        $received = array_sum(array_map(fn (array $item) => $item['state'] === Calendar::ACTUAL && $item['kind'] === Calendar::KIND_DISTRIBUTION ? $item['cents'] : 0, $all));
        $expectedReturns = array_sum(array_map(fn (array $item) => in_array($item['state'], Calendar::EXPECTED_STATES, true) ? $item['returnCents'] : 0, $all));
        $totals = PortfolioPositions::totals(PortfolioPositions::for($aisha));
        $dashboard = InvestorDashboard::for($aisha);

        $this->assertSame($totals['capitalBackCents'] + $totals['returnsCents'], $received, 'Received = capital back + returns, as on the Investments page.');
        $this->assertSame(Money::toCents($dashboard['stats']['returnsReceived']) + $totals['capitalBackCents'], $received, 'The dashboard’s returns received plus capital back.');
        $this->assertSame(Money::toCents($dashboard['stats']['expectedReturns']), $expectedReturns, 'Expected returns = the dashboard’s figure.');
        $this->assertSame(
            Money::fromDatabase(WalletTransaction::whereIn('type', [WalletTransaction::RETURN_PAYOUT, WalletTransaction::MUDARABAH_PAYOUT])->whereHas('walletAccount', fn ($q) => $q->where('user_id', $aisha->id))->sum('amount')),
            $received,
            'And with the ledger itself.',
        );
    }

    public function test_tc_63_c23_borrower_totals_reconcile_with_the_dashboard_and_the_ledger(): void
    {
        [$campaign] = $this->paidOutCampaign('murabahah', 10_000, 3, [10_000], ['markup_amount' => 900]);
        $rows = RepaymentSchedule::where('campaign_id', $campaign->id)->orderBy('instalment_no')->get();
        $this->pay($campaign, $rows[0]);
        Carbon::setTestNow($rows[1]->due_date->copy()->subDays(3)->setTime(10, 0));

        $borrower = $campaign->borrower;
        $next = BorrowerDashboard::for($borrower)['stats']['next'];
        $widget = Calendar::upcoming($borrower);
        $all = Calendar::events($borrower, '2026-01-01', '2028-12-31');
        $paid = array_sum(array_map(fn (array $item) => $item['state'] === Calendar::ACTUAL && $item['direction'] === Calendar::OUT ? $item['cents'] : 0, $all));
        $expected = array_sum(array_map(fn (array $item) => in_array($item['state'], Calendar::EXPECTED_STATES, true) ? $item['cents'] : 0, $all));

        $this->assertSame([$next['date'], $next['amount']], [$widget[0]['date'], $widget[0]['amount']], 'The widget’s first item is the dashboard’s next payment.');
        $this->assertSame(Money::fromDatabase(Repayment::sum('amount')), $paid);
        $this->assertSame(
            $rows->slice(1)->sum(fn (RepaymentSchedule $row) => Money::fromDatabase($row->capital_due) + Money::fromDatabase($row->return_due)),
            $expected,
            'Every unpaid row exactly once.',
        );
    }

    // ---- Helpers ------------------------------------------------------------------------------------

    private function firstRow(Campaign $campaign): RepaymentSchedule
    {
        return RepaymentSchedule::where('campaign_id', $campaign->id)->where('status', '!=', 'paid')->orderBy('instalment_no')->firstOrFail();
    }

    private function pay(Campaign $campaign, RepaymentSchedule $row): void
    {
        app(WalletLedger::class)->topUp($campaign->borrower, Money::fromDatabase($row->capital_due) + Money::fromDatabase($row->return_due));
        app(RepaymentService::class)->payNext($campaign->borrower, $campaign, $row->id);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function month(User $user, \DateTimeInterface $date): array
    {
        return Calendar::forMonth($user, $date->format('Y-m'))['items'];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    private function only(array $items, string $id): array
    {
        $found = array_values(array_filter($items, fn (array $item) => $item['id'] === $id));
        $this->assertCount(1, $found, "One item {$id}");

        return $found[0];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function kinds(array $items, string $kind): array
    {
        return array_values(array_filter($items, fn (array $item) => $item['kind'] === $kind));
    }

    /**
     * The words a person reads on an item.
     *
     * @param  array<string, mixed>  $item
     * @return list<string>
     */
    private function text(array $item): array
    {
        return array_values(array_filter([$item['title'], $item['stateLabel'], $item['short'], $item['note']]));
    }

    /**
     * @param  iterable<array<string, mixed>>  $items
     */
    private function assertMudarabahWording(iterable $items): void
    {
        foreach ($items as $item) {
            foreach ($this->text($item) as $text) {
                $this->assertSame([], RiskWording::bannedWordsIn($text, RiskWording::MUDARABAH_BANNED), $text);
                $this->assertDoesNotMatchRegularExpression(ShariahWording::DEBT, $text);
            }
        }
    }
}
