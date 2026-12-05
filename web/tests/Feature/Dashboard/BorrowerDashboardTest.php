<?php

namespace Tests\Feature\Dashboard;

use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\CampaignBusinessDetails;
use App\Models\RepaymentSchedule;
use App\Models\RiskScore;
use App\Models\User;
use App\Services\RepaymentService;
use App\Services\WalletLedger;
use App\Support\Dashboard\BorrowerDashboard;
use App\Support\Money;
use App\Support\PlatformActivity;
use App\Support\RiskWording;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MakesWallets;
use Tests\TestCase;

/**
 * PB-38: the borrower / SME dashboard: active requests with their funding and what comes next,
 * the next payment, the amount outstanding, the on-time record, the latest request's grade and
 * business health. A Mudarabah's rows are planned capital returns, never instalments.
 */
class BorrowerDashboardTest extends TestCase
{
    use MakesWallets, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-26 10:00:00');
        Notification::fake();
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function access(): array
    {
        return [
            // ACCOUNTS-1: /borrower is the SME portal; an Individual's dashboard is /individual.
            'TC-3738-B01 SME opens the SME dashboard' => ['sme', 200],
            'TC-3738-B02 an Individual is sent to their own portal' => ['investor', 302],
            'TC-3738-B03 admin is refused the SME dashboard' => ['admin', 403],
        ];
    }

    #[DataProvider('access')]
    public function test_only_smes_open_the_sme_dashboard(string $role, int $status): void
    {
        $this->actingAs(User::factory()->{$role}()->verified()->create())->get('/borrower')->assertStatus($status);
    }

    public function test_tc_3738_b04_a_borrower_who_is_not_verified_gets_the_setup_steps_not_a_dashboard(): void
    {
        $this->actingAs(User::factory()->sme()->create())->get('/borrower')
            ->assertInertia(fn (Assert $page) => $page->component('Borrower/Portal')->where('dashboard', null)->has('onboarding.steps'));
    }

    public function test_tc_3738_b05_a_verified_borrower_with_no_requests_gets_a_next_step(): void
    {
        $borrower = User::factory()->sme()->verified()->create();

        $this->actingAs($borrower)->get('/borrower')
            ->assertInertia(fn (Assert $page) => $page
                ->where('dashboard.hasRequests', false)
                ->where('dashboard.requests', [])
                ->where('dashboard.stats.next', null)
                ->where('dashboard.assessment', null));
    }

    public function test_tc_3738_b06_a_live_request_shows_its_funding_and_no_figures_that_mean_nothing_yet(): void
    {
        $campaign = $this->liveCampaign(10_000, contract: 'murabahah');
        $this->heldPledge($this->investor(topUpCents: 2_500_00), $campaign, 2_500_00);

        $dashboard = BorrowerDashboard::for($campaign->borrower);

        $this->assertSame(['raised' => '2500.00', 'target' => '10000.00', 'percent' => 25.0], $dashboard['requests'][0]['funding']);
        $this->assertNull($dashboard['stats']['next']);
        $this->assertFalse($dashboard['stats']['hasFunded'], 'Amount outstanding shows "—" until something is financed.');
        $this->assertSame(0, $dashboard['stats']['paymentsDue'], 'Payments on time shows "—" until one is due.');
        $this->assertSame(BorrowerDashboard::NO_PAYMENTS_YET, $dashboard['stats']['onTimeNote']);
    }

