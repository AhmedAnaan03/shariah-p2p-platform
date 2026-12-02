<?php

namespace Tests\Feature\Landing;

use App\Http\Requests\Kyc\KycInvestorDetailsRequest;
use App\Models\InvestorProfile;
use App\Models\Role;
use App\Models\User;
use App\Support\LandingMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * PB-64: the landing page's role and mode carried into sign-up. "Start investing" and "Apply for
 * financing" pre-select the role; a Shariah choice is copied into the session at registration and
 * pre-ticks Shariah-only on the investor onboarding step, where the investor can still untick it.
 */
class LandingToRegistrationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: ?string}>
     */
    public static function roleQueries(): array
    {
        return [
            'investor (valid)' => ['?role=investor', Role::INVESTOR],
            'borrower (valid)' => ['?role=borrower', Role::BORROWER],
            'admin can never be chosen (invalid)' => ['?role=admin', null],
            'unknown role (invalid)' => ['?role=owner', null],
            'empty role (blank)' => ['?role=', null],
            'no query (blank)' => ['', null],
            'an array (invalid)' => ['?role[]=investor', null],
        ];
    }

    #[DataProvider('roleQueries')]
    public function test_tc_64_r01_the_role_in_the_link_is_pre_selected_on_the_registration_form(string $query, ?string $expected): void
    {
        $this->get('/register'.$query)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Register')
                ->where('initialRole', $expected)
                ->has('roles', 2)
            );
    }

    public function test_tc_64_r02_the_landing_mode_is_copied_into_the_session_when_the_form_opens(): void
    {
        $this->withUnencryptedCookie('landing_mode', 'shariah')->get('/register?role=investor')
            ->assertSessionHas(LandingMode::SESSION_KEY, 'shariah');
    }

    public function test_tc_64_r03_without_a_landing_choice_nothing_is_put_in_the_session(): void
    {
        $this->get('/register?role=investor')->assertSessionMissing(LandingMode::SESSION_KEY);
        $this->withUnencryptedCookie('landing_mode', 'nonsense')->get('/register')->assertSessionMissing(LandingMode::SESSION_KEY);
    }

    public function test_tc_64_r04_a_shariah_visitor_who_registers_as_an_investor_finds_shariah_only_ticked(): void
    {
        $this->withUnencryptedCookie('landing_mode', 'shariah')->get('/register?role=investor');
        $this->post('/register', $this->registration(Role::INVESTOR))->assertRedirect();

        $this->get('/investor/onboarding/profile')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Onboarding/Profile')->where('shariahOnly', true));
    }

    public function test_tc_64_r05_a_conventional_visitor_finds_it_unticked(): void
    {
        $this->withUnencryptedCookie('landing_mode', 'conventional')->get('/register?role=investor');
        $this->post('/register', $this->registration(Role::INVESTOR));

        $this->get('/investor/onboarding/profile')
            ->assertInertia(fn (Assert $page) => $page->where('shariahOnly', false));
    }

    public function test_tc_64_r06_a_mode_changed_after_the_form_opened_is_picked_up_at_registration(): void
    {
        $this->get('/register?role=investor');
        $this->withUnencryptedCookie('landing_mode', 'shariah')->post('/register', $this->registration(Role::INVESTOR));

        $this->get('/investor/onboarding/profile')
            ->assertInertia(fn (Assert $page) => $page->where('shariahOnly', true));
    }

    public function test_tc_64_r07_the_ticked_box_is_saved_on_the_investor_profile_and_starts_shariah_mode(): void
    {
        $this->withUnencryptedCookie('landing_mode', 'shariah')->get('/register?role=investor');
        $this->post('/register', $this->registration(Role::INVESTOR));

        $this->put('/investor/onboarding/profile', ['phone' => '9601234', 'national_id_no' => 'A246810', 'shariah_only' => true])
            ->assertSessionHasNoErrors()
            ->assertSessionMissing(LandingMode::SESSION_KEY);

        $user = User::where('email', 'aishath@example.com')->sole();
        $this->assertTrue($user->investorProfile->shariah_only);
        $this->get('/investor/onboarding/address')->assertInertia(fn (Assert $page) => $page->where('mode', 'shariah'));
    }

    public function test_tc_64_r08_the_investor_can_untick_it(): void
    {
        $this->withUnencryptedCookie('landing_mode', 'shariah')->get('/register?role=investor');
        $this->post('/register', $this->registration(Role::INVESTOR));

        $this->put('/investor/onboarding/profile', ['phone' => '9601234', 'national_id_no' => 'A246810', 'shariah_only' => false])
            ->assertSessionHasNoErrors();

        $this->assertFalse(User::where('email', 'aishath@example.com')->sole()->investorProfile->shariah_only);
        // Once saved, the step shows their own choice, not the landing page's.
        $this->get('/investor/onboarding/profile')->assertInertia(fn (Assert $page) => $page->where('shariahOnly', false));
    }

    public function test_tc_64_r09_shariah_only_must_be_on_or_off(): void
    {
        $investor = User::factory()->investor()->create();

        $this->actingAs($investor)->from('/investor/onboarding/profile')
            ->put('/investor/onboarding/profile', ['phone' => '9601234', 'national_id_no' => 'A246810', 'shariah_only' => 'maybe'])
            ->assertSessionHasErrors(['shariah_only' => 'Shariah-only can only be on or off.']);
    }

    public function test_tc_64_r10_leaving_it_out_keeps_the_saved_choice(): void
    {
        $profile = InvestorProfile::factory()->create(['shariah_only' => true]);

        $this->actingAs($profile->user)->put('/investor/onboarding/profile', ['phone' => '9601234', 'national_id_no' => 'A246810'])
            ->assertSessionHasNoErrors();

        $this->assertTrue($profile->fresh()->shariah_only);
    }

    public function test_tc_64_r11_a_borrower_gets_no_shariah_only_box(): void
    {
        $this->withUnencryptedCookie('landing_mode', 'shariah')->get('/register?role=borrower');
        $this->post('/register', $this->registration(Role::BORROWER));

        $this->get('/borrower/onboarding/profile')
            ->assertInertia(fn (Assert $page) => $page->component('Onboarding/Profile')->missing('shariahOnly'));
    }

    public function test_tc_64_r12_the_kyc_update_form_does_not_take_shariah_only(): void
    {
        $this->assertArrayNotHasKey('shariah_only', (new KycInvestorDetailsRequest)->rules());
    }

    public function test_tc_64_r13_a_signed_in_user_opening_registration_from_the_landing_page_goes_to_their_portal(): void
    {
        $this->actingAs(User::factory()->investor()->create())->get('/register?role=investor')->assertRedirect('/investor');
    }

    /**
     * @return array<string, string>
     */
    private function registration(string $role): array
    {
        return [
            'name' => 'Aishath Ali',
            'email' => 'aishath@example.com',
            'password' => 'Secret#2026',
            'password_confirmation' => 'Secret#2026',
            'role' => $role,
        ];
    }
}
