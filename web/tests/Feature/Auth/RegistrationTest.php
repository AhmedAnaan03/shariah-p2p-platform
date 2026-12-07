<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Support\AccountType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * PB-06: register an account; since ACCOUNTS-1 as an Individual or an SME.
 */
class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A registration that passes every rule. Each test changes only what it is about.
     *
     * @return array<string, string>
     */
    private function validInput(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Aisha Ibrahim',
            'email' => 'aisha@example.com',
            'password' => 'Secure#2026',
            'password_confirmation' => 'Secure#2026',
            'account_type' => AccountType::INDIVIDUAL,
            'date_of_birth' => '1990-03-12', 'terms' => '1',
        ], $overrides);
    }

    public function test_the_registration_page_offers_only_individual_and_sme(): void
    {
        $this->get('/register')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Register')
                ->has('accountTypes', 2)
                ->where('accountTypes.0.value', AccountType::INDIVIDUAL)
                ->where('accountTypes.0.label', 'Individual')
                ->where('accountTypes.1.value', AccountType::SME)
                ->where('accountTypes.1.label', 'SME')
                ->where('initialType', null)
                ->where('intent', null)
            );
    }

    /**
     * Blank and invalid inputs: [changed input, field with the error, expected message].
     *
     * @return array<string, array{0: array<string, string>, 1: string, 2: string}>
     */
    public static function invalidInputs(): array
    {
        return [
            'blank name' => [['name' => ''], 'name', 'Enter your full name.'],
            'name over 255 characters' => [['name' => str_repeat('a', 256)], 'name', 'Your name must be 255 characters or fewer.'],
            'blank email' => [['email' => ''], 'email', 'Enter your email address.'],
            'email without @' => [['email' => 'aisha.example.com'], 'email', 'Enter a valid email address, like name@example.com.'],
            'blank password' => [['password' => '', 'password_confirmation' => ''], 'password', 'Enter a password.'],
            'password under 8 characters' => [['password' => 'Ab1#', 'password_confirmation' => 'Ab1#'], 'password', 'Your password must be at least 8 characters.'],
            'password with no upper-case letter' => [['password' => 'secure#2026', 'password_confirmation' => 'secure#2026'], 'password', 'Your password must include both upper-case and lower-case letters.'],
            'password with no number' => [['password' => 'Secure#pass', 'password_confirmation' => 'Secure#pass'], 'password', 'Your password must include at least one number.'],
            'password with no symbol' => [['password' => 'Secure2026', 'password_confirmation' => 'Secure2026'], 'password', 'Your password must include at least one symbol, such as ! or #.'],
            'passwords do not match' => [['password_confirmation' => 'Different#2026'], 'password', 'The two passwords do not match.'],
            'blank account type' => [['account_type' => ''], 'account_type', 'Choose whether you are registering as an individual or as a business (SME).'],
            'account type admin' => [['account_type' => AccountType::ADMIN], 'account_type', 'Choose whether you are registering as an individual or as a business (SME).'],
            'an old role instead of a type' => [['account_type' => 'investor'], 'account_type', 'Choose whether you are registering as an individual or as a business (SME).'],
            'intent that does not exist' => [['intent' => 'investing'], 'intent', 'Something went wrong with this form. Open it again from the home page.'],
        ];
    }

    #[DataProvider('invalidInputs')]
    public function test_invalid_input_is_rejected_with_a_clear_message(array $input, string $field, string $message): void
    {
        $response = $this->from('/register')->post('/register', $this->validInput($input));

        $response->assertRedirect('/register');
        $response->assertSessionHasErrors([$field => $message]);
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_an_email_that_is_already_registered_is_rejected(): void
    {
        User::factory()->create(['email' => 'aisha@example.com']);

        $response = $this->from('/register')->post('/register', $this->validInput());

        $response->assertSessionHasErrors(['email' => 'An account with this email address already exists. Sign in instead.']);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_the_same_email_in_different_case_is_rejected_as_a_duplicate(): void
    {
        User::factory()->create(['email' => 'aisha@example.com']);

        $response = $this->from('/register')->post('/register', $this->validInput(['email' => 'Aisha@Example.COM']));

        $response->assertSessionHasErrors(['email' => 'An account with this email address already exists. Sign in instead.']);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_an_individual_registers_with_neither_side_on_and_lands_on_the_individual_portal(): void
    {
        $response = $this->post('/register', $this->validInput());

        $response->assertRedirect('/individual');
        $response->assertSessionHas('status', 'Your account has been created.');

        $user = User::sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('Aisha Ibrahim', $user->name);
        $this->assertSame('aisha@example.com', $user->email);
        $this->assertTrue($user->isIndividual());
        // Both sides are switched on later, after verification.
        $this->assertFalse($user->canInvest());
        $this->assertFalse($user->canBorrow());
        $this->assertNull($user->signup_intent);
    }

    public function test_an_sme_registers_as_a_borrowing_account_and_lands_on_the_sme_portal(): void
    {
        $response = $this->post('/register', $this->validInput(['account_type' => AccountType::SME]));

        $response->assertRedirect('/borrower');
        $user = User::sole();
        $this->assertTrue($user->isSme());
        $this->assertTrue($user->canBorrow());
        $this->assertFalse($user->canInvest());
    }

    public function test_an_individual_from_apply_for_financing_keeps_that_intent(): void
    {
        $this->post('/register', $this->validInput(['intent' => User::INTENT_FINANCING]));

        $this->assertSame(User::INTENT_FINANCING, User::sole()->signup_intent);
    }

    public function test_an_sme_from_apply_for_financing_has_no_intent_to_keep(): void
    {
        // An SME's portal is borrowing already.
        $this->post('/register', $this->validInput(['account_type' => AccountType::SME, 'intent' => User::INTENT_FINANCING]));

        $this->assertNull(User::sole()->signup_intent);
    }

    public function test_a_new_account_starts_pending_verification(): void
    {
        $this->post('/register', $this->validInput());

        $this->assertDatabaseHas('users', [
            'email' => 'aisha@example.com',
            'status' => 'pending_verification',
        ]);
    }

    public function test_the_portal_shows_the_pending_status_after_registering(): void
    {
        $this->post('/register', $this->validInput());

        // PortalLayout shows the pending-verification notice when auth.user.status is pending.
        $this->get('/individual')->assertInertia(fn (Assert $page) => $page
            ->component('Individual/Portal')
            ->where('auth.user.status', 'pending_verification')
            ->where('flash.status', 'Your account has been created.')
        );
    }

    public function test_the_password_is_stored_hashed_not_as_typed(): void
    {
        $this->post('/register', $this->validInput());

        $stored = User::sole()->password;
        $this->assertNotSame('Secure#2026', $stored);
        $this->assertTrue(Hash::check('Secure#2026', $stored));
    }

    public function test_the_email_is_stored_in_lower_case(): void
    {
        $this->post('/register', $this->validInput(['email' => 'Aisha@Example.COM']));

        $this->assertSame('aisha@example.com', User::sole()->email);
    }

    public function test_extra_fields_cannot_make_the_account_verified_or_switch_a_side_on(): void
    {
        $this->post('/register', $this->validInput([
            'status' => 'verified',
            'investing_enabled_at' => now()->toDateTimeString(),
            'borrowing_enabled_at' => now()->toDateTimeString(),
        ]));

        $user = User::sole();
        $this->assertSame('pending_verification', $user->status);
        $this->assertTrue($user->isIndividual());
        $this->assertFalse($user->canInvest());
        $this->assertFalse($user->canBorrow());
    }

    public function test_a_signed_in_user_opening_register_is_sent_to_their_portal(): void
    {
        $investor = User::factory()->investor()->create();

        $this->actingAs($investor)->get('/register')->assertRedirect('/individual');
    }
}