    public function test_tc_3738_b07_a_repaying_murabahah_shows_the_next_instalment_and_the_outstanding_amount(): void
    {
        [$campaign] = $this->paidOutCampaign('murabahah', 10_000, 3, [10_000], ['markup_amount' => 1_000]);
        $borrower = $campaign->borrower;
        $first = RepaymentSchedule::where('campaign_id', $campaign->id)->orderBy('instalment_no')->first();

        $stats = BorrowerDashboard::for($borrower)['stats'];

        $this->assertSame(BorrowerDashboard::NEXT_PAYMENT, $stats['next']['cardLabel']);
        $this->assertSame('Instalment 1', $stats['next']['label']);
        $this->assertSame(Money::fromCents(Money::fromDatabase($first->capital_due) + Money::fromDatabase($first->return_due)), $stats['next']['amount']);
        $this->assertSame('upcoming', $stats['next']['state']);
        $this->assertSame(Money::fromCents(PlatformActivity::outstandingCents($borrower)), $stats['outstanding']);
        $this->assertSame('11000.00', $stats['outstanding']);
        $this->assertSame(PlatformActivity::outstandingNote($borrower), $stats['outstandingNote']);
        $this->assertSame(Money::fromCents(app(WalletLedger::class)->balanceFor($borrower)), $stats['walletBalance']);
    }

    public function test_tc_3738_b08_the_on_time_record_counts_payments_already_due(): void
    {
        [$campaign] = $this->paidOutCampaign('murabahah', 10_000, 3, [10_000], ['markup_amount' => 1_000]);
        $borrower = $campaign->borrower;
        $rows = RepaymentSchedule::where('campaign_id', $campaign->id)->orderBy('instalment_no')->get();

        Carbon::setTestNow($rows[0]->due_date->copy()->setTime(10, 0));
        $this->pay($campaign, $rows[0]);
        Carbon::setTestNow($rows[1]->due_date->copy()->addDays(3)->setTime(10, 0));

        $stats = BorrowerDashboard::for($borrower)['stats'];

        $this->assertSame([2, 1, 'of 2 due so far'], [$stats['paymentsDue'], $stats['paidOnTime'], $stats['onTimeNote']]);
        $this->assertSame(['Instalment 2', 'late', '3 days late'], [$stats['next']['label'], $stats['next']['state'], $stats['next']['stateLabel']]);
    }

    public function test_tc_3738_b09_the_next_payment_is_the_soonest_across_every_request(): void
    {
        [$later] = $this->paidOutCampaign('murabahah', 10_000, 3, [10_000]);
        Carbon::setTestNow(now()->subDays(10));
        [$sooner] = $this->paidOutCampaign('conventional', 10_000, 3, [10_000], ['borrower_id' => $later->borrower_id]);
        Carbon::setTestNow('2026-11-26 10:00:00');

        $next = BorrowerDashboard::for($later->borrower)['stats']['next'];

        $this->assertSame($sooner->title, $next['campaign']);
        $this->assertSame("/borrower/campaigns/{$sooner->id}", $next['url']);
    }

    public function test_tc_3738_b10_a_mudarabah_shows_its_planned_capital_return_and_next_report_never_debt_words(): void
    {
        [$campaign] = $this->paidOutCampaign('mudarabah', 10_000, 3, [10_000]);
        $borrower = $campaign->borrower;
        $first = RepaymentSchedule::where('campaign_id', $campaign->id)->orderBy('instalment_no')->first();

        $dashboard = BorrowerDashboard::for($borrower);
        $stats = $dashboard['stats'];
        $request = $dashboard['requests'][0];

        $this->assertSame(BorrowerDashboard::NEXT_CAPITAL_RETURN, $stats['next']['cardLabel']);
        $this->assertSame('Planned capital return 1', $stats['next']['label']);
        $this->assertSame(Money::fromCents(Money::fromDatabase($first->capital_due)), $stats['next']['amount'], 'Capital only: the profit share is not known.');
        $this->assertSame(BorrowerDashboard::ONLY_MUDARABAH, $stats['onTimeNote']);
        $this->assertSame('Business report, period 1', $request['report']['label']);
        $this->assertFalse($request['report']['ready']);
        $this->assertSame('returning', $request['badge_status']);

        foreach ([$stats['next']['cardLabel'], $stats['next']['label'], $stats['next']['stateLabel'], $stats['onTimeNote'], $stats['outstandingNote'], $request['report']['label'], $request['report']['note']] as $text) {
            $this->assertSame([], RiskWording::bannedWordsIn($text, RiskWording::MUDARABAH_BANNED), $text);
        }
    }

