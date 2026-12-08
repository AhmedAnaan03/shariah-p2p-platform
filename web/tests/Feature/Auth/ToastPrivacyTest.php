<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * PB-69 (hand-test fix): a toast is a message for one user. The server's half: a message queued
 * for one user (->with('status', ...), not yet shown) never reaches the next page after the
 * session ends: sign-out, a suspended account sent to the sign-in page, a session that expired,
 * or someone else signing in. The browser's half (toasts already on screen) is ToastProvider's
 * owner, tested in Toast.test.jsx and by `npm run check:toasts`.
 */
class ToastPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Secure#2026';

    private const FOR_A = 'Shariah mode is on.';

    private function userA(): User
    {
        return User::factory()->investor()->verified()->create(['email' => 'a@example.com', 'password' => self::PASSWORD, 'shariah_mode' => false]);
    }

    /** A signs in and does something that queues a toast, but the page that shows it isn't loaded yet. */
    private function aQueuesAToast(User $a): void
    {
        $this->post('/login', ['email' => $a->email, 'password' => self::PASSWORD]);
        $this->from('/individual/settings')->patch('/account/shariah-mode', ['shariah_mode' => true])
            ->assertSessionHas('status', self::FOR_A);
    }

    private function assertNoToast(string $url): void
    {
        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('flash.status', null)
            ->where('flash.notice', null));
    }

    public function test_tc_69_t01_signing_out_drops_a_queued_toast(): void
    {
        $this->aQueuesAToast($this->userA());

        $this->post('/logout')->assertRedirect('/');

        $this->assertNoToast('/login');
    }

    public function test_tc_69_t02_the_next_user_to_sign_in_does_not_get_the_last_users_toast(): void
    {
        $this->userA();
        User::factory()->investor()->verified()->create(['email' => 'b@example.com', 'password' => self::PASSWORD]);
        // A message left in this browser's session before B signs in (the session was not
        // ended by a sign-out: another tab, or a message for a guest).
        session()->flash('status', self::FOR_A);

        $this->post('/login', ['email' => 'b@example.com', 'password' => self::PASSWORD])->assertRedirect('/individual');

        $this->get('/individual')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.email', 'b@example.com')
            ->where('flash.status', null));
    }

    public function test_tc_69_t03_a_suspended_account_is_signed_out_without_its_queued_toast(): void
    {
        $a = $this->userA();
        $this->aQueuesAToast($a);

        $a->forceFill(['status' => 'suspended'])->save();
        // The next request loads the user afresh, as a real one does.
        Auth::forgetGuards();

        $this->get('/individual')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertNoToast('/login');
    }

    public function test_tc_69_t04_an_expired_session_shows_no_toast_from_before(): void
    {
        $this->aQueuesAToast($this->userA());

        // The session expires: the browser comes back with no session.
        $this->flushSession();
        Auth::forgetGuards();

        $this->get('/individual')->assertRedirect('/login');
        $this->assertNoToast('/login');
    }

    public function test_tc_69_t05_the_page_says_whose_toasts_they_are(): void
    {
        $a = $this->userA();
        $this->post('/login', ['email' => $a->email, 'password' => self::PASSWORD]);

        // ToastProvider's owner: the signed-in user's id, or null for a guest.
        $this->get('/individual')->assertInertia(fn (Assert $page) => $page->where('auth.user.id', $a->id));
        $this->post('/logout');
        $this->get('/login')->assertInertia(fn (Assert $page) => $page->where('auth.user', null));
    }
}
