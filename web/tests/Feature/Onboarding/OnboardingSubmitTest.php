<?php

namespace Tests\Feature\Onboarding;

use App\Models\AuditLog;
use App\Models\BorrowerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesOnboardedUsers;
use Tests\TestCase;

/**
 * PB-53: the review step and "Submit for verification", which is what puts an account in the
 * admin queue. A rejected account fixes its details and submits again.
 */
class OnboardingSubmitTest extends TestCase
{
    use CreatesOnboardedUsers, RefreshDatabase;

    public function test_the_review_step_shows_what_the_administrator_will_check(): void
    {
        $borrower = $this->onboardedBorrower(submitted: false);

        $this->actingAs($borrower)->get('/individual/onboarding/review')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Onboarding/Review')
                ->where('complete', true)
                ->where('submittedAt', null)
                ->has('documents', 2) // an Individual's ID and proof of address
                ->where('details', fn ($details) => collect($details)->pluck('label')->contains('Address'))
                ->where('editLinks.address', route('individual.onboarding.show', 'address'))
                ->where('submitUrl', route('individual.onboarding.submit'))
            );
    }

    public function test_submitting_a_complete_account_sends_it_for_verification(): void
    {
        Carbon::setTestNow('2026-11-19 09:00:00');
        $borrower = $this->onboardedBorrower(submitted: false);

        $this->actingAs($borrower)->post('/individual/onboarding/submit')
            ->assertRedirect('/individual/onboarding/review')
            ->assertSessionHas('status', 'Submitted. An administrator will check your details and documents, usually within two working days.');

        $this->assertTrue($borrower->fresh()->verification_submitted_at->equalTo(now()));
        $entry = AuditLog::sole();
        $this->assertSame('user.submitted_for_verification', $entry->action);
        $this->assertSame(['resubmitted_after_rejection' => false], $entry->details);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/admin/verifications')
            ->assertInertia(fn (Assert $page) => $page->has('applicants.data', 1)->where('applicants.data.0.id', $borrower->id));
    }

    public function test_an_incomplete_account_cannot_be_submitted(): void
    {
        $borrower = User::factory()->individual()->create();
        BorrowerProfile::factory()->individual()->withoutFinances()->for($borrower)->create(); // no documents

        $this->actingAs($borrower)->post('/individual/onboarding/submit')
            ->assertRedirect('/individual/onboarding/documents')
            ->assertSessionHasErrors(['submit' => 'Finish this step before you submit your account for verification.']);

        $this->assertNull($borrower->fresh()->verification_submitted_at);
        $this->assertSame(0, AuditLog::count());
    }

    public function test_an_account_with_nothing_saved_cannot_be_submitted(): void
    {
        $borrower = User::factory()->individual()->create();

        $this->actingAs($borrower)->post('/individual/onboarding/submit')->assertRedirect('/individual/onboarding/profile');

        $this->assertNull($borrower->fresh()->verification_submitted_at);
    }

    public function test_an_individual_submits_without_any_risk_acknowledgement_or_finances(): void
    {
        // ACCOUNTS-1: both come after verification, with Start investing and Apply for financing.
        $individual = $this->onboardedBorrower(submitted: false);

        $this->actingAs($individual)->post('/individual/onboarding/submit')->assertSessionHasNoErrors();

        $this->assertNotNull($individual->fresh()->verification_submitted_at);
        $this->assertNull($individual->investorProfile);
    }

    public function test_an_sme_must_give_its_finances_before_submitting(): void
    {
        $sme = $this->onboardedBorrower(submitted: false, sme: true);
        $sme->borrowerProfile->update(['monthly_income' => null]);

        $this->actingAs($sme)->post('/borrower/onboarding/submit')->assertRedirect('/borrower/onboarding/finances');

        $this->assertNull($sme->fresh()->verification_submitted_at);
    }

    public function test_a_rejected_account_goes_back_to_the_queue_only_when_submitted_again(): void
    {
        $borrower = $this->onboardedBorrower(['status' => 'rejected', 'status_reason' => 'ID is blurred.', 'verification_submitted_at' => null]);

        $this->actingAs($borrower)->post('/individual/onboarding/submit')->assertSessionHasNoErrors();

        $borrower->refresh();
        $this->assertSame('pending_verification', $borrower->status);
        $this->assertNull($borrower->status_reason);
        $this->assertNotNull($borrower->verification_submitted_at);
        $this->assertSame(['resubmitted_after_rejection' => true], AuditLog::sole()->details);
    }

    public function test_after_submitting_the_review_step_shows_the_account_is_waiting(): void
    {
        $borrower = $this->onboardedBorrower();

        $this->actingAs($borrower)->get('/individual/onboarding')->assertRedirect('/individual/onboarding/review');
        $this->actingAs($borrower)->get('/individual/onboarding/review')
            ->assertInertia(fn (Assert $page) => $page
                ->where('status', 'pending_verification')
                ->whereNot('submittedAt', null)
                ->where('wizard.steps.3.done', true) // review, the fourth of an Individual's four steps
            );
    }
}
