<?php

namespace Tests\Feature\Admin;

use App\Models\BusinessReport;
use App\Models\Campaign;
use App\Models\Pledge;
use App\Models\RepaymentSchedule;
use App\Models\User;
use App\Services\BusinessReportService;
use App\Services\RepaymentService;
use App\Services\WalletLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\MakesWallets;
use Tests\TestCase;

/**
 * PB-40: payments oversight, and the funding and pledges on the admin campaign page.
 *
 * Paid out on 26 Nov 2026 and looked at on 28 Jan 2027: the Murabahah's instalments of 26 Dec and
 * 26 Jan are late; the Mudarabah "Reef" has a report waiting for period 1 and period 2's report
 * not yet submitted; the Mudarabah "Kiosk" has period 1 and 2 not submitted.
 */
class PaymentsOversightTest extends TestCase
{
    use MakesWallets, RefreshDatabase;

    private User $admin;

    private Campaign $murabahah;

    private Campaign $reef;

    private Campaign $kiosk;

    private BusinessReport $report;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Carbon::setTestNow('2026-11-26 10:00:00');
        $this->admin = User::factory()->admin()->create();
        [$this->murabahah] = $this->paidOutCampaign('murabahah', 10_000, 3, [6_000, 4_000], ['markup_amount' => 1_000, 'title' => 'Cold store for the fish market']);
        [$this->reef] = $this->paidOutCampaign('mudarabah', 9_000, 3, [9_000], ['title' => 'Reef guesthouse']);
        [$this->kiosk] = $this->paidOutCampaign('mudarabah', 6_000, 3, [6_000], ['title' => 'Harbour kiosk']);

        Carbon::setTestNow('2026-12-27 04:00:00');
        $this->report = app(BusinessReportService::class)->submit($this->reef->borrower, $this->reef, ['revenue' => 400_000, 'costs' => 200_000, 'capital_returned' => 300_000]);
        Carbon::setTestNow('2027-01-28 04:00:00');
        RepaymentService::refreshLateStatus();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return list<string> "campaign title #n kind" for each row, in order */
    private function rows(string $query = ''): array
    {
        return array_map(
            fn (array $row) => "{$row['campaign']['title']} #{$row['number']} {$row['kind']}",
            $this->actingAs($this->admin)->get("/admin/payments?{$query}")->assertOk()->inertiaProps('payments.data'),
        );
    }

