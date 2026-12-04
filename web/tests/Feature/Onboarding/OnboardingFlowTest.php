<?php

namespace Tests\Feature\Onboarding;

use App\Models\BorrowerProfile;
use App\Models\Island;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesOnboardedUsers;
use Tests\TestCase;

/**
 * PB-53: the onboarding wizard's step order, resuming where the user left off, staying in the
 * flow after every save, revisiting earlier steps, the lock after verification, and access to
 * every route. ACCOUNTS-1: an Individual's wizard is their identity only (the risk
 * acknowledgement and finances come after verification); an SME's is unchanged.
 */
class OnboardingFlowTest extends TestCase
{
    use CreatesOnboardedUsers, RefreshDatabase;

    public function test_individuals_and_smes_have_their_own_steps_in_order(): void
    {
        $this->actingAs(User::factory()->individual()->create())->get('/individual/onboarding/profile')
            ->assertInertia(fn (Assert $page) => $page
                ->where('wizard.steps', fn ($steps) => collect($steps)->pluck('key')->all() === ['profile', 'address', 'documents', 'review'])
                ->where('wizard.step', 'profile')
                ->where('wizard.portal', 'individual')
                ->where('wizard.backUrl', null)
            );

        $this->actingAs(User::factory()->sme()->create())->get('/borrower/onboarding/profile')
            ->assertInertia(fn (Assert $page) => $page
                ->where('wizard.steps', fn ($steps) => collect($steps)->pluck('key')->all() === ['profile', 'address', 'finances', 'documents', 'review'])
                ->where('wizard.portal', 'borrower')
                ->where('isSme', true)
            );
    }

