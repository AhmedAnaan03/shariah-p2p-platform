<?php

namespace Tests\Feature\Legal;

use App\Models\InvestorProfile;
use App\Models\LegalAcceptance;
use App\Models\User;
use App\Support\Legal\LegalDocuments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * PB-67: the Privacy Policy and Risk Disclosure are published as 1.1, describing both risk
 * models (LendingClub for individuals, the SBA business-loan data for SMEs, with its CC BY-SA
 * attribution). Someone who accepted 1.0 is asked to accept 1.1 before going on; the 1.0 files
 * stay as they were published.
 */
class BusinessModelLegalUpdateTest extends TestCase
{
    use RefreshDatabase;

    /**
     * An investor who accepted every document at 1.0, before PB-67.
     */
    private function acceptedOnePointZero(): User
    {
        $user = User::factory()->investor()->verified()->create();
        InvestorProfile::factory()->for($user)->create(['risk_acknowledged_at' => now()]);
        foreach ([LegalDocuments::TERMS => 'registration', LegalDocuments::PRIVACY => 'registration', LegalDocuments::RISK => 'start_investing'] as $slug => $source) {
            LegalAcceptance::create(['user_id' => $user->id, 'document' => $slug, 'version' => '1.0', 'accepted_at' => now()->subDays(3), 'source' => $source]);
        }

        return $user;
    }

    public function test_tc_67_l01_the_two_documents_are_at_1_1_and_the_terms_unchanged(): void
    {
        // PB-69 has since published the Privacy Policy as 1.2; 1.1 stays, like 1.0.
        $this->assertSame('1.2', LegalDocuments::version(LegalDocuments::PRIVACY));
        $this->assertFileExists(resource_path('legal/privacy-1.1.md'));
        $this->assertSame('1.1', LegalDocuments::version(LegalDocuments::RISK));
        $this->assertSame('1.0', LegalDocuments::version(LegalDocuments::TERMS));
        // Never edited once published: 1.0 is still there, word for word.
        $this->assertFileExists(resource_path('legal/privacy-1.0.md'));
        $this->assertFileExists(resource_path('legal/risk_disclosure-1.0.md'));
    }

    public function test_tc_67_l02_someone_who_accepted_1_0_is_asked_to_accept_both_new_versions(): void
    {
        $user = $this->acceptedOnePointZero();

        $this->actingAs($user)->get('/individual')->assertRedirect('/legal/accept');
        $this->actingAs($user)->get('/legal/accept')->assertInertia(fn (Assert $page) => $page
            ->has('documents', 2)
            ->where('documents.0.slug', 'privacy')
            ->where('documents.0.version', '1.2') // PB-69
            ->where('documents.1.slug', 'risk_disclosure')
            ->where('documents.1.version', '1.1'));
    }

    public function test_tc_67_l03_accepting_records_1_1_and_lets_them_carry_on(): void
    {
        $user = $this->acceptedOnePointZero();

        $this->actingAs($user)->post('/legal/accept')->assertRedirect();

        // The Privacy Policy is at 1.2 since PB-69.
        $this->assertSame(['privacy' => '1.2', 'risk_disclosure' => '1.1'], LegalAcceptance::where(['user_id' => $user->id, 'source' => 'update'])->orderBy('document')->pluck('version', 'document')->all());
        $this->assertSame(3, LegalAcceptance::where(['user_id' => $user->id, 'version' => '1.0'])->count(), 'The 1.0 acceptances are kept.');
        $this->actingAs($user)->get('/individual')->assertOk();
    }

    public function test_tc_67_l04_the_risk_disclosure_names_both_models_and_the_attribution(): void
    {
        $this->get('/risk-disclosure')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('document.text', fn (string $html) => str_contains($html, 'LendingClub')
                && str_contains($html, 'US Small Business Administration')
                && str_contains($html, 'Min Li, Amy Mickel and Stanley Taylor (2018)')
                && str_contains($html, 'CC BY-SA 4.0')
                && str_contains($html, 'Indicative only')
                && str_contains($html, 'MVR 15.42')));
    }

    public function test_tc_67_l05_the_privacy_policy_lists_what_the_business_model_receives(): void
    {
        $this->get('/privacy')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('document.text', fn (string $html) => str_contains($html, 'its number of employees and whether it is part of a franchise')
                && str_contains($html, 'location (Malé or an atoll) is not sent')
                && str_contains($html, 'CC BY-SA 4.0')));
    }

    public function test_tc_67_l06_the_new_text_never_says_guaranteed(): void
    {
        // The SBA's loans were government-guaranteed, but the documents say "backed": no page
        // says "guaranteed", whatever the mode.
        foreach (['privacy-1.1.md', 'risk_disclosure-1.1.md'] as $file) {
            $this->assertStringNotContainsStringIgnoringCase('guarantee', (string) file_get_contents(resource_path("legal/{$file}")), $file);
        }
    }
}
