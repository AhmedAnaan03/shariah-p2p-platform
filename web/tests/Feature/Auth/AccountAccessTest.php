<?php

namespace Tests\Feature\Auth;

use App\Models\Campaign;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * PB-07, reworked by ACCOUNTS-1: the account type picks the portal, capabilities decide what a
 * user may do. Every account state against every kind of page.
 *
 *   none      an Individual with neither side switched on
 *   investor  an Individual with investing on
 *   borrower  an Individual with borrowing on
 *   both      an Individual with both
 *   sme       an SME (borrowing, from sign-up)
 *   admin     an administrator
 */
class AccountAccessTest extends TestCase
{
    use RefreshDatabase;

    private static function make(string $state): User
    {
        $factory = match ($state) {
            'none' => User::factory()->individual(),
            'investor' => User::factory()->investor(),
            'borrower' => User::factory()->borrower(),
            'both' => User::factory()->investorAndBorrower(),
            'sme' => User::factory()->sme(),
            'admin' => User::factory()->admin(),
        };

        return $factory->verified()->create();
    }

    /**
     * [account state, URL, expected]: a status code, "redirect:<url>", or "start:<side>" for the
     * "Start investing" / "Apply for financing" screen (200).
     *
     * @return array<string, array{0: string, 1: string, 2: int|string}>
     */
    public static function accessMatrix(): array
    {
        $rows = [];
        $pages = [
            // The Individual portal's own pages.
            '/individual' => ['none' => 200, 'investor' => 200, 'borrower' => 200, 'both' => 200, 'sme' => 'redirect:/borrower', 'admin' => 403],
            '/individual/wallet' => ['none' => 200, 'investor' => 200, 'borrower' => 200, 'both' => 200, 'sme' => 'redirect:/borrower/wallet', 'admin' => 403],
            '/individual/cash-flow' => ['none' => 200, 'both' => 200, 'sme' => 'redirect:/borrower/cash-flow', 'admin' => 403],
            // The SME portal's own pages: an Individual is sent to the same page in theirs.
            '/borrower' => ['none' => 'redirect:/individual', 'both' => 'redirect:/individual', 'sme' => 200, 'admin' => 403],
            '/borrower/wallet' => ['borrower' => 'redirect:/individual/wallet', 'sme' => 200, 'admin' => 403],
            // The financing pages: capability:borrow.
            '/borrower/campaigns' => ['none' => 'start:borrow', 'investor' => 'start:borrow', 'borrower' => 200, 'both' => 200, 'sme' => 200, 'admin' => 403],
            '/borrower/campaigns/create' => ['investor' => 'start:borrow', 'borrower' => 200, 'sme' => 200],
            // The investing pages: capability:invest. An SME can never invest.
            '/investor/campaigns' => ['none' => 'start:invest', 'investor' => 200, 'borrower' => 'start:invest', 'both' => 200, 'sme' => 403, 'admin' => 403],
            '/investor/investments' => ['none' => 'start:invest', 'investor' => 200, 'both' => 200, 'sme' => 403, 'admin' => 403],
            // The administrator's portal.
            '/admin' => ['none' => 403, 'investor' => 403, 'borrower' => 403, 'both' => 403, 'sme' => 403, 'admin' => 200],
            // The investor portal's old addresses.
            '/investor' => ['investor' => 'redirect:/individual'],
            '/investor/wallet' => ['investor' => 'redirect:/individual/wallet'],
        ];
        foreach ($pages as $url => $expected) {
            foreach ($expected as $state => $outcome) {
                $rows["{$state} opens {$url}"] = [$state, $url, $outcome];
            }
        }

        return $rows;
    }

    #[DataProvider('accessMatrix')]
    public function test_each_account_state_reaches_only_what_it_may(string $state, string $url, int|string $expected): void
    {
        $response = $this->actingAs(self::make($state))->get($url);

        match (true) {
            is_int($expected) => $response->assertStatus($expected),
            str_starts_with($expected, 'redirect:') => $response->assertRedirect(substr($expected, 9)),
            str_starts_with($expected, 'start:') => $response->assertOk()->assertInertia(fn (Assert $page) => $page
                ->component('Individual/SideLocked')
                ->where('side', substr($expected, 6))),
        };
    }

