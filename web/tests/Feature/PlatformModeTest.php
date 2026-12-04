<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\InvestorProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * PB-51: every page gets the platform mode as the shared `mode` prop, and the first HTML
 * response already carries it on <html data-mode>, so there is no flash of the wrong palette.
 */
class PlatformModeTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_sees_the_conventional_mode(): void
    {
        $this->get('/login')
            ->assertSee('data-mode="conventional"', false)
            ->assertSee('data-theme="light"', false)
            ->assertInertia(fn (Assert $page) => $page
                ->where('mode', 'conventional')
                ->where('modeSwitch', null)
            );
    }

    public function test_a_shariah_only_investor_gets_the_shariah_mode_on_first_paint(): void
    {
        $profile = InvestorProfile::factory()->create(['shariah_only' => true]);

        $this->actingAs($profile->user)->get('/individual')
            ->assertSee('data-mode="shariah"', false)
            ->assertInertia(fn (Assert $page) => $page
                ->where('mode', 'shariah')
                ->where('modeSwitch.available', true)
                ->where('modeSwitch.url', route('investor.preferences.shariah-only'))
            );
    }

    public function test_an_investor_who_has_not_chosen_shariah_only_is_conventional(): void
    {
        $profile = InvestorProfile::factory()->create(['shariah_only' => false]);

        $this->actingAs($profile->user)->get('/individual')
            ->assertSee('data-mode="conventional"', false)
            ->assertInertia(fn (Assert $page) => $page->where('mode', 'conventional'));
    }

    public function test_an_investor_without_a_profile_gets_a_disabled_switch(): void
    {
        $this->actingAs(User::factory()->investor()->create())->get('/individual')
            ->assertInertia(fn (Assert $page) => $page
                ->where('mode', 'conventional')
                ->where('modeSwitch.available', false)
            );
    }

    public function test_accounts_that_do_not_invest_and_admins_get_no_switch(): void
    {
        foreach (['borrower' => '/individual', 'sme' => '/borrower', 'admin' => '/admin'] as $state => $url) {
            $this->actingAs(User::factory()->{$state}()->create())->get($url)
                ->assertSee('data-mode="conventional"', false)
                ->assertInertia(fn (Assert $page) => $page
                    ->where('mode', 'conventional')
                    ->where('modeSwitch', null)
                );
        }
    }

    public function test_a_borrower_is_conventional_until_they_make_a_shariah_request(): void
    {
        $borrower = User::factory()->borrower()->verified()->create();

        $this->actingAs($borrower)->get('/borrower/campaigns')
            ->assertSee('data-mode="conventional"', false)
            ->assertInertia(fn (Assert $page) => $page->where('mode', 'conventional'));

        Campaign::factory()->murabahah()->for($borrower, 'borrower')->create();

        $this->actingAs($borrower)->get('/borrower/campaigns')
            ->assertSee('data-mode="shariah"', false)
            ->assertInertia(fn (Assert $page) => $page->where('mode', 'shariah'));
        // Borrowing is the only side switched on, so the shared pages follow it.
        $this->actingAs($borrower)->get('/individual/wallet')->assertInertia(fn (Assert $page) => $page->where('mode', 'shariah'));
    }

    public function test_a_borrowers_mode_follows_their_most_recent_request(): void
    {
        $borrower = User::factory()->sme()->verified()->create();
        Campaign::factory()->mudarabah()->for($borrower, 'borrower')->create();
        Campaign::factory()->conventional()->for($borrower, 'borrower')->create();

        $this->actingAs($borrower)->get('/borrower')
            ->assertInertia(fn (Assert $page) => $page->where('mode', 'conventional'));
    }

    // ---- ACCOUNTS-1: an Individual using both sides ----------------------------------------------

    /**
     * [Shariah-only on, latest request's contract, investing pages, borrowing pages, shared pages]
     *
     * @return array<string, array{0: bool, 1: string, 2: string, 3: string, 4: string}>
     */
    public static function bothSides(): array
    {
        return [
            'TC-A1-M01 Shariah on both sides' => [true, 'murabahah', 'shariah', 'shariah', 'shariah'],
            'TC-A1-M02 Shariah-only, conventional request' => [true, 'conventional', 'shariah', 'conventional', 'conventional'],
            'TC-A1-M03 not Shariah-only, Shariah request' => [false, 'mudarabah', 'conventional', 'shariah', 'conventional'],
            'TC-A1-M04 conventional on both sides' => [false, 'conventional', 'conventional', 'conventional', 'conventional'],
        ];
    }

    #[DataProvider('bothSides')]
    public function test_each_side_has_its_own_mode_and_the_shared_pages_are_shariah_only_when_both_are(
        bool $shariahOnly, string $contract, string $investing, string $borrowing, string $shared,
    ): void {
        $user = User::factory()->investorAndBorrower()->verified()->create();
        InvestorProfile::factory()->for($user)->create(['shariah_only' => $shariahOnly, 'risk_acknowledged_at' => now()]);
        Campaign::factory()->{$contract}()->for($user, 'borrower')->create();

        $this->actingAs($user)->get('/investor/campaigns')->assertInertia(fn (Assert $page) => $page->where('mode', $investing));
        $this->actingAs($user)->get('/borrower/campaigns')->assertInertia(fn (Assert $page) => $page->where('mode', $borrowing));
        foreach (['/individual', '/individual/wallet', '/individual/cash-flow', '/individual/kyc'] as $url) {
            $this->actingAs($user)->get($url)->assertSee("data-mode=\"{$shared}\"", false);
        }
    }

    public function test_the_switch_is_offered_once_investing_is_on_and_only_changes_the_investing_side(): void
    {
        $user = User::factory()->investorAndBorrower()->verified()->create();
        InvestorProfile::factory()->for($user)->create(['risk_acknowledged_at' => now()]);
        Campaign::factory()->conventional()->for($user, 'borrower')->create();

        $this->actingAs($user)->patch('/investor/preferences/shariah-only', ['shariah_only' => true]);

        $user->refresh();
        $this->actingAs($user)->get('/investor/campaigns')->assertInertia(fn (Assert $page) => $page->where('mode', 'shariah')->where('modeSwitch.available', true));
        $this->actingAs($user)->get('/borrower/campaigns')->assertInertia(fn (Assert $page) => $page->where('mode', 'conventional'));
    }

    public function test_an_administrator_stays_conventional_while_reviewing_a_shariah_campaign(): void
    {
        $campaign = Campaign::factory()->murabahah()->submitted()->create();

        $this->actingAs(User::factory()->admin()->create())->get("/admin/campaigns/{$campaign->id}")
            ->assertInertia(fn (Assert $page) => $page->where('mode', 'conventional'));
    }
}