    public function test_tc_40_09_only_administrators_see_payments_and_the_list_has_no_write_routes(): void
    {
        $customer = User::factory()->individual()->verified()->create();
        $this->actingAs($customer)->get('/admin/payments')->assertForbidden();
        $this->actingAs($customer)->get('/admin/payments/export')->assertForbidden();

        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => str_starts_with($route->uri(), 'admin/payments'));
        $this->assertCount(2, $routes);
        foreach ($routes as $route) {
            $this->assertSame(['GET', 'HEAD'], $route->methods());
        }
    }

    public function test_tc_40_10_late_instalments_and_mudarabah_reports_waiting_or_missing_oldest_first(): void
    {
        $this->assertSame([
            'Cold store for the fish market #1 late',
            'Reef guesthouse #1 awaiting_review',
            'Harbour kiosk #1 report_missing',
            'Cold store for the fish market #2 late',
            'Reef guesthouse #2 report_missing',
            'Harbour kiosk #2 report_missing',
        ], $this->rows());
    }

    public function test_tc_40_11_each_row_has_its_reference_days_amount_and_link(): void
    {
        $rows = collect($this->actingAs($this->admin)->get('/admin/payments')->inertiaProps('payments.data'));
        $late = $rows->first();
        $waiting = $rows->firstWhere('kind', 'awaiting_review');
        $missing = $rows->firstWhere('kind', 'report_missing');

        $this->assertSame(RepaymentSchedule::where('campaign_id', $this->murabahah->id)->where('instalment_no', 1)->value('ref'), $late['ref']);
        $this->assertSame('Late instalment', $late['kind_label']);
        $this->assertSame(33, $late['days']);
        $this->assertSame('3666.66', $late['amount']);
        $this->assertSame('/admin/campaigns/'.$this->murabahah->id, $late['url']);
        $this->assertSame(['name' => $this->murabahah->borrower->name, 'ref' => $this->murabahah->borrower->ref, 'url' => '/admin/users/'.$this->murabahah->borrower_id], $late['borrower']);

        $this->assertSame('Report waiting for review', $waiting['kind_label']);
        $this->assertSame($this->report->ref, $waiting['report']['ref']);
        $this->assertSame('/admin/reports/'.$this->report->id, $waiting['url']);

        $this->assertSame('Report not yet submitted', $missing['kind_label']);
        $this->assertNull($missing['report']);
        $this->assertSame('2000.00', $missing['amount']); // a planned capital return, not a debt
    }

    public function test_tc_40_12_filters_search_and_sort(): void
    {
        $this->assertSame(['Cold store for the fish market #1 late', 'Cold store for the fish market #2 late'], $this->rows('kind=late'));
        $this->assertSame(['Reef guesthouse #1 awaiting_review'], $this->rows('kind=awaiting_review'));
        $this->assertCount(3, $this->rows('kind=report_missing'));
        $this->assertCount(4, $this->rows('contract=mudarabah'));
        $this->assertSame([], $this->rows('contract=conventional'));
        $this->assertSame(['Harbour kiosk #1 report_missing', 'Harbour kiosk #2 report_missing'], $this->rows('search=kiosk'));
        $this->assertSame(['Reef guesthouse #1 awaiting_review'], $this->rows('search='.$this->report->ref));
        $this->assertCount(2, $this->rows('search='.$this->murabahah->ref));
        $this->assertCount(6, $this->rows('kind=nonsense'));
        $this->assertSame('Harbour kiosk #2 report_missing', $this->rows('sort=date&dir=desc')[0]);
    }

    public function test_tc_40_13_a_paid_instalment_and_an_approved_report_leave_the_list(): void
    {
        app(WalletLedger::class)->topUp($this->murabahah->borrower, 2_000_00);
        $first = RepaymentSchedule::where('campaign_id', $this->murabahah->id)->where('instalment_no', 1)->first();
        app(RepaymentService::class)->payNext($this->murabahah->borrower, $this->murabahah, $first->id);
        app(WalletLedger::class)->topUp($this->reef->borrower, 5_000_00);
        app(BusinessReportService::class)->approve($this->admin, $this->report);

        $this->assertSame([
            'Harbour kiosk #1 report_missing',
            'Cold store for the fish market #2 late',
            'Reef guesthouse #2 report_missing',
            'Harbour kiosk #2 report_missing',
        ], $this->rows());
    }

    public function test_tc_40_14_the_filtered_list_exports_as_csv(): void
    {
        $this->murabahah->forceFill(['title' => '=HYPERLINK("http://example.com")'])->save();
        $response = $this->actingAs($this->admin)->get('/admin/payments/export?kind=late')->assertOk();
        $lines = explode("\n", trim($response->streamedContent()));

        $this->assertStringContainsString('payments-needing-attention-2027-01-28.csv', $response->headers->get('Content-Disposition'));
        $this->assertSame("\u{FEFF}Reference,What,\"Campaign reference\",Campaign,Contract,Borrower,\"Borrower reference\",\"Instalment or period\",Date,\"Amount (MVR)\",\"Days since the date\"", $lines[0]);
        $this->assertCount(3, $lines); // the heading and the two late instalments only
        $this->assertStringContainsString('"Late instalment"', $lines[1]);
        $this->assertStringContainsString('"\'=HYPERLINK(""http://example.com"")"', $lines[1]); // written as text, never a formula
        $this->assertStringEndsWith(',2026-12-26,3666.66,33', $lines[1]);
    }

    public function test_tc_40_15_the_campaign_page_shows_funding_and_every_pledge(): void
    {
        $live = $this->liveCampaign(10_000);
        $alice = $this->investor(topUpCents: 3_000_00);
        $pledge = $this->heldPledge($alice, $live, 2_500_00);
        $this->heldPledge($this->investor(topUpCents: 1_000_00), $live, 1_000_00);

        $this->actingAs($this->admin)->get("/admin/campaigns/{$live->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('funding.raised', '3500.00')
            ->where('funding.target', '10000.00')
            ->where('funding.remaining', '6500.00')
            ->where('funding.investors', 2)
            ->where('funding.refunded', '0.00')
            ->has('pledges', 2)
            ->where('pledges.1.ref', $pledge->ref)
            ->where('pledges.1.amount', '2500.00')
            ->where('pledges.1.status_label', 'Held in escrow')
            ->where('pledges.1.investor', ['name' => $alice->name, 'ref' => $alice->ref, 'account_type' => $alice->account_type, 'url' => '/admin/users/'.$alice->id]));

        $this->actingAs($this->admin)->get("/admin/campaigns/{$this->murabahah->id}")->assertInertia(fn (Assert $page) => $page
            ->where('funding.raised', '10000.00')
            ->where('funding.remaining', '0.00')
            ->where('pledges', fn ($pledges) => collect($pledges)->pluck('status')->unique()->values()->all() === ['settled']));
        $this->assertSame(2, Pledge::where('campaign_id', $this->murabahah->id)->count());
    }

    public function test_tc_40_16_a_request_not_yet_approved_has_no_funding_card(): void
    {
        $submitted = Campaign::factory()->submitted()->create();

        $this->actingAs($this->admin)->get("/admin/campaigns/{$submitted->id}")->assertInertia(fn (Assert $page) => $page
            ->where('funding', null)
            ->where('pledges', []));
    }
}
