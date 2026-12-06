<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Tests\TestCase;

/**
 * PB-44: CSRF protection on every form. Laravel skips the check while tests run, so these tests
 * put it back: a subclass of PreventRequestForgery that doesn't know it's in a test.
 *
 * Laravel 13 accepts a state-changing request when the browser says it came from this site
 * (Sec-Fetch-Site: same-origin, a header a page on another site can't set), or when it carries
 * the session's token (_token in the form, or the X-CSRF-TOKEN / X-XSRF-TOKEN header Inertia
 * sends). Anything else is refused with 419 before the controller runs.
 */
class CsrfProtectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(PreventRequestForgery::class, new class($this->app, $this->app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
    }

    public function test_tc_44_11_every_state_changing_route_refuses_a_request_without_a_token(): void
    {
        $user = User::factory()->investorAndBorrower()->verified()->create();
        $checked = [];

        foreach (Router::getRoutes()->getRoutes() as $route) {
            /** @var Route $route */
            $method = collect($route->methods())->first(fn ($m) => in_array($m, ['POST', 'PUT', 'PATCH', 'DELETE'], true));
            if ($method === null || ! in_array('web', $route->gatherMiddleware(), true)) {
                continue;
            }
            $uri = '/'.ltrim(preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => self::sample($route, $m[1]), $route->uri()), '/');

            // Signed out (sign-in, registration, password reset) and signed in (everything else).
            $this->assertSame(419, $this->call($method, $uri)->getStatusCode(), "{$method} {$uri} signed out");
            $this->assertSame(419, $this->actingAs($user)->call($method, $uri, server: ['HTTP_SEC_FETCH_SITE' => 'cross-site'])->getStatusCode(), "{$method} {$uri} from another site");
            $this->app['auth']->forgetGuards();
            $checked[] = "{$method} {$uri}";
        }

        // Sign-in, registration, sign-out, pledges, top-ups, withdrawals, repayments, decisions...
        $this->assertGreaterThan(40, count($checked));
        $this->assertContains('POST /login', $checked);
        $this->assertContains('POST /logout', $checked);
    }

    /** A value the route accepts for this parameter: the first of a fixed list (kyc/{section}), else 1. */
    private static function sample(Route $route, string $parameter): string
    {
        $pattern = $route->wheres[$parameter] ?? null;

        return $pattern !== null && preg_match('/^\(?([a-z][a-z-]*)\|/', $pattern, $m) ? $m[1] : '1';
    }

    public function test_tc_44_12_a_wrong_token_is_refused_and_nothing_happens(): void
    {
        $user = User::factory()->investor()->verified()->create();

        $this->actingAs($user)->withSession(['_token' => 'the-real-token'])
            ->post('/logout', ['_token' => 'a-guessed-token'])
            ->assertStatus(419);
        $this->assertAuthenticatedAs($user);
    }

    public function test_tc_44_13_the_right_token_in_the_form_or_inertias_header_is_accepted(): void
    {
        $user = User::factory()->investor()->verified()->create();

        $this->actingAs($user)->withSession(['_token' => 'the-real-token'])
            ->post('/logout', ['_token' => 'the-real-token'])
            ->assertRedirect('/');
        $this->assertGuest();

        // Inertia (axios) sends the XSRF-TOKEN cookie's value back as X-XSRF-TOKEN; the cookie
        // holds the token encrypted, so a page on another site can't make one up.
        $token = $this->app['encrypter']->encrypt(CookieValuePrefix::create('XSRF-TOKEN', $this->app['encrypter']->getKey()).'the-real-token', false);
        $this->actingAs($user)->withSession(['_token' => 'the-real-token'])
            ->post('/logout', [], ['X-XSRF-TOKEN' => $token])
            ->assertRedirect('/');
    }

    public function test_tc_44_14_a_same_origin_request_from_the_browser_is_accepted(): void
    {
        $user = User::factory()->investor()->verified()->create();

        $this->actingAs($user)->withServerVariables(['HTTP_SEC_FETCH_SITE' => 'same-origin'])->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }
}
