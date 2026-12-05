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
 *
 * PB-65 (reverses ACCOUNTS-1's per-side rule): the mode is one setting per user, changed only by
 * the toggle. No page, request or contract switches it, for Individuals and SMEs alike.
 */
class PlatformModeTest extends TestCase
{
    use RefreshDatabase;

    private const INDIVIDUAL_PAGES = ['/individual', '/individual/wallet', '/individual/cash-flow', '/individual/kyc', '/individual/history', '/individual/settings',
        '/investor/campaigns', '/investor/investments', '/borrower/campaigns', '/borrower/campaigns/create'];

    private const SME_PAGES = ['/borrower', '/borrower/wallet', '/borrower/cash-flow', '/borrower/kyc', '/borrower/settings', '/borrower/campaigns', '/borrower/campaigns/create'];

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

    public function test_tc_65_m01_a_user_with_shariah_mode_on_gets_it_on_first_paint_with_the_toggle(): void
    {
        $user = User::factory()->investor()->verified()->shariahMode()->create();

        $this->actingAs($user)->get('/individual')
            ->assertSee('data-mode="shariah"', false)
            ->assertInertia(fn (Assert $page) => $page
                ->where('mode', 'shariah')
                ->where('modeSwitch.url', route('account.shariah-mode'))
            );
    }

    public function test_tc_65_m02_every_individual_and_sme_gets_the_toggle_and_administrators_do_not(): void
    {
        foreach (['individual' => '/individual', 'borrower' => '/individual', 'investor' => '/individual', 'sme' => '/borrower'] as $state => $url) {
            $this->actingAs(User::factory()->{$state}()->create())->get($url)
                ->assertSee('data-mode="conventional"', false)
                ->assertInertia(fn (Assert $page) => $page->where('mode', 'conventional')->where('modeSwitch.url', route('account.shariah-mode')));
        }

        $this->actingAs(User::factory()->admin()->create())->get('/admin')
            ->assertInertia(fn (Assert $page) => $page->where('mode', 'conventional')->where('modeSwitch', null));
    }

    /**
     * [account, the setting, the latest request's contract]: the mode is the setting on every page,
     * whatever the requests are.
     *
     * @return array<string, array{0: string, 1: bool, 2: string}>
     */
    public static function noAutomaticSwitching(): array
    {
        return [
            'TC-65-M03 SME, conventional mode, Shariah request' => ['sme', false, 'murabahah'],
            'TC-65-M04 SME, Shariah mode, conventional request' => ['sme', true, 'conventional'],
            'TC-65-M05 Individual, conventional mode, Shariah request' => ['investorAndBorrower', false, 'mudarabah'],
            'TC-65-M06 Individual, Shariah mode, conventional request' => ['investorAndBorrower', true, 'conventional'],
        ];
    }

    #[DataProvider('noAutomaticSwitching')]
    public function test_requests_never_switch_the_mode(string $account, bool $shariah, string $contract): void
    {
        $user = User::factory()->{$account}()->verified()->shariahMode($shariah)->create();
        if ($account !== 'sme') {
            InvestorProfile::factory()->for($user)->create(['risk_acknowledged_at' => now()]);
        }
        Campaign::factory()->{$contract}()->for($user, 'borrower')->create();
        $mode = $shariah ? 'shariah' : 'conventional';

        foreach ($account === 'sme' ? self::SME_PAGES : self::INDIVIDUAL_PAGES as $url) {
            $this->actingAs($user)->get($url)
                ->assertSee("data-mode=\"{$mode}\"", false)
                ->assertInertia(fn (Assert $page) => $page->where('mode', $mode));
        }
        $this->assertSame($shariah, (bool) $user->fresh()->shariah_mode, 'Opening pages never changes the setting.');
    }

    public function test_tc_65_m07_a_conventional_users_request_form_stays_conventional_and_submitting_a_shariah_request_changes_nothing(): void
    {
        $user = User::factory()->investorAndBorrower()->verified()->create();
        InvestorProfile::factory()->for($user)->create(['risk_acknowledged_at' => now()]);

        $this->actingAs($user)->get('/borrower/campaigns/create')->assertInertia(fn (Assert $page) => $page->where('mode', 'conventional'));
        Campaign::factory()->murabahah()->for($user, 'borrower')->create();
        Campaign::factory()->mudarabah()->for($user, 'borrower')->create();

        $this->actingAs($user)->get('/borrower/campaigns/create')->assertInertia(fn (Assert $page) => $page->where('mode', 'conventional'));
        $this->assertFalse((bool) $user->fresh()->shariah_mode);
    }

    public function test_tc_65_m08_the_toggle_is_the_only_source_and_changes_every_page_at_once(): void
    {
        $user = User::factory()->investorAndBorrower()->verified()->create();
        InvestorProfile::factory()->for($user)->create(['risk_acknowledged_at' => now()]);
        Campaign::factory()->conventional()->for($user, 'borrower')->create();

        $this->actingAs($user)->patch('/account/shariah-mode', ['shariah_mode' => true])->assertSessionHas('status', 'Shariah mode is on.');

        foreach (self::INDIVIDUAL_PAGES as $url) {
            $this->actingAs($user->fresh())->get($url)->assertInertia(fn (Assert $page) => $page->where('mode', 'shariah'));
        }

        $this->actingAs($user)->patch('/account/shariah-mode', ['shariah_mode' => false])->assertSessionHas('status', 'Shariah mode is off.');
        $this->actingAs($user->fresh())->get('/borrower/campaigns')->assertInertia(fn (Assert $page) => $page->where('mode', 'conventional'));
    }

    public function test_an_administrator_stays_conventional_while_reviewing_a_shariah_campaign(): void
    {
        $campaign = Campaign::factory()->murabahah()->submitted()->create();

        $this->actingAs(User::factory()->admin()->shariahMode()->create())->get("/admin/campaigns/{$campaign->id}")
            ->assertInertia(fn (Assert $page) => $page->where('mode', 'conventional'));
    }
}
