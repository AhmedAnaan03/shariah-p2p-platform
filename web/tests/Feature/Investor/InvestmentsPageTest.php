<?php

namespace Tests\Feature\Investor;

use App\Models\Campaign;
use App\Services\SettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MakesWallets;
use Tests\TestCase;

/**
 * PB-37: the investor's own investments, one row per campaign they pledged to, with the shared
 * search-and-filter bar (PB-54) and a way back from each campaign page. Role access is in
 * InvestorDashboardTest (TC-3738-D04 to D06).
 */
class InvestmentsPageTest extends TestCase
{
    use MakesWallets, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-26 10:00:00');
        Notification::fake();
    }

    public function test_tc_3738_i01_an_investor_sees_only_their_own_investments_newest_pledge_first(): void
    {
        $aisha = $this->investor(topUpCents: 10_000_00);
        $first = $this->liveCampaign(10_000, contract: 'murabahah');
        $second = $this->liveCampaign(10_000, contract: 'mudarabah');
        $this->heldPledge($aisha, $first, 1_000_00);
        $this->heldPledge($aisha, $second, 2_000_00);
        $this->heldPledge($this->investor(topUpCents: 1_000_00), $this->liveCampaign(), 1_000_00);

        $this->actingAs($aisha)->get('/investor/investments')
            ->assertInertia(fn (Assert $page) => $page->component('Investor/Investments/Index')
                ->where('hasAny', true)
                ->has('investments', 2)
                ->where('investments.0.title', $second->title)
                ->where('investments.0.invested', '2000.00')
                ->where('investments.0.held', '2000.00')
                ->where('investments.1.title', $first->title));
    }

    public function test_tc_3738_i02_an_investor_with_no_pledges_is_told_so(): void
    {
        $this->actingAs($this->investor())->get('/investor/investments')
            ->assertInertia(fn (Assert $page) => $page->where('hasAny', false)->where('investments', []));
    }

    public function test_tc_3738_i03_a_refunded_pledge_stays_listed_with_nothing_invested(): void
    {
        $aisha = $this->investor(topUpCents: 1_000_00);
        $campaign = $this->liveCampaign(50_000, now()->addDay());
        $this->heldPledge($aisha, $campaign, 1_000_00);
        Carbon::setTestNow(now()->addDays(2));
        app(SettlementService::class)->settle($campaign->id);

        $this->actingAs($aisha)->get('/investor/investments')
            ->assertInertia(fn (Assert $page) => $page
                ->where('investments.0.badge_status', 'failed')
                ->where('investments.0.invested', '0.00')
                ->where('investments.0.held', '0.00'));
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function filters(): array
    {
        return [
            'TC-3738-I04 contract filter' => ['?contract=mudarabah', ['Mudarabah shop']],
            'TC-3738-I05 status filter' => ['?status=repaying', ['Repaying loan']],
            'TC-3738-I06 search by title' => ['?search=shop', ['Mudarabah shop']],
            'TC-3738-I07 an unknown filter value is ignored' => ['?contract=bitcoin', ['Mudarabah shop', 'Murabahah van', 'Repaying loan']],
            'TC-3738-I08 no match' => ['?search=nothing-like-this', []],
        ];
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('filters')]
    public function test_the_list_filters_on_the_server(string $query, array $expected): void
    {
        $aisha = $this->investor(topUpCents: 20_000_00);
        $this->heldPledge($aisha, Campaign::factory()->murabahah()->live(now()->addDays(10))->create(['title' => 'Murabahah van']), 1_000_00);
        [$repaying] = $this->paidOutCampaign('conventional', 10_000, 3, [10_000], ['title' => 'Repaying loan']);
        $repaying->pledges()->update(['investor_id' => $aisha->id]);
        $this->heldPledge($aisha, Campaign::factory()->mudarabah()->live(now()->addDays(10))->create(['title' => 'Mudarabah shop']), 1_000_00);

        $this->actingAs($aisha)->get('/investor/investments'.$query)
            ->assertInertia(function (Assert $page) use ($expected) {
                $titles = collect($page->toArray()['props']['investments'])->pluck('title')->sort()->values()->all();
                $this->assertSame($expected, $titles);
            });
    }

    public function test_tc_3738_i09_a_campaign_opened_from_the_list_links_back_to_it_with_its_filters(): void
    {
        $aisha = $this->investor(topUpCents: 1_000_00);
        $campaign = $this->liveCampaign();
        $this->heldPledge($aisha, $campaign, 1_000_00);

        $this->actingAs($aisha)->get("/investor/campaigns/{$campaign->id}?return_to=".urlencode('/investor/investments?contract=conventional'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('back.url', '/investor/investments?contract=conventional')
                ->where('back.label', 'Back to your investments'));
    }
}