    public function test_a_side_that_is_off_refuses_its_forms_with_403(): void
    {
        $campaign = Campaign::factory()->live()->create();

        // Investing off: no pledge, even straight to the URL.
        $this->actingAs(self::make('borrower'))->post("/investor/campaigns/{$campaign->id}/pledges", ['amount' => '1000'])->assertForbidden();
        // Borrowing off: no new request.
        $this->actingAs(self::make('investor'))->post('/borrower/campaigns', [])->assertForbidden();
        // An SME can never invest.
        $this->actingAs(self::make('admin'))->patch('/account/shariah-mode', ['shariah_mode' => true])->assertForbidden();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function signedInOnlyUrls(): array
    {
        return [
            'individual portal' => ['/individual'],
            'SME portal' => ['/borrower'],
            'admin portal' => ['/admin'],
            'change password' => ['/account/password'],
        ];
    }

    #[DataProvider('signedInOnlyUrls')]
    public function test_guests_are_sent_to_sign_in(string $url): void
    {
        $this->get($url)->assertRedirect('/login');
    }

    public function test_each_portal_renders_its_own_page(): void
    {
        foreach (['none' => ['/individual', 'Individual/Portal', 'individual'], 'sme' => ['/borrower', 'Borrower/Portal', 'sme'], 'admin' => ['/admin', 'Admin/Portal', 'admin']] as $state => [$url, $component, $type]) {
            $this->actingAs(self::make($state))->get($url)->assertInertia(fn (Assert $page) => $page
                ->component($component)
                ->where('auth.user.account_type', $type)
            );
        }
    }

    public function test_the_shared_user_props_carry_the_capabilities_and_never_the_password_hash(): void
    {
        $this->actingAs(self::make('both'))->get('/individual')->assertInertia(fn (Assert $page) => $page
            ->has('auth.user', fn (Assert $props) => $props
                ->hasAll(['id', 'name', 'email', 'account_type', 'account_label', 'portal', 'can_invest', 'can_borrow', 'status', 'status_reason', 'kyc'])
                // PB-69: the standing notices, as flags only: never the date of birth itself.
                ->hasAll(['needs_date_of_birth', 'age_restricted', 'needs_credit_report'])
                ->missing('date_of_birth')
                ->where('can_invest', true)
                ->where('can_borrow', true)
                ->missing('password')
                ->missing('remember_token')
                ->missing('role')
            )
        );
    }

    /**
     * Pages anyone may open without signing in. Every other application route must need
     * 'auth', and every portal route its account gate.
     */
    // PB-65: the legal documents are public too.
    private const PUBLIC_URIS = ['/', 'register', 'login', 'forgot-password', 'reset-password/{token}', 'reset-password', 'terms', 'privacy', 'risk-disclosure'];

    public function test_every_application_route_outside_the_public_list_requires_sign_in(): void
    {
        $checked = 0;

        foreach ($this->applicationRoutes() as $route) {
            if (in_array($route->uri(), self::PUBLIC_URIS, true)) {
                continue;
            }

            $this->assertContains('auth', $route->gatherMiddleware(), "Route [{$route->uri()}] is not behind 'auth'.");
            $checked++;
        }

        $this->assertGreaterThan(0, $checked);
    }

    public function test_every_portal_route_has_its_account_gate_and_the_side_pages_their_capability(): void
    {
        $checked = 0;
        foreach ($this->applicationRoutes() as $route) {
            $middleware = $route->gatherMiddleware();
            $uri = $route->uri();
            $name = (string) $route->getName();

            if (str_starts_with($name, 'individual.')) {
                $this->assertContains('account:individual', $middleware, "Route [{$uri}] is not behind 'account:individual'.");
            } elseif (str_starts_with($name, 'admin.')) {
                $this->assertContains('account:admin', $middleware, "Route [{$uri}] is not behind 'account:admin'.");
            } elseif (str_starts_with($name, 'investor.')) {
                $this->assertContains('account:individual', $middleware, "Route [{$uri}] is not behind 'account:individual'.");
                $this->assertContains('capability:invest', $middleware, "Route [{$uri}] is not behind 'capability:invest'.");
            } elseif (str_starts_with($name, 'borrower.campaigns.')) {
                $this->assertContains('account:individual,sme', $middleware, "Route [{$uri}] is not behind 'account:individual,sme'.");
                $this->assertContains('capability:borrow', $middleware, "Route [{$uri}] is not behind 'capability:borrow'.");
            } elseif (str_starts_with($name, 'borrower.')) {
                $this->assertContains('account:sme', $middleware, "Route [{$uri}] is not behind 'account:sme'.");
            } else {
                continue;
            }
            $checked++;
        }

        $this->assertGreaterThan(50, $checked);
    }

    /**
     * Routes handled by this app's controllers (not framework or package routes such as /up).
     *
     * @return array<int, Route>
     */
    private function applicationRoutes(): array
    {
        return array_filter(
            Router::getRoutes()->getRoutes(),
            fn (Route $route) => str_starts_with($route->getActionName(), 'App\\Http\\Controllers\\'),
        );
    }
}
