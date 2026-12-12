<?php

namespace Tests\Feature\Borrower;

use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\KycDocument;
use App\Models\KycUpdate;
use App\Models\User;
use App\Services\KycDocumentStore;
use App\Support\FinancingGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\GivesCreditReports;
use Tests\TestCase;

/**
 * fix/financing-gate, found in UAT: a verified Individual saw "Your account must be verified"
 * on the financing pages, with a link back to Overview. Each state the gate can block on is
 * checked three ways: the gate's own answer (state, message, button), the page the user
 * actually sees, and the policy behind the form. A verified account is never told to verify,
 * and no button goes to Overview.
 */
class FinancingGateTest extends TestCase
{
    use GivesCreditReports;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-12 10:00:00');
        Storage::fake(KycDocumentStore::DISK);
    }

    /** A verified Individual with borrowing on and nothing missing. */
    private function readyIndividual(): User
    {
        $user = BorrowerProfile::factory()->individual()->create()->user;
        $user->forceFill(['status' => 'verified', 'kyc_reviewed_at' => now(), 'borrowing_enabled_at' => now()])->save();
        self::giveCreditReport($user);

        return $user->fresh();
    }

    /** A verified Individual with borrowing off: the UAT case. */
    private function verifiedWithBorrowingOff(): User
    {
        // Every Individual has a profile from account setup (their identity details).
        $user = BorrowerProfile::factory()->individual()->create()->user;
        $user->forceFill(['status' => 'verified', 'kyc_reviewed_at' => now(), 'investing_enabled_at' => now(), 'borrowing_enabled_at' => null])->save();

        return $user->fresh();
    }

    /** The gate's answer, checked against the state, the start of the message and the button's target. */
    private function assertGate(User $user, string $state, string $messageStart, ?string $href): array
    {
        $block = FinancingGate::check($user->fresh());

        $this->assertNotNull($block, "expected the gate to block with {$state}");
        $this->assertSame($state, $block['state']);
        $this->assertStringStartsWith($messageStart, $block['message']);
        $this->assertSame($href, $block['action']['href'] ?? null);
        // Never back to Overview.
        $this->assertNotContains($block['action']['href'] ?? null, [route('individual.portal'), route('borrower.portal')]);
        // "Verify" only to an account whose identity isn't verified.
        if ($user->fresh()->status === 'verified') {
            $this->assertStringNotContainsStringIgnoringCase('verif', $block['message'].' '.($block['action']['label'] ?? ''));
        }

        // The policy behind the form refuses with the same state and words.
        $response = Gate::forUser($user->fresh())->inspect('create', Campaign::class);
        $this->assertFalse($response->allowed());
        $this->assertSame([$state, $block['message']], [$response->code(), $response->message()]);

        return $block;
    }

    /** With borrowing on: the request list and the new-request page both show the block. */
    private function assertPagesShow(User $user, array $block): void
    {
        foreach (['/borrower/campaigns' => 'Borrower/Campaigns/Index', '/borrower/campaigns/create' => 'Borrower/Campaigns/Create'] as $url => $component) {
            $this->actingAs($user)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
                ->component($component)
                ->where('blocked', $block));
        }
    }

    /** With borrowing off: the financing pages show the "Apply for financing" screen. */
    private function screen(User $user): Assert
    {
        $captured = null;
        $this->actingAs($user)->get('/borrower/campaigns')->assertOk()
            ->assertInertia(function (Assert $page) use (&$captured) {
                $page->component('Individual/SideLocked');
                $captured = $page;
            });

        return $captured;
    }

    // ---- Identity -----------------------------------------------------------------------------

    public function test_tc_fg_01_account_setup_not_finished(): void
    {
        $user = User::factory()->borrower()->create(['status' => 'pending_verification']);

        $this->assertGate($user, FinancingGate::NOT_VERIFIED, 'Your account isn’t verified yet. Finish your account setup', route('individual.onboarding'));
        $this->actingAs($user)->get('/borrower/campaigns')->assertInertia(fn (Assert $page) => $page
            ->where('blocked.action', ['label' => 'Finish account setup', 'href' => route('individual.onboarding')]));
    }

    public function test_tc_fg_02_account_setup_sent_back_by_an_administrator(): void
    {
        $user = User::factory()->sme()->create(['status' => 'rejected']);

        $this->assertGate($user, FinancingGate::NOT_VERIFIED, 'Your account isn’t verified yet: an administrator asked you to change something', route('borrower.onboarding'));
    }

    public function test_tc_fg_03_verification_pending(): void
    {
        $user = User::factory()->sme()->submitted()->create(['status' => 'pending_verification']);

        $this->assertGate($user, FinancingGate::VERIFICATION_PENDING, 'Your identity is being checked.', route('borrower.onboarding'));
        $this->actingAs($user)->get('/borrower/campaigns')->assertInertia(fn (Assert $page) => $page
            ->where('blocked.action.label', 'See your account setup'));
    }

    // ---- Borrowing off (an Individual) ----------------------------------------------------------

    public function test_tc_fg_04_the_uat_case_verified_with_borrowing_off(): void
    {
        $user = $this->verifiedWithBorrowingOff();

        $this->assertGate($user, FinancingGate::BORROWING_OFF, 'Borrowing isn’t switched on yet. Apply for financing', route('individual.apply-for-financing'));

        // Every financing page shows the "Apply for financing" screen: it says borrowing isn't
        // on, and its one button goes straight to the application. No "verify", no Overview.
        foreach (['/borrower/campaigns', '/borrower/campaigns/create'] as $url) {
            $this->actingAs($user)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
                ->component('Individual/SideLocked')
                ->where('description', fn (string $text) => str_starts_with($text, 'Borrowing isn’t switched on yet.') && ! str_contains(strtolower($text), 'verif'))
                ->where('actionLabel', 'Apply for financing')
                ->where('actionUrl', route('individual.apply-for-financing'))
                ->where('notice', null));
        }
        // The application form itself opens.
        $this->actingAs($user)->get('/individual/apply-for-financing')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Individual/ApplyForFinancing'));
        // And the account menu's badge says Verified: it only ever means the identity check.
        $this->actingAs($user)->get('/individual')->assertInertia(fn (Assert $page) => $page->where('auth.user.status', 'verified'));
    }

    public function test_tc_fg_05_the_overview_tile_keeps_its_invitation(): void
    {
        $user = $this->verifiedWithBorrowingOff();

        $this->actingAs($user)->get('/individual')->assertInertia(fn (Assert $page) => $page
            ->where('dashboard.start.borrow.actionUrl', route('individual.apply-for-financing'))
            ->where('dashboard.start.borrow.description', fn (string $text) => str_starts_with($text, 'Raise financing')));
    }

    public function test_tc_fg_06_application_pending(): void
    {
        $user = $this->verifiedWithBorrowingOff();
        $user->kycUpdates()->forceCreate(['kind' => KycUpdate::KIND_FINANCING, 'submitted_at' => now()]);

        $this->assertGate($user, FinancingGate::APPLICATION_PENDING, 'Your financing application is with an administrator.', route('individual.kyc.show'));
        $this->screen($user)->where('notice.message', fn (string $m) => str_starts_with($m, 'Your financing application is with an administrator.'))
            ->where('notice.linkUrl', route('individual.kyc.show'))
            ->where('actionUrl', null);
    }

    public function test_tc_fg_07_application_rejected_with_the_reason_and_apply_again(): void
    {
        $user = $this->verifiedWithBorrowingOff();
        $user->kycUpdates()->forceCreate(['kind' => KycUpdate::KIND_FINANCING, 'submitted_at' => now()->subDay(),
            'status' => KycUpdate::STATUS_REJECTED, 'reviewed_at' => now(), 'reason' => 'The name on the credit report isn’t yours']);

        $block = $this->assertGate($user, FinancingGate::APPLICATION_REJECTED, 'Your last financing application wasn’t approved', route('individual.apply-for-financing'));
        $this->assertStringContainsString('“The name on the credit report isn’t yours.”', $block['message']);

        $this->screen($user)->where('description', $block['message'])
            ->where('actionLabel', 'Apply again')
            ->where('actionUrl', route('individual.apply-for-financing'))
            ->where('notice', null);
    }

    public function test_tc_fg_08_another_change_to_their_details_waiting(): void
    {
        $user = $this->verifiedWithBorrowingOff();
        $user->kycUpdates()->forceCreate(['kind' => KycUpdate::KIND_UPDATE, 'submitted_at' => now()]);

        $this->assertGate($user, FinancingGate::KYC_CHANGE_PENDING, 'You have changes to your details waiting', route('individual.kyc.show'));
        $this->screen($user)->where('notice.linkLabel', 'See your changes');
    }

    // ---- Borrowing on, something else missing ---------------------------------------------------

    public function test_tc_fg_09_under_18_has_no_button(): void
    {
        $user = $this->readyIndividual();
        $user->forceFill(['age_restricted_at' => now()])->save();

        $block = FinancingGate::check($user->fresh());
        $this->assertSame([FinancingGate::AGE_RESTRICTED, null], [$block['state'], $block['action']]);
        $this->assertPagesShow($user->fresh(), $block);
    }

    public function test_tc_fg_10_date_of_birth_missing(): void
    {
        $user = $this->readyIndividual();
        $user->forceFill(['date_of_birth' => null])->save();

        $block = $this->assertGate($user, FinancingGate::DATE_OF_BIRTH_MISSING, 'Your date of birth is missing.', route('account.date-of-birth'));
        $this->assertPagesShow($user->fresh(), $block);
    }

    public function test_tc_fg_11_financial_profile_missing(): void
    {
        $user = $this->readyIndividual();
        $user->borrowerProfile->update(array_fill_keys(BorrowerProfile::FINANCIAL_FIELDS, null));

        $block = $this->assertGate($user, FinancingGate::FINANCES_MISSING, 'Your financial profile is missing.', route('individual.kyc.edit', 'finances'));
        $this->assertPagesShow($user->fresh(), $block);
    }

    public function test_tc_fg_12_kyc_review_overdue(): void
    {
        $user = $this->readyIndividual();
        $user->forceFill(['kyc_reviewed_at' => now()->subDays(120)])->save();

        $block = $this->assertGate($user, FinancingGate::KYC_REVIEW_OVERDUE, 'Your KYC review is overdue', route('individual.kyc.show'));
        // The UAT symptom: the request list said "must be verified" and linked to Overview.
        $this->actingAs($user->fresh())->get('/borrower/campaigns')->assertInertia(fn (Assert $page) => $page
            ->where('canCreate', false)
            ->where('blocked.action', ['label' => 'Go to Update KYC', 'href' => route('individual.kyc.show')]));
        $this->assertPagesShow($user->fresh(), $block);
    }

    public function test_tc_fg_13_sme_business_figures_missing(): void
    {
        $user = BorrowerProfile::factory()->withoutBusinessFigures()->create()->user;
        $user->forceFill(['status' => 'verified', 'kyc_reviewed_at' => now()])->save();

        $block = $this->assertGate($user, FinancingGate::BUSINESS_FIGURES_MISSING, 'Add your business’s figures', route('borrower.kyc.edit', 'business'));
        $this->assertPagesShow($user->fresh(), $block);
    }

    public function test_tc_fg_14_credit_report_missing(): void
    {
        $user = $this->readyIndividual();
        KycDocument::where('user_id', $user->id)->where('document_type', KycDocument::TYPE_CREDIT_REPORT)->update(['replaced_at' => now()]);

        $block = $this->assertGate($user, FinancingGate::CREDIT_REPORT_MISSING, 'Your MMA credit report is missing.', route('individual.kyc.edit', 'documents'));
        $this->assertPagesShow($user->fresh(), $block);
    }

    public function test_tc_fg_15_credit_report_waiting_for_an_administrator(): void
    {
        $user = $this->readyIndividual();
        KycDocument::where('user_id', $user->id)->where('document_type', KycDocument::TYPE_CREDIT_REPORT)->update(['replaced_at' => now()]);
        $update = $user->kycUpdates()->forceCreate(['kind' => KycUpdate::KIND_UPDATE, 'submitted_at' => now()]);
        KycDocument::factory()->ofType(KycDocument::TYPE_CREDIT_REPORT)->for($user)->create(['kyc_update_id' => $update->id]);

        $block = $this->assertGate($user, FinancingGate::CREDIT_REPORT_WAITING, 'Your new MMA credit report is waiting for an administrator.', route('individual.kyc.show'));
        $this->assertPagesShow($user->fresh(), $block);
    }

    public function test_tc_fg_16_credit_report_older_than_90_days(): void
    {
        $user = $this->readyIndividual();
        self::giveCreditReport($user, now()->subDays(91)->toDateString());

        $block = $this->assertGate($user, FinancingGate::CREDIT_REPORT_STALE, 'Upload a recent credit report.', route('individual.kyc.edit', 'documents'));
        $this->assertPagesShow($user->fresh(), $block);
    }

    public function test_tc_fg_17_nothing_missing(): void
    {
        $user = $this->readyIndividual();

        $this->assertNull(FinancingGate::check($user));
        $this->assertTrue(Gate::forUser($user)->allows('create', Campaign::class));
        $this->actingAs($user)->get('/borrower/campaigns')->assertInertia(fn (Assert $page) => $page
            ->where('canCreate', true)->where('blocked', null));
    }
}
