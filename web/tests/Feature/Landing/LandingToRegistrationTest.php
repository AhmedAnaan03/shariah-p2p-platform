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

    public function test_tc_64_r04_a_shariah_visitor_finds_shariah_only_ticked_on_start_investing(): void
    {
        $this->withUnencryptedCookie('landing_mode', 'shariah')->get('/register?type=individual');
        $this->post('/register', $this->registration())->assertRedirect('/individual');
        $this->verifyNewAccount();

        $this->get('/individual/start-investing')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Individual/StartInvesting')->where('shariahOnly', true));
    }

    public function test_tc_64_r05_a_conventional_visitor_finds_it_unticked(): void
    {
        $this->withUnencryptedCookie('landing_mode', 'conventional')->get('/register?type=individual');
        $this->post('/register', $this->registration());
        $this->verifyNewAccount();

        $this->get('/individual/start-investing')->assertInertia(fn (Assert $page) => $page->where('shariahOnly', false));
    }

    public function test_tc_64_r06_a_mode_changed_after_the_form_opened_is_picked_up_at_registration(): void
    {
        $this->get('/register?type=individual');
        $this->withUnencryptedCookie('landing_mode', 'shariah')->post('/register', $this->registration());
        $this->verifyNewAccount();

        $this->get('/individual/start-investing')->assertInertia(fn (Assert $page) => $page->where('shariahOnly', true));
    }

    public function test_tc_64_r07_the_ticked_box_is_saved_on_the_investor_profile_and_starts_shariah_mode_on_investing_pages(): void
    {
        $this->withUnencryptedCookie('landing_mode', 'shariah')->get('/register?type=individual');
        $this->post('/register', $this->registration());
        $this->verifyNewAccount();

        $this->post('/individual/start-investing', ['accepted' => true, 'shariah_only' => true])
            ->assertSessionHasNoErrors()
            ->assertSessionMissing(LandingMode::SESSION_KEY);

        $user = User::where('email', 'aishath@example.com')->sole();
        $this->assertTrue($user->investorProfile->shariah_only);
        $this->actingAs($user);
        $this->get('/investor/campaigns')->assertInertia(fn (Assert $page) => $page->where('mode', 'shariah'));
    }

    public function test_tc_64_r08_the_individual_can_untick_it(): void
    {
        $this->withUnencryptedCookie('landing_mode', 'shariah')->get('/register?type=individual');
        $this->post('/register', $this->registration());
        $this->verifyNewAccount();

        $this->post('/individual/start-investing', ['accepted' => true, 'shariah_only' => false])->assertSessionHasNoErrors();

        $user = User::where('email', 'aishath@example.com')->sole();
        $this->assertFalse($user->investorProfile->shariah_only);
        $this->actingAs($user);
        $this->get('/investor/campaigns')->assertInertia(fn (Assert $page) => $page->where('mode', 'conventional'));
    }

    public function test_tc_64_r09_shariah_only_must_be_on_or_off(): void
    {
        $user = User::factory()->individual()->verified()->create();

        $this->actingAs($user)->from('/individual/start-investing')
            ->post('/individual/start-investing', ['accepted' => true, 'shariah_only' => 'maybe'])
            ->assertSessionHasErrors(['shariah_only' => 'Shariah-only can only be on or off.']);
    }

    public function test_tc_64_r10_an_sme_gets_no_shariah_only_choice_anywhere(): void
    {
        $this->withUnencryptedCookie('landing_mode', 'shariah')->get('/register?type=sme');
        $this->post('/register', [...$this->registration(), 'account_type' => 'sme']);

        $this->get('/borrower/onboarding/profile')
            ->assertInertia(fn (Assert $page) => $page->component('Onboarding/Profile')->missing('shariahOnly'));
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
            'terms' => '1',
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
