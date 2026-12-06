<?php

namespace Tests\Feature\Admin;

use App\Models\BusinessReport;
use App\Models\Campaign;
use App\Models\KycUpdate;
use App\Models\Pledge;
use App\Models\RepaymentSchedule;
use App\Models\User;
use App\Models\WalletAccount;
use App\Models\WalletTransaction;
use App\Services\BusinessReportService;
use App\Services\RepaymentService;
use App\Services\WalletLedger;
use App\Support\Csv;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\MakesWallets;
use Tests\TestCase;

/**
 * PB-40: the administrator's overview. Totals for accounts, campaigns, amounts funded, returned
 * and late (the platform's "defaults": a missed payment stays late, with no fee), two charts,
 * the payments needing attention, the ledger's health (a deferred prop), and a CSV export.
 *
 * Two campaigns are paid out on 26 Nov 2026 and looked at on 5 Jan 2027: a Murabahah whose first
 * instalment (26 Dec) is late, and a Mudarabah whose first period has no report yet.
 */
class AdminOverviewTest extends TestCase
{
    use MakesWallets, RefreshDatabase;

    private User $admin;

    private Campaign $murabahah;

    private Campaign $mudarabah;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Carbon::setTestNow('2026-11-26 10:00:00');
        $this->admin = User::factory()->admin()->create();
        [$this->murabahah] = $this->paidOutCampaign('murabahah', 10_000, 3, [6_000, 4_000], ['markup_amount' => 1_000]);
        [$this->mudarabah] = $this->paidOutCampaign('mudarabah', 20_000, 3, [20_000]);
        Campaign::factory()->submitted()->create();
        $this->liveCampaign(5_000);
        Carbon::setTestNow('2027-01-05 04:00:00');
        RepaymentService::refreshLateStatus();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_tc_40_01_only_administrators_see_the_overview_and_its_export(): void
    {
        $customer = User::factory()->sme()->verified()->create();

        $this->actingAs($customer)->get('/admin')->assertForbidden();
        $this->actingAs($customer)->get('/admin/overview/export')->assertForbidden();
        auth()->logout();
        $this->get('/admin')->assertRedirect('/login');
    }