    /**
     * Where /onboarding resumes: [how far the user got, expected step].
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function resumePoints(): array
    {
        return [
            'nothing saved yet (blank)' => ['nothing', 'profile'],
            'details saved, no address' => ['profile', 'address'],
            'address saved, documents missing' => ['address', 'documents'],
            'documents uploaded, not submitted' => ['documents', 'review'],
            'submitted' => ['submitted', 'review'],
        ];
    }

    #[DataProvider('resumePoints')]
    public function test_coming_back_resumes_at_the_first_incomplete_step(string $progress, string $expected): void
    {
        $individual = $this->individualAt($progress);

        $this->actingAs($individual)->get('/individual/onboarding')->assertRedirect("/individual/onboarding/{$expected}");
    }

    public function test_an_individual_never_has_a_finances_or_risk_step(): void
    {
        $individual = $this->individualAt('documents');

        $this->actingAs($individual)->get('/individual/onboarding/finances')->assertNotFound();
        $this->actingAs($individual)->get('/individual/onboarding/risk')->assertNotFound();
        $this->actingAs($individual)->get('/individual/onboarding/unknown')->assertNotFound();
    }

    public function test_a_later_step_cannot_be_opened_before_the_earlier_ones_are_done(): void
    {
        $individual = $this->individualAt('profile');

        $this->actingAs($individual)->get('/individual/onboarding/documents')->assertRedirect('/individual/onboarding/address');
        $this->actingAs($individual)->get('/individual/onboarding/review')->assertRedirect('/individual/onboarding/address');
    }

    public function test_a_save_for_a_step_not_reached_yet_goes_back_to_the_current_step(): void
    {
        $individual = User::factory()->individual()->create();

        $this->actingAs($individual)->put('/individual/onboarding/address', [
            'address_house' => 'H. Sea Breeze', 'address_road' => 'Majeedhee Magu', 'atoll_id' => 1, 'island_id' => 1, 'postcode' => '20026',
        ])->assertRedirect('/individual/onboarding/profile');

        $this->assertNull($individual->fresh()->borrowerProfile);
    }

    public function test_earlier_steps_can_be_reopened_and_edited_until_verification(): void
    {
        $individual = $this->individualAt('submitted');

        $this->actingAs($individual)->get('/individual/onboarding/profile')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('wizard.locked', false)
                ->where('wizard.steps.0.done', true)
                ->where('wizard.steps.2.href', route('individual.onboarding.show', 'documents'))
            );

        $this->actingAs($individual)->put('/individual/onboarding/profile', [
            'phone' => '7771234', 'national_id_no' => 'A111111',
        ])->assertSessionHasNoErrors()->assertRedirect('/individual/onboarding/address');

        $this->assertSame('+960 7771234', $individual->fresh()->borrowerProfile->phone);
    }

    public function test_every_save_moves_on_to_the_next_step_inside_the_wizard(): void
    {
        $individual = User::factory()->individual()->create();
        $this->actingAs($individual);

        $this->put('/individual/onboarding/profile', ['phone' => '9601234', 'national_id_no' => 'A246810'])
            ->assertRedirect('/individual/onboarding/address');
        // The identity is saved on the borrower profile, typed by the account (ACCOUNTS-1).
        $this->assertSame('individual', $individual->fresh()->borrowerProfile->borrower_type);

        $male = Island::where('name', 'Malé')->sole();
        $this->put('/individual/onboarding/address', [
            'address_house' => 'G. Coral View', 'address_road' => 'Nirolhu Magu', 'atoll_id' => $male->atoll_id, 'island_id' => $male->id, 'postcode' => '20026',
        ])->assertRedirect('/individual/onboarding/documents');

        $this->fillSlots($individual);
        $this->put('/individual/onboarding/documents')->assertRedirect('/individual/onboarding/review');

        $this->post('/individual/onboarding/submit')->assertRedirect('/individual/onboarding/review');
        $this->assertNotNull($individual->fresh()->verification_submitted_at);
    }

    public function test_a_verified_account_is_sent_to_update_kyc_and_can_save_no_step(): void
    {
        // PB-62: once verified, account setup becomes Update KYC.
        $individual = $this->onboardedBorrower(['status' => 'verified', 'kyc_reviewed_at' => now()]);

        $this->actingAs($individual)->get('/individual/onboarding')->assertRedirect('/individual/kyc');
        $this->actingAs($individual)->get('/individual/onboarding/address')->assertRedirect('/individual/kyc');
        $this->actingAs($individual)->get('/individual/onboarding/review')->assertRedirect('/individual/kyc');

        $this->actingAs($individual)->put('/individual/onboarding/address', [])->assertForbidden();
        $this->actingAs($individual)->put('/individual/onboarding/profile', [])->assertForbidden();
        $this->actingAs($individual)->post('/individual/onboarding/documents', [])->assertForbidden();
        $this->actingAs($individual)->post('/individual/onboarding/submit')->assertForbidden();
    }

    public function test_the_old_profile_and_documents_addresses_open_the_matching_step(): void
    {
        $individual = $this->individualAt('address');

        $this->actingAs($individual)->get('/individual/profile')->assertRedirect('/individual/onboarding/profile');
        $this->actingAs($individual)->get('/individual/documents')->assertRedirect('/individual/onboarding/documents');
        // The investor portal's and an Individual's old borrower addresses land in the same place.
        $this->actingAs($individual)->get('/investor/onboarding/documents')->assertRedirect('/individual/onboarding/documents');
        $this->actingAs($individual)->get('/investor/onboarding/risk')->assertRedirect('/individual/start-investing');
        $this->actingAs($individual)->get('/borrower/onboarding/address')->assertRedirect('/individual/onboarding/address');
    }

    public function test_the_portal_shows_the_wizard_steps_and_where_to_continue(): void
    {
        $individual = $this->individualAt('profile');

        $this->actingAs($individual)->get('/individual')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Individual/Portal')
                ->where('onboarding.continueUrl', route('individual.onboarding.show', 'address'))
                ->where('onboarding.steps.0.done', true)
                ->where('onboarding.steps.1.done', false)
                // No dashboard sections before verification.
                ->where('investing', null)
                ->where('borrowing', null)
            );
    }

    /**
     * Every wizard route, for an account that must be refused: [account state, method, url].
     *
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function otherAccounts(): array
    {
        $cases = [];
        foreach (['individual' => 'sme', 'borrower' => 'investor'] as $portal => $intruder) {
            foreach ([
                ['put', "/{$portal}/onboarding/profile"],
                ['put', "/{$portal}/onboarding/address"],
                ['post', "/{$portal}/onboarding/documents"],
                ['put', "/{$portal}/onboarding/documents"],
                ['post', "/{$portal}/onboarding/submit"],
            ] as [$method, $url]) {
                $cases["{$intruder} {$method} {$url}"] = [$intruder, $method, $url];
                $cases["admin {$method} {$url}"] = ['admin', $method, $url];
            }
            $cases["admin get /{$portal}/onboarding"] = ['admin', 'get', "/{$portal}/onboarding"];
        }
        $cases['individual put /borrower/onboarding/finances'] = ['borrower', 'put', '/borrower/onboarding/finances'];

        return $cases;
    }

    #[DataProvider('otherAccounts')]
    public function test_each_account_type_can_only_use_its_own_wizard(string $state, string $method, string $url): void
    {
        $this->actingAs(User::factory()->{$state}()->create())->{$method}($url)->assertForbidden();
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        foreach (['/borrower/onboarding', '/individual/onboarding/profile'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
        $this->post('/individual/onboarding/submit')->assertRedirect('/login');
    }

    /**
     * An Individual who has got as far as $progress.
     */
    private function individualAt(string $progress): User
    {
        if ($progress === 'documents') {
            return $this->onboardedBorrower(submitted: false);
        }
        if ($progress === 'submitted') {
            return $this->onboardedBorrower();
        }

        $individual = User::factory()->individual()->create();
        $profile = match ($progress) {
            'nothing' => null,
            'profile' => BorrowerProfile::factory()->individual()->withoutFinances()->withoutAddress(),
            'address' => BorrowerProfile::factory()->individual()->withoutFinances(),
        };
        $profile?->for($individual)->create();

        return $individual;
    }
}
