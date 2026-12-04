<?php

namespace Tests\Feature\Borrower;

use App\Models\BorrowerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * PB-09: the details step captures personal details, and for an SME its business details, sector
 * and years operating (income moved to the finance step in PB-58). Since PB-53 it is step 1 of
 * the onboarding wizard; the address has its own step (AddressStepTest). ACCOUNTS-1: an SME uses
 * /borrower/onboarding/profile, an Individual /individual/onboarding/profile, and the account
 * type (not the form) decides the profile's type.
 */
class BorrowerProfileTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A valid SME profile. Each test changes only what it is about.
     *
     * @return array<string, mixed>
     */
    private function smeInput(array $overrides = []): array
    {
        return array_merge([
            'phone' => '777 1234',
            'national_id_no' => 'a123456',
            'business_name' => 'Reef Catch Pvt Ltd',
            'business_registration_no' => 'C-0123/2019',
            'sector' => 'fisheries',
            'years_operating' => '6',
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    private function individualInput(array $overrides = []): array
    {
        return array_merge([
            'phone' => '+9609876543',
            'national_id_no' => 'A654321',
        ], $overrides);
    }

    public function test_a_new_sme_sees_an_empty_profile_form_with_the_sector_list(): void
    {
        $borrower = User::factory()->sme()->create();

        $this->actingAs($borrower)->get('/borrower/onboarding/profile')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Onboarding/Profile')
                ->where('profile', null)
                ->where('wizard.locked', false)
                ->where('isSme', true)
                ->has('sectors', count(BorrowerProfile::SECTORS))
                ->missing('borrowerTypes')
            );
    }

    public function test_a_new_individual_sees_only_the_personal_details(): void
    {
        $this->actingAs(User::factory()->individual()->create())->get('/individual/onboarding/profile')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('isSme', false)->where('profile', null));
    }

    public function test_an_sme_profile_saves_personal_and_business_details(): void
    {
        $borrower = User::factory()->sme()->create();

        $this->actingAs($borrower)->put('/borrower/onboarding/profile', $this->smeInput())
            ->assertRedirect('/borrower/onboarding/address')
            ->assertSessionHas('status', 'Your details have been saved.');

        $profile = $borrower->fresh()->borrowerProfile;
        $this->assertSame('sme', $profile->borrower_type);
        $this->assertSame('+960 7771234', $profile->phone, 'Phone numbers are stored in one format.');
        $this->assertSame('A123456', $profile->national_id_no, 'The ID number is stored in upper case.');
        $this->assertSame('Reef Catch Pvt Ltd', $profile->business_name);
        $this->assertSame('C-0123/2019', $profile->business_registration_no);
        $this->assertSame('fisheries', $profile->sector);
        $this->assertSame(6, $profile->years_operating);
    }

    public function test_the_national_id_number_is_stored_encrypted(): void
    {
        $borrower = User::factory()->sme()->create();

        $this->actingAs($borrower)->put('/borrower/onboarding/profile', $this->smeInput());

        $raw = DB::table('borrower_profiles')->where('user_id', $borrower->id)->value('national_id_no');
        $this->assertNotSame('A123456', $raw);
        $this->assertStringNotContainsString('A123456', $raw);
    }

    public function test_an_individual_profile_saves_without_business_details(): void
    {
        $borrower = User::factory()->individual()->create();

        $this->actingAs($borrower)->put('/individual/onboarding/profile', $this->individualInput())
            ->assertSessionHasNoErrors();

        $profile = $borrower->fresh()->borrowerProfile;
        $this->assertSame('individual', $profile->borrower_type);
        $this->assertSame('+960 9876543', $profile->phone);
        foreach (BorrowerProfile::BUSINESS_FIELDS as $field) {
            $this->assertNull($profile->{$field}, "{$field} should be NULL for an individual.");
        }
    }

    public function test_business_fields_sent_for_an_individual_are_not_saved(): void
    {
        $borrower = User::factory()->individual()->create();

        $this->actingAs($borrower)->put('/individual/onboarding/profile', $this->individualInput([
            'business_name' => 'Should be ignored',
            'sector' => 'retail',
        ]))->assertSessionHasNoErrors();

        $this->assertNull($borrower->fresh()->borrowerProfile->business_name);
        $this->assertNull($borrower->fresh()->borrowerProfile->sector);
    }

    public function test_the_account_type_decides_the_profile_type_whatever_the_form_sends(): void
    {
        // ACCOUNTS-1: a tampered form can't turn an Individual's profile into an SME's.
        $individual = User::factory()->individual()->create();
        $this->actingAs($individual)->put('/individual/onboarding/profile', $this->individualInput(['borrower_type' => 'sme']))
            ->assertSessionHasNoErrors();
        $sme = User::factory()->sme()->create();
        $this->actingAs($sme)->put('/borrower/onboarding/profile', $this->smeInput(['borrower_type' => 'individual']));
        $this->actingAs($sme)->put('/borrower/onboarding/profile', $this->smeInput());

        $this->assertSame('individual', $individual->fresh()->borrowerProfile->borrower_type);
        $this->assertSame('sme', $sme->fresh()->borrowerProfile->borrower_type);
        $this->assertSame(1, BorrowerProfile::where('user_id', $sme->id)->count(), 'Saving again updates, not duplicates.');
    }

    public function test_the_saved_profile_is_shown_back_to_its_owner(): void
    {
        $borrower = User::factory()->sme()->create();
        $this->actingAs($borrower)->put('/borrower/onboarding/profile', $this->smeInput());

        $this->actingAs($borrower)->get('/borrower/onboarding/profile')
            ->assertInertia(fn (Assert $page) => $page
                ->where('profile.national_id_no', 'A123456')
                ->where('profile.sector', 'fisheries')
            );
    }

    /**
     * Blank and invalid inputs: [changed input, field with the error, expected message].
     *
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalidSmeInputs(): array
    {
        $years = 'Enter how many whole years the business has been operating, from 0 to 100.';

        return [
            'blank phone' => [['phone' => ''], 'phone', 'Enter your phone number.'],
            'phone with 6 digits' => [['phone' => '777123'], 'phone', 'Enter a 7-digit Maldivian phone number, like 7771234 or +960 7771234.'],
            'phone with another country code' => [['phone' => '+447771234567'], 'phone', 'Enter a 7-digit Maldivian phone number, like 7771234 or +960 7771234.'],
            'phone with letters' => [['phone' => '777abcd'], 'phone', 'Enter a 7-digit Maldivian phone number, like 7771234 or +960 7771234.'],
            'blank national ID' => [['national_id_no' => ''], 'national_id_no', 'Enter your national ID card number.'],
            'national ID without the A' => [['national_id_no' => '123456'], 'national_id_no', 'Enter your ID card number as the letter A and 6 digits, like A123456.'],
            'national ID with 7 digits' => [['national_id_no' => 'A1234567'], 'national_id_no', 'Enter your ID card number as the letter A and 6 digits, like A123456.'],
            'blank business name' => [['business_name' => ''], 'business_name', 'Enter your business name.'],
            'business name over 255 characters' => [['business_name' => str_repeat('a', 256)], 'business_name', 'The business name must be 255 characters or fewer.'],
            'blank registration number' => [['business_registration_no' => ''], 'business_registration_no', 'Enter your business registration number.'],
            'registration number with symbols' => [['business_registration_no' => 'C-01; DROP'], 'business_registration_no', 'Use only letters, numbers, / and - in the registration number.'],
            'blank sector' => [['sector' => ''], 'sector', 'Choose your business sector.'],
            'sector not on the list' => [['sector' => 'gambling'], 'sector', 'Choose your business sector from the list.'],
            'blank years operating' => [['years_operating' => ''], 'years_operating', $years],
            'years operating not a whole number' => [['years_operating' => '2.5'], 'years_operating', $years],
            'negative years operating' => [['years_operating' => '-1'], 'years_operating', $years],
            'years operating over 100' => [['years_operating' => '101'], 'years_operating', $years],
        ];
    }

    #[DataProvider('invalidSmeInputs')]
    public function test_invalid_input_is_rejected_with_a_clear_message(array $change, string $field, string $message): void
    {
        $borrower = User::factory()->sme()->create();

        $this->actingAs($borrower)
            ->from('/borrower/onboarding/profile')
            ->put('/borrower/onboarding/profile', $this->smeInput($change))
            ->assertRedirect('/borrower/onboarding/profile')
            ->assertSessionHasErrors([$field => $message]);

        $this->assertNull($borrower->fresh()->borrowerProfile, 'Nothing is saved when validation fails.');
    }

    /**
     * Boundary values that must be accepted.
     *
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function boundaryValidInputs(): array
    {
        return [
            'zero years operating (a new business)' => [['years_operating' => '0']],
            '100 years operating' => [['years_operating' => '100']],
            'landline starting with 3' => [['phone' => '3301234']],
            'phone written with dashes' => [['phone' => '+960-777-1234']],
        ];
    }

    #[DataProvider('boundaryValidInputs')]
    public function test_boundary_values_are_accepted(array $change): void
    {
        $borrower = User::factory()->sme()->create();

        $this->actingAs($borrower)->put('/borrower/onboarding/profile', $this->smeInput($change))
            ->assertSessionHasNoErrors();

        $this->assertNotNull($borrower->fresh()->borrowerProfile);
    }

    public function test_an_individual_does_not_need_business_details(): void
    {
        $borrower = User::factory()->individual()->create();

        $this->actingAs($borrower)->put('/individual/onboarding/profile', $this->individualInput())
            ->assertSessionDoesntHaveErrors(['business_name', 'business_registration_no', 'sector', 'years_operating']);
    }

    public function test_a_borrower_cannot_save_a_profile_for_someone_else(): void
    {
        $borrower = User::factory()->sme()->create();
        $other = User::factory()->sme()->create();

        $this->actingAs($borrower)->put('/borrower/onboarding/profile', $this->smeInput(['user_id' => $other->id]));

        $this->assertNotNull($borrower->fresh()->borrowerProfile);
        $this->assertNull($other->fresh()->borrowerProfile);
    }

    public function test_a_verified_borrowers_profile_is_locked(): void
    {
        $borrower = User::factory()->sme()->verified()->create();
        BorrowerProfile::factory()->for($borrower)->create(['business_name' => 'Original Ltd']);

        $this->actingAs($borrower)->put('/borrower/onboarding/profile', $this->smeInput(['business_name' => 'Changed Ltd']))
            ->assertForbidden();

        $this->assertSame('Original Ltd', $borrower->fresh()->borrowerProfile->business_name);
        // PB-62: a verified account changes its details in Update KYC, as a reviewed update.
        $this->actingAs($borrower)->get('/borrower/onboarding/profile')->assertRedirect('/borrower/kyc');
    }

    public function test_a_rejected_borrower_who_fixes_their_profile_stays_rejected_until_they_submit_again(): void
    {
        // PB-53: editing no longer reopens the review on its own; the review step's Submit does
        // (OnboardingSubmitTest).
        $borrower = User::factory()->sme()->create();
        $borrower->forceFill(['status' => 'rejected', 'status_reason' => 'Address does not match.'])->save();

        $this->actingAs($borrower)->put('/borrower/onboarding/profile', $this->smeInput())->assertSessionHasNoErrors();

        $this->assertSame('rejected', $borrower->fresh()->status);
        $this->assertSame('Address does not match.', $borrower->fresh()->status_reason);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function otherRolesOnBorrowerRoutes(): array
    {
        return [
            'an Individual saves on the SME route' => ['investor', 'put', '/borrower/onboarding/profile'],
            'an SME saves on the Individual route' => ['sme', 'put', '/individual/onboarding/profile'],
            'admin opens the profile' => ['admin', 'get', '/borrower/onboarding/profile'],
            'admin saves a profile' => ['admin', 'put', '/borrower/onboarding/profile'],
            'admin saves an Individual profile' => ['admin', 'put', '/individual/onboarding/profile'],
        ];
    }

    #[DataProvider('otherRolesOnBorrowerRoutes')]
    public function test_each_account_type_uses_only_its_own_details_step(string $role, string $method, string $url): void
    {
        $user = User::factory()->{$role}()->create();

        $this->actingAs($user)->{$method}($url, $this->smeInput())->assertForbidden();
        $this->assertSame(0, BorrowerProfile::where('user_id', $user->id)->count());
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->get('/borrower/onboarding/profile')->assertRedirect('/login');
        $this->put('/borrower/onboarding/profile', $this->smeInput())->assertRedirect('/login');
    }
}
