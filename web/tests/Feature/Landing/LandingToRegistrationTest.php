<?php

namespace Tests\Feature\Landing;

use App\Models\BorrowerProfile;
use App\Models\User;
use App\Support\LandingMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * PB-64, reworked by ACCOUNTS-1: the landing page's choice and mode carried into sign-up.
 * "Start investing" pre-selects Individual; "Apply for financing" shows both types with the line
 * "Individuals can also invest; SMEs can only borrow", and an Individual who came that way lands
 * on Apply for financing once verified. A Shariah choice is copied into the session at
 * registration and pre-ticks Shariah-only on "Start investing", where it can still be unticked.
 */
class LandingToRegistrationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * [query, pre-selected type, intent]
     *
     * @return array<string, array{0: string, 1: ?string, 2: ?string}>
     */
    public static function registrationQueries(): array
    {
        return [
            'Start investing: Individual (valid)' => ['?type=individual', 'individual', null],
            'SME (valid)' => ['?type=sme', 'sme', null],
            'Apply for financing: nothing pre-selected (valid)' => ['?intent=financing', null, 'financing'],
            'a link from before account types still works (valid)' => ['?role=investor', 'individual', null],
            'an old borrower link pre-selects nothing (valid)' => ['?role=borrower', null, null],
            'admin can never be chosen (invalid)' => ['?type=admin', null, null],
            'unknown type (invalid)' => ['?type=owner', null, null],
            'unknown intent (invalid)' => ['?intent=gambling', null, null],
            'empty type (blank)' => ['?type=', null, null],
            'no query (blank)' => ['', null, null],
            'an array (invalid)' => ['?type[]=individual', null, null],
        ];
    }

    #[DataProvider('registrationQueries')]
    public function test_tc_64_r01_the_landing_link_decides_what_the_registration_form_pre_selects(string $query, ?string $type, ?string $intent): void
    {
        $this->get('/register'.$query)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Register')
                ->where('initialType', $type)
                ->where('intent', $intent)
                ->has('accountTypes', 2)
            );
    }

    public function test_tc_64_r02_the_landing_mode_is_copied_into_the_session_when_the_form_opens(): void
    {
        $this->withUnencryptedCookie('landing_mode', 'shariah')->get('/register?type=individual')
            ->assertSessionHas(LandingMode::SESSION_KEY, 'shariah');
    }

    public function test_tc_64_r03_without_a_landing_choice_nothing_is_put_in_the_session(): void
    {
        $this->get('/register?type=individual')->assertSessionMissing(LandingMode::SESSION_KEY);
        $this->withUnencryptedCookie('landing_mode', 'nonsense')->get('/register')->assertSessionMissing(LandingMode::SESSION_KEY);
    }

    /** PB-65: the account starts in the landing page's mode; afterwards only the toggle changes it. */
    private function newAccount(): User
    {
        return User::where('email', 'aishath@example.com')->sole();
    }

    public function test_tc_64_r04_a_shariah_visitors_account_starts_in_shariah_mode(): void
    {
        $this->withUnencryptedCookie('landing_mode', 'shariah')->get('/register?type=individual');
        $this->post('/register', $this->registration())->assertRedirect('/individual')->assertSessionMissing(LandingMode::SESSION_KEY);

        $this->assertTrue($this->newAccount()->shariah_mode);
        $this->get('/individual')->assertSee('data-mode="shariah"', false);
    }

    public function test_tc_64_r05_a_conventional_visitors_account_starts_conventional(): void
    {
        $this->withUnencryptedCookie('landing_mode', 'conventional')->get('/register?type=individual');
        $this->post('/register', $this->registration());

        $this->assertFalse($this->newAccount()->shariah_mode);
    }

    public function test_tc_64_r06_a_mode_changed_after_the_form_opened_is_picked_up_at_registration(): void
    {
        $this->get('/register?type=individual');
        $this->withUnencryptedCookie('landing_mode', 'shariah')->post('/register', $this->registration());

        $this->assertTrue($this->newAccount()->shariah_mode);
    }

    public function test_tc_64_r07_start_investing_shows_the_mode_but_never_changes_it(): void
    {
        $this->withUnencryptedCookie('landing_mode', 'shariah')->get('/register?type=individual');
        $this->post('/register', $this->registration());
        $this->verifyNewAccount();

        $this->get('/individual/start-investing')->assertInertia(fn (Assert $page) => $page->component('Individual/StartInvesting')->where('shariahMode', true)->missing('shariahOnly'));
        // A shariah_only sent anyway is ignored: the toggle is the only way to change the mode.
        $this->post('/individual/start-investing', ['accepted' => true, 'shariah_only' => false])->assertSessionHasNoErrors();

        $user = $this->newAccount();
        $this->assertTrue($user->shariah_mode);
        $this->actingAs($user)->get('/investor/campaigns')->assertInertia(fn (Assert $page) => $page->where('mode', 'shariah'));
    }

    public function test_tc_64_r08_the_toggle_changes_it_afterwards(): void
    {
        $this->withUnencryptedCookie('landing_mode', 'shariah')->get('/register?type=individual');
        $this->post('/register', $this->registration());

        $this->patch('/account/shariah-mode', ['shariah_mode' => false])->assertSessionHasNoErrors();

        $this->assertFalse($this->newAccount()->shariah_mode);
    }

    public function test_tc_64_r09_a_later_landing_visit_does_not_change_an_existing_accounts_mode(): void
    {
        $this->withUnencryptedCookie('landing_mode', 'conventional')->get('/register?type=individual');
        $this->post('/register', $this->registration());

        $this->withUnencryptedCookie('landing_mode', 'shariah')->get('/')->assertOk();
        $this->get('/individual')->assertSee('data-mode="conventional"', false);
        $this->assertFalse($this->newAccount()->shariah_mode);
    }

    public function test_tc_64_r10_an_sme_starts_in_the_landing_mode_too_and_has_no_investing_pages(): void
    {
        $this->withUnencryptedCookie('landing_mode', 'shariah')->get('/register?type=sme');
        $this->post('/register', [...$this->registration(), 'account_type' => 'sme']);

        $this->assertTrue($this->newAccount()->shariah_mode);
        $this->get('/borrower/onboarding/profile')
            ->assertInertia(fn (Assert $page) => $page->component('Onboarding/Profile')->where('mode', 'shariah')->missing('shariahOnly'));
        $this->get('/individual/start-investing')->assertForbidden();
        $this->get('/investor/campaigns')->assertForbidden();
    }

    public function test_tc_64_r11_an_individual_from_apply_for_financing_lands_on_that_step_once_verified(): void
    {
        $this->get('/register?intent=financing');
        $this->post('/register', [...$this->registration(), 'intent' => 'financing'])->assertRedirect('/individual');

        // Before verification the portal is the setup steps, and the intent waits.
        $this->get('/individual')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Individual/Portal'));

        $this->verifyNewAccount();
        $this->get('/individual')->assertRedirect('/individual/apply-for-financing');
        // Once only: the next visit is the dashboard.
        $this->get('/individual')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Individual/Portal'));
        $this->assertNull(User::where('email', 'aishath@example.com')->sole()->signup_intent);
    }

    public function test_tc_64_r12_a_signed_in_user_opening_registration_from_the_landing_page_goes_to_their_portal(): void
    {
        $this->actingAs(User::factory()->investor()->create())->get('/register?type=individual')->assertRedirect('/individual');
    }

    /**
     * @return array<string, string>
     */
    private function registration(): array
    {
        return [
            'name' => 'Aishath Ali',
            'email' => 'aishath@example.com',
            'password' => 'Secret#2026',
            'password_confirmation' => 'Secret#2026',
            'account_type' => 'individual',
            'date_of_birth' => '1990-03-12', 'terms' => '1',
        ];
    }

    /**
     * What an administrator approving the new account leaves behind: verified, with its identity.
     */
    private function verifyNewAccount(): void
    {
        $user = User::where('email', 'aishath@example.com')->sole();
        BorrowerProfile::factory()->individual()->withoutFinances()->for($user)->create();
        $user->forceFill(['status' => 'verified', 'kyc_reviewed_at' => now()])->save();
        // The test keeps the signed-in user from registration in memory; use the verified one.
        $this->actingAs($user->fresh());
    }
}