    public function test_tc_3738_b11_the_active_list_leaves_out_finished_requests_and_shows_at_most_five(): void
    {
        $borrower = User::factory()->borrower()->verified()->create();
        foreach (['rejected', 'completed'] as $status) {
            Campaign::factory()->murabahah()->submitted()->for($borrower, 'borrower')->create()->forceFill(['status' => $status])->save();
        }
        Campaign::factory()->count(6)->murabahah()->submitted()->for($borrower, 'borrower')->create();

        $dashboard = BorrowerDashboard::for($borrower);

        $this->assertCount(BorrowerDashboard::LIST_LIMIT, $dashboard['requests']);
        $this->assertSame(6, $dashboard['activeCount']);
        $this->assertSame(8, $dashboard['requestCount']);
        $this->assertSame(['submitted'], array_values(array_unique(array_column($dashboard['requests'], 'badge_status'))));
    }

    public function test_tc_3738_b12_the_latest_request_shows_its_grade(): void
    {
        $borrower = User::factory()->borrower()->verified()->create();
        BorrowerProfile::factory()->individual()->for($borrower)->create();
        $older = Campaign::factory()->murabahah()->submitted()->for($borrower, 'borrower')->create();
        RiskScore::factory()->for($older)->grade('E')->create();
        $latest = Campaign::factory()->murabahah()->submitted()->for($borrower, 'borrower')->create();
        RiskScore::factory()->for($latest)->grade('B')->create();

        $assessment = BorrowerDashboard::for($borrower)['assessment'];

        $this->assertSame($latest->title, $assessment['title']);
        $this->assertSame(['ready', 'Risk grade (model)', 'B'], [$assessment['risk']['state'], $assessment['risk']['label'], $assessment['risk']['grade']]);
        $this->assertNull($assessment['health'], 'An individual has no business health check.');
    }

    public function test_tc_3738_b13_an_smes_latest_request_shows_its_business_health_result(): void
    {
        $borrower = User::factory()->borrower()->verified()->create();
        BorrowerProfile::factory()->for($borrower)->create();
        $campaign = Campaign::factory()->murabahah()->submitted()->for($borrower, 'borrower')->create();
        CampaignBusinessDetails::factory()->for($campaign)->create();

        $health = BorrowerDashboard::for($borrower)['assessment']['health'];

        $this->assertSame('Business health (rules)', $health['label']);
        $this->assertMatchesRegularExpression('/^\d of \d checks passed$/', $health['summary']);
        $this->assertSame(['label', 'summary', 'passed', 'total'], array_keys($health), 'The summary only: every check is on the request page.');
    }

    public function test_tc_3738_b14_a_shariah_mode_borrowers_dashboard_never_says_interest_or_guaranteed(): void
    {
        [$campaign] = $this->paidOutCampaign('murabahah', 10_000, 3, [10_000], ['markup_amount' => 1_000]);
        $this->liveCampaign(10_000, contract: 'mudarabah')->forceFill(['borrower_id' => $campaign->borrower_id])->save();

        // An Individual who borrows, with Shariah mode on (PB-65: the user's own setting).
        $campaign->borrower->forceFill(['shariah_mode' => true])->save();
        $response = $this->actingAs($campaign->borrower)->get('/individual');
        $response->assertInertia(fn (Assert $page) => $page->where('mode', 'shariah'));

        $json = json_encode($response->viewData('page')['props']['dashboard']);
        $this->assertSame([], RiskWording::bannedWordsIn($json, RiskWording::SHARIAH_BANNED));
    }

    private function pay(Campaign $campaign, RepaymentSchedule $row): void
    {
        app(WalletLedger::class)->topUp($campaign->borrower, Money::fromDatabase($row->capital_due) + Money::fromDatabase($row->return_due));
        app(RepaymentService::class)->payNext($campaign->borrower, $campaign, $row->id);
    }
}