    public function test_tc_40_02_totals_for_accounts_campaigns_funded_returned_and_late(): void
    {
        $this->actingAs($this->admin)->get('/admin')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Portal')
            ->where('overview.totals.customers', User::customers()->count())
            ->where('overview.totals.campaigns', 4)
            ->where('overview.totals.live', 1)
            ->where('overview.totals.funded', '30000.00')        // 10,000 + 20,000 paid out
            ->where('overview.totals.fundedCampaigns', 2)
            ->where('overview.totals.outstanding', '31000.00')   // 11,000 Murabahah sale price + 20,000 Mudarabah capital
            ->where('overview.totals.repaying', 2)
            ->where('overview.totals.escrow', '0.00')            // the live campaign has no pledges yet
            ->where('overview.repayment.returned', '0.00')       // nothing paid back yet
            ->where('overview.repayment.overdue', 1)             // the Murabahah's first instalment
            ->where('overview.repayment.paidOnTime', 0)
            ->where('overview.payments.0.count', 1)
            ->where('overview.payments.0.amount', '3666.66')
            ->where('overview.payments.3.amount', '0.00')        // losses borne
            ->where('exportUrl', '/admin/overview/export')
            ->missing('ledger'));                                  // deferred: loaded after the page
    }

    public function test_tc_40_03_the_charts_count_campaigns_by_status_and_funding_by_contract(): void
    {
        $page = $this->actingAs($this->admin)->get('/admin');
        $byStatus = collect($page->inertiaProps('overview.campaignsByStatus'))->pluck('count', 'status')->all();
        $byContract = collect($page->inertiaProps('overview.fundedByContract'))->pluck('amount', 'contract')->all();

        // Funded is left out: a campaign is paid out the moment its funding completes.
        $this->assertSame(['submitted' => 1, 'live' => 1, 'repaying' => 2, 'completed' => 0, 'rejected' => 0, 'failed' => 0, 'suspended' => 0], $byStatus);
        $this->assertSame(['conventional' => '0.00', 'murabahah' => '10000.00', 'mudarabah' => '20000.00'], $byContract);
        $this->assertEquals([0, 33.3, 66.7], array_column($page->inertiaProps('overview.fundedByContract'), 'percent'));
        $this->assertSame('/admin/campaigns?tab=repaying&contract=murabahah', $page->inertiaProps('overview.fundedByContract.1.href'));
        $this->assertSame('/admin/campaigns?tab=repaying', $page->inertiaProps('overview.campaignsByStatus.2.href'));

        // The grade mix: every grade A to E, from each campaign's latest score.
        $grades = collect($page->inertiaProps('overview.gradeMix'));
        $this->assertSame(['Grade A', 'Grade B', 'Grade C', 'Grade D', 'Grade E'], $grades->take(5)->pluck('label')->all());
        $this->assertSame('30000.00', Money::fromCents($grades->sum(fn ($row) => Money::fromDatabase($row['amount']))));
    }

    public function test_tc_40_04_the_work_waiting_and_the_payments_needing_attention(): void
    {
        KycUpdate::factory()->create();
        $page = $this->actingAs($this->admin)->get('/admin');

        $this->assertSame(['verifications' => 0, 'campaigns' => 1, 'kyc' => KycUpdate::where('status', 'pending')->count(), 'reports' => 0], collect($page->inertiaProps('overview.queues'))->pluck('count', 'key')->all());
        $this->assertSame(['late' => 1, 'awaiting_review' => 0, 'report_missing' => 1, 'losses' => null], collect($page->inertiaProps('overview.payments'))->pluck('count', 'key')->all());
        $this->assertSame(['/admin/payments?kind=late', '/admin/payments?kind=awaiting_review', '/admin/payments?kind=report_missing', '/admin/reports?status=approved'], array_column($page->inertiaProps('overview.payments'), 'href'));
    }

    public function test_tc_40_05_the_ledger_card_reconciles_and_reports_a_broken_ledger(): void
    {
        $this->actingAs($this->admin)->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('ledger.ok', true)
                ->where('ledger.count', 0)
                ->where('ledger.problems', [])
                ->where('ledger.transfers', DB::table('wallet_transactions')->distinct()->count('transfer_ref'))));

        // Tamper with one entry's balance: the chain no longer adds up.
        DB::table('wallet_transactions')->orderBy('id')->limit(1)->update(['balance_after' => '1.00']);

        $this->actingAs($this->admin)->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('ledger.ok', false)
                ->where('ledger.count', fn ($n) => $n >= 1)
                ->where('ledger.problems.0', fn ($problem) => str_contains($problem, 'balance_after 1.00'))));
    }

    public function test_tc_40_06_the_summary_exports_as_csv(): void
    {
        $response = $this->actingAs($this->admin)->get('/admin/overview/export')->assertOk();
        $csv = $response->streamedContent();

        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment; filename=platform-summary-2027-01-05.csv', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith("\u{FEFF}Area,Figure,Value\n", $csv);
        $this->assertStringContainsString("Campaigns,\"All campaigns\",4\n", $csv);
        $this->assertStringContainsString("\"Money (MVR)\",\"Funded: pledges paid out to borrowers\",30000.00\n", $csv);
        $this->assertStringContainsString("Payments,\"Late instalments\",1\n", $csv);
        $this->assertStringContainsString("Payments,\"Reports not yet submitted\",1\n", $csv);
        $this->assertStringContainsString("\"Money (MVR)\",\"Outstanding: still to be paid by borrowers\",31000.00\n", $csv);
        $this->assertStringContainsString("\"Money (MVR)\",\"Held in escrow\",0.00\n", $csv);
    }

    public function test_tc_40_07_returned_and_losses_follow_the_payouts(): void
    {
        app(WalletLedger::class)->topUp($this->murabahah->borrower, 4_000_00);
        $row = $this->murabahah->repaymentSchedules()->where('instalment_no', 1)->first();
        app(RepaymentService::class)->payNext($this->murabahah->borrower, $this->murabahah, $row->id);

        // The Mudarabah reports a loss for period 1, approved as a genuine business loss.
        $report = app(BusinessReportService::class)->submit($this->mudarabah->borrower, $this->mudarabah, ['revenue' => 100_000, 'costs' => 300_000, 'capital_returned' => 0]);
        app(BusinessReportService::class)->approve($this->admin, $report, BusinessReport::CAUSE_BUSINESS, 'A slow month after the monsoon.');

        $this->actingAs($this->admin)->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->where('overview.repayment.returned', '3666.66')
            ->where('overview.repayment.paidLate', 1)
            ->where('overview.repayment.overdue', 0)
            ->where('overview.payments.3.amount', fn ($loss) => (float) $loss > 0)
            ->where('overview.payments.0.count', 0));
        $this->assertLedgerReconciles();
    }

    public function test_tc_40_08_a_csv_cell_that_could_run_as_a_formula_is_written_as_text(): void
    {
        $this->assertSame("'=HYPERLINK(\"x\")", Csv::cell('=HYPERLINK("x")'));
        $this->assertSame("'+960 777", Csv::cell('+960 777'));
        $this->assertSame("'-1", Csv::cell('-1'));
        $this->assertSame("'@SUM(A1)", Csv::cell('@SUM(A1)'));
        $this->assertSame('Reef Café', Csv::cell('Reef Café'));
        $this->assertSame('', Csv::cell(null));
        $this->assertSame(-5, Csv::cell(-5));
        $this->assertSame('1250.00', Csv::cell('1250.00'));
    }

    public function test_tc_40_17_outstanding_is_the_sum_of_every_unpaid_schedule_row(): void
    {
        $unpaid = fn () => Money::fromCents(RepaymentSchedule::where('status', '!=', 'paid')->get()
            ->sum(fn (RepaymentSchedule $row) => Money::fromDatabase($row->capital_due) + Money::fromDatabase($row->return_due)));
        $outstanding = fn () => $this->actingAs($this->admin)->get('/admin')->inertiaProps('overview.totals.outstanding');

        $this->assertSame('31000.00', $unpaid());
        $this->assertSame($unpaid(), $outstanding());

        // Paying an instalment takes exactly its amount off.
        app(WalletLedger::class)->topUp($this->murabahah->borrower, 4_000_00);
        $row = $this->murabahah->repaymentSchedules()->where('instalment_no', 1)->first();
        app(RepaymentService::class)->payNext($this->murabahah->borrower, $this->murabahah, $row->id);
        $this->assertSame('27333.34', $outstanding());
        $this->assertSame($unpaid(), $outstanding());
    }

    public function test_tc_40_18_held_in_escrow_is_the_escrow_accounts_balance_in_the_ledger(): void
    {
        $live = Campaign::where('status', Campaign::STATUS_LIVE)->sole();
        $this->heldPledge($this->investor(topUpCents: 3_000_00), $live, 2_500_00);
        $this->heldPledge($this->investor(topUpCents: 1_000_00), $live, 750_00);

        $escrows = WalletAccount::where('type', WalletAccount::TYPE_ESCROW)->get();
        $balance = $escrows->sum(fn (WalletAccount $escrow) => Money::fromDatabase(WalletTransaction::where('wallet_account_id', $escrow->id)->latest('id')->value('balance_after')));

        $escrow = $this->actingAs($this->admin)->get('/admin')->inertiaProps('overview.totals.escrow');
        $this->assertSame('3250.00', $escrow);
        $this->assertSame(Money::fromCents($balance), $escrow);
        $this->assertSame(Money::fromCents(Money::fromDatabase(Pledge::where('status', 'held')->sum('amount'))), $escrow);
        $this->assertLedgerReconciles();
    }
}
