<?php

namespace Tests\Feature\Auth;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

/**
 * PB-65: AuthenticateSession (auth.session) now runs on every web request, for "Sign out of other
 * devices". These check that signing in, signing out, changing the password and "remember me"
 * still work with it, and that signing out other devices ends every other session and remember
 * cookie but keeps this one.
 */
class SessionSecurityTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Secure#2026';

    private function user(): User
    {
        return User::factory()->investor()->verified()->create(['email' => 'aisha@example.com', 'password' => self::PASSWORD]);
    }

    /** Start again as a browser with no session (another device), keeping only the given cookies. */
    private function newDevice(): void
    {
        $this->flushSession();
        Auth::forgetGuards();
    }

    private function rememberCookie(TestResponse $response): ?Cookie
    {
        return collect($response->headers->getCookies())->first(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_web_'));
    }

    public function test_tc_65_a01_sign_in_and_stay_signed_in_across_requests(): void
    {
        $this->user();

        $this->post('/login', ['email' => 'aisha@example.com', 'password' => self::PASSWORD])->assertRedirect('/individual');
        $this->get('/individual')->assertOk();
        $this->get('/individual/settings')->assertOk();
    }

    public function test_tc_65_a02_sign_out_ends_the_session(): void
    {
        $this->user();
        $this->post('/login', ['email' => 'aisha@example.com', 'password' => self::PASSWORD]);

        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
        $this->get('/individual')->assertRedirect('/login');
    }

    public function test_tc_65_a03_changing_your_password_keeps_you_signed_in_here(): void
    {
        $this->user();
        $this->post('/login', ['email' => 'aisha@example.com', 'password' => self::PASSWORD]);
        $this->get('/individual')->assertOk(); // the session now holds the password hash

        $this->from('/individual/settings')->put('/account/password', [
            'current_password' => self::PASSWORD, 'password' => 'Brand#New2026', 'password_confirmation' => 'Brand#New2026',
        ])->assertSessionHasNoErrors();

        $this->get('/individual')->assertOk();
        $this->assertAuthenticated();
    }

    public function test_tc_65_a04_remember_me_signs_you_back_in_on_a_new_session(): void
    {
        $user = $this->user();
        $cookie = $this->rememberCookie($this->post('/login', ['email' => 'aisha@example.com', 'password' => self::PASSWORD, 'remember' => true]));
        $this->assertNotNull($cookie);

        $this->newDevice();
        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue())->get('/individual')->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    public function test_tc_65_a05_sign_out_of_other_devices_needs_the_password(): void
    {
        $user = $this->user();

        $this->actingAs($user)->delete('/account/other-devices', ['password' => 'wrong'])->assertSessionHasErrors(['password' => 'Your password is incorrect.']);
        $this->actingAs($user)->delete('/account/other-devices', [])->assertSessionHasErrors(['password' => 'Enter your password to sign out of your other devices.']);
    }

    public function test_tc_65_a06_sign_out_of_other_devices_ends_the_others_and_their_remember_cookie_but_not_this_one(): void
    {
        $user = $this->user();

        // Device A: signed in, with "remember me".
        $remember = $this->rememberCookie($this->post('/login', ['email' => 'aisha@example.com', 'password' => self::PASSWORD, 'remember' => true]));
        $this->get('/individual')->assertOk();
        $deviceA = session()->all();

        // Device B: signs in and signs out everywhere else.
        $this->newDevice();
        $this->post('/login', ['email' => 'aisha@example.com', 'password' => self::PASSWORD]);
        $this->get('/individual')->assertOk();
        $this->from('/individual/settings')->delete('/account/other-devices', ['password' => self::PASSWORD])
            ->assertRedirect('/individual/settings')->assertSessionHas('status', 'You have been signed out of your other devices.');
        $deviceB = session()->all();
        $this->assertSame(1, AuditLog::where('action', 'account.logged_out_other_devices')->count());

        // Device B is still signed in.
        $this->get('/individual')->assertOk();

        // Device A's session is signed out on its next request...
        $this->newDevice();
        $this->withSession($deviceA)->get('/individual')->assertRedirect('/login');
        $this->assertGuest();

        // ...and its old "remember me" cookie no longer signs it in.
        $this->newDevice();
        $this->withUnencryptedCookie($remember->getName(), $remember->getValue())->get('/individual')->assertRedirect('/login');

        // Device B carries on.
        $this->newDevice();
        $this->withSession($deviceB)->get('/individual')->assertOk();
        $this->assertTrue(Auth::user()->is($user));
    }
}
