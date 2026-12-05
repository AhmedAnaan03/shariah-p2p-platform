<?php

namespace Tests\Feature\Demo;

use App\Console\Commands\AdvanceDemoSchedule;
use App\Models\BusinessReport;
use App\Models\User;
use App\Notifications\KycReviewReminder;
use App\Notifications\PaymentReminder;
use App\Support\KycReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\MakesWallets;
use Tests\TestCase;

/**
 * PB-40: the demo tooling is not part of the submitted app. There is no Demo controls page, no
 * demo route (not even on a developer's machine) and no rail link; what the page did is done by
 * local-only console commands: demo:advance-schedule, demo:sample-report and demo:kyc-review.
 */
class DemoToolingTest extends TestCase
{
    use MakesWallets;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-26 10:00:00');
        Notification::fake();
    }

    public function test_tc_40_19_no_demo_route_exists_even_in_the_local_environment(): void
    {
        $admin = User::factory()->admin()->create();
        $this->onDevelopersMachine();

        // Load the web routes again as a developer's machine would (APP_ENV=local).
        $router = app('router');
        $router->setRoutes(new RouteCollection);
        require base_path('routes/web.php');
        $router->getRoutes()->refreshNameLookups();

        $this->assertTrue(Route::has('dev.design'), 'The local-only routes were loaded.');
        $demo = collect($router->getRoutes()->getRoutes())
            ->filter(fn ($route) => str_contains($route->uri(), 'demo') || str_contains((string) $route->getName(), 'demo'))
            ->map(fn ($route) => $route->uri())->values()->all();
        $this->assertSame([], $demo);
        $this->actingAs($admin)->get('/admin/demo')->assertNotFound();

        $this->assertFileDoesNotExist(resource_path('js/pages/Admin/DemoControls.jsx'));
        $this->assertFalse(class_exists('App\\Http\\Controllers\\Admin\\DemoControlsController'));
    }

    public function test_tc_40_20_pages_carry_no_demo_tools_flag(): void
    {
        $this->onDevelopersMachine();

        $this->actingAs(User::factory()->admin()->create())->get('/admin')
            ->assertInertia(fn (Assert $page) => $page->missing('demoTools'));
    }

    public function test_tc_40_21_advance_schedule_lists_campaigns_then_moves_one_and_sends_its_reminder(): void
    {
        [$campaign] = $this->paidOutCampaign('murabahah', 10_000, 3, [10_000]); // due 26 Dec, 26 Jan, 26 Feb
        $this->onDevelopersMachine();

        $this->artisan('demo:advance-schedule')->expectsOutputToContain($campaign->ref)->assertSuccessful();

        $this->artisan('demo:advance-schedule', ['campaign' => $campaign->ref, '--overdue' => null])
            ->expectsOutputToContain('row 1 is now dated 2026-11-19 (moved -37 days). Reminders sent: 1.')
            ->assertSuccessful();
        $this->assertSame('2026-11-19', $campaign->repaymentSchedules()->orderBy('instalment_no')->value('due_date')->toDateString());
        Notification::assertSentTo($campaign->borrower, PaymentReminder::class, fn (PaymentReminder $n) => $n->kind === PaymentReminder::LATE);

        $this->artisan('demo:advance-schedule', ['campaign' => $campaign->id])->expectsOutputToContain('row 1 is now dated 2026-11-26')->assertSuccessful();
        $this->artisan('demo:advance-schedule', ['campaign' => 'CMP-9999'])->expectsOutput('No campaign has that id or reference.')->assertFailed();
    }

    public function test_tc_40_22_sample_report_lists_mudarabah_campaigns_then_submits_a_loss(): void
    {
        [$campaign] = $this->paidOutCampaign('mudarabah', 10_000, 3, [10_000]);
        $this->onDevelopersMachine();

        $this->artisan('demo:sample-report')->expectsOutputToContain($campaign->ref)->assertSuccessful();
        $this->artisan('demo:sample-report', ['campaign' => $campaign->id, '--loss' => true])->expectsOutputToContain('period 1, loss')->assertSuccessful();

        $this->assertSame(BusinessReport::STATUS_SUBMITTED, BusinessReport::sole()->status);
    }

    public function test_tc_40_23_kyc_review_makes_a_review_due_soon_then_overdue_and_sends_the_reminder(): void
    {
        $user = User::factory()->investor()->verified()->create();
        $this->onDevelopersMachine();

        $this->artisan('demo:kyc-review')->expectsOutputToContain($user->email)->assertSuccessful();

        $this->artisan('demo:kyc-review', ['user' => $user->email])->expectsOutputToContain('now due soon')->assertSuccessful();
        $this->assertSame(KycReview::DUE_SOON, KycReview::state($user->fresh()));

        $this->artisan('demo:kyc-review', ['user' => $user->ref, '--overdue' => true])->expectsOutputToContain('now overdue')->assertSuccessful();
        $this->assertSame(KycReview::OVERDUE, KycReview::state($user->fresh()));
        Notification::assertSentTo($user, KycReviewReminder::class, fn (KycReviewReminder $n) => $n->kind === KycReviewReminder::OVERDUE);

        $this->artisan('demo:kyc-review', ['user' => User::factory()->admin()->create()->id])
            ->expectsOutput('Only a verified borrower or investor has a KYC review.')->assertFailed();
    }

    public function test_tc_40_24_every_demo_command_refuses_to_run_outside_local(): void
    {
        [$campaign] = $this->paidOutCampaign('mudarabah', 10_000, 3, [10_000]);
        $user = User::factory()->investor()->verified()->create();
        $before = $user->kyc_reviewed_at;

        foreach ([
            ['demo:advance-schedule', ['campaign' => $campaign->id]],
            ['demo:advance-schedule', []],
            ['demo:sample-report', ['campaign' => $campaign->id]],
            ['demo:kyc-review', ['user' => $user->id, '--overdue' => true]],
            ['demo:kyc-review', []],
        ] as [$command, $arguments]) {
            $this->artisan($command, $arguments)->expectsOutput(AdvanceDemoSchedule::ONLY_LOCAL)->assertFailed();
        }

        $this->assertSame('2026-12-26', $campaign->repaymentSchedules()->orderBy('instalment_no')->value('due_date')->toDateString());
        $this->assertSame(0, BusinessReport::count());
        $this->assertEquals($before, $user->fresh()->kyc_reviewed_at);
    }

    /** What app()->environment('local') reads: a developer's machine, for this test only. */
    private function onDevelopersMachine(): void
    {
        $this->app['env'] = 'local';
    }
}
