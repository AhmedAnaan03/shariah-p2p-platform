<?php

namespace Tests\Feature\CashFlow;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MakesWallets;
use Tests\TestCase;

/**
 * PB-63: who can open which cash flow page, what the page gets, and the widget on both dashboards.
 */
class CashFlowPageTest extends TestCase
{
    use MakesWallets, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-26 10:00:00');
    }

    /**
     * @return array<string, array{string, string, int}>
     */
    public static function access(): array
    {
        return [
            'TC-63-P01 borrower opens the borrower cash flow' => ['borrower', '/borrower/cash-flow', 200],
            'TC-63-P02 investor is refused the borrower cash flow' => ['investor', '/borrower/cash-flow', 403],
            'TC-63-P03 admin is refused the borrower cash flow' => ['admin', '/borrower/cash-flow', 403],
            'TC-63-P04 investor opens the investor cash flow' => ['investor', '/investor/cash-flow', 200],
            'TC-63-P05 borrower is refused the investor cash flow' => ['borrower', '/investor/cash-flow', 403],
            'TC-63-P06 admin is refused the investor cash flow' => ['admin', '/investor/cash-flow', 403],
        ];
    }

    #[DataProvider('access')]
    public function test_each_role_opens_only_its_own_cash_flow(string $role, string $url, int $status): void
    {
        $this->actingAs(User::factory()->{$role}()->verified()->create())->get($url)->assertStatus($status);
    }

    public function test_tc_63_p07_guests_are_sent_to_sign_in(): void
    {
        $this->get('/borrower/cash-flow')->assertRedirect('/login');
        $this->get('/investor/cash-flow')->assertRedirect('/login');
    }

    public function test_tc_63_p08_the_page_gets_the_month_and_filters_from_the_url(): void
    {
        $this->actingAs($this->investor())->get('/investor/cash-flow?month=2027-02&direction=in&kyc=hide')
            ->assertInertia(fn (Assert $page) => $page->component('CashFlow/Show')
                ->where('calendar.month', '2027-02')
                ->where('calendar.label', 'February 2027')
                ->where('calendar.previous', '2027-01')
                ->where('calendar.next', '2027-03')
                ->where('calendar.today', '2026-11-26')
                ->where('filters', ['direction' => 'in', 'kyc' => 'hide'])
                ->has('calendar.summary.count'));
    }

    public function test_tc_63_p09_invalid_month_and_filter_values_are_ignored_not_errors(): void
    {
        $this->actingAs($this->investor())->get('/investor/cash-flow?month=2026-99&direction=sideways&kyc=maybe')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('calendar.month', '2026-11')->where('filters', []));
    }

    public function test_tc_63_p10_both_dashboards_carry_the_upcoming_cash_flow_widget(): void
    {
        [$campaign, [$investor]] = $this->paidOutCampaign('murabahah', 10_000, 3, [10_000]);
        $campaign->borrower->forceFill(['status' => 'verified'])->save();

        $this->actingAs($campaign->borrower)->get('/borrower')
            ->assertInertia(fn (Assert $page) => $page->has('dashboard.cashFlow'));
        $this->actingAs($investor)->get('/investor')
            ->assertInertia(fn (Assert $page) => $page->has('dashboard.cashFlow')->missing('dashboard.upcoming'));
    }
}
