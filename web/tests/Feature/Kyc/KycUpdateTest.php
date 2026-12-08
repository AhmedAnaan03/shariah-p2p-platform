<?php

namespace Tests\Feature\Kyc;

use App\Models\AuditLog;
use App\Models\BorrowerProfile;
use App\Models\InvestorProfile;
use App\Models\KycDocument;
use App\Models\KycUpdate;
use App\Models\User;
use App\Notifications\KycUpdateDecided;
use App\Services\KycDocumentStore;
use App\Services\KycUpdateService;
use App\Support\KycReview;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MakesKycFiles;
use Tests\TestCase;

/**
 * PB-62: Update KYC. A verified user's change becomes a pending update for an administrator;
 * the verified details stay in force until it is approved, and stay as they were if it is
 * rejected. The one-click confirmation renews the review with no review (an SME sends its bank
 * statements, which are checked first).
 */
class KycUpdateTest extends TestCase
{
    use MakesKycFiles, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-26 05:00:00');
        Storage::fake(KycDocumentStore::DISK);
        Notification::fake();
        $this->admin = User::factory()->admin()->create();
    }

    private function borrower(bool $sme = false, int $reviewedDaysAgo = 30): User
    {
        $user = User::factory()->borrower()->verified()->kycReviewedDaysAgo($reviewedDaysAgo)->create();
        ($sme ? BorrowerProfile::factory() : BorrowerProfile::factory()->individual())->for($user)->create([
            'phone' => '+9607771234', 'national_id_no' => 'A123456', 'monthly_income' => 40_000,
            'monthly_debt_repayments' => 2_000, 'employment_years' => 5, 'housing' => 'rent',
            'open_credit_lines' => 1, 'late_payments_2y' => 0, 'public_records' => 0,
        ]);

        return $user->fresh();
    }

    private function investor(int $reviewedDaysAgo = 30): User
    {
        $user = User::factory()->investor()->verified()->kycReviewedDaysAgo($reviewedDaysAgo)->create();
        InvestorProfile::factory()->for($user)->create(['phone' => '+9609601234', 'national_id_no' => 'A654321', 'risk_acknowledged_at' => now()]);

        return $user->fresh();
    }

    /**
     * @return array<string, string>
     */
    private function finances(array $change = []): array
    {
        return [
            'monthly_income' => '40000', 'monthly_debt_repayments' => '2000', 'employment_years' => '5', 'housing' => 'rent',
            'open_credit_lines' => '1', 'late_payments_2y' => '0', 'public_records' => '0', ...$change,
        ];
    }

    private function decide(KycUpdate $update, string $decision, ?string $reason = null)
    {
        return $this->actingAs($this->admin)->post("/admin/kyc-updates/{$update->id}/decision", array_filter(['decision' => $decision, 'reason' => $reason]));
    }

    // ---- The page -------------------------------------------------------------------------------

    public function test_a_verified_borrower_sees_update_kyc_with_their_verified_details_and_platform_figures(): void
    {
        // TC-62-K01
        $borrower = $this->borrower(sme: true);

        $this->actingAs($borrower)->get('/borrower/kyc')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Kyc/Show')
                ->where('review.state', KycReview::CURRENT)
                ->where('review.periodDays', 90)
                ->where('sections', fn ($sections) => collect($sections)->pluck('key')->all() === ['details', 'address', 'finances', 'business'])
                ->where('sections.2.rows.0', ['field' => 'monthly_income', 'label' => 'Monthly income before tax', 'value' => 'MVR 40,000.00', 'mono' => true])
                ->where('activity.investing', null)
                ->has('activity.borrowing', fn (Assert $activity) => $activity
                    ->where('monthlyCommitments', '0.00')
                    ->where('outstanding', '0.00')
                    ->where('outstandingNote', 'Nothing is being paid back on this platform yet.')
                    ->where('totalFinanced', '0.00')
                    ->where('paymentsDue', 0)
                    ->where('paidOnTime', 0))
                ->where('pending', null));
    }

    public function test_an_investor_has_no_finances_section_and_sees_their_own_activity(): void
    {
        // TC-62-K02
        $this->actingAs($this->investor())->get('/individual/kyc')
            ->assertInertia(fn (Assert $page) => $page
                ->where('review.periodDays', 365)
                ->where('sections', fn ($sections) => collect($sections)->pluck('key')->all() === ['details', 'address'])
                ->where('activity.borrowing', null)
                ->has('activity.investing', fn (Assert $activity) => $activity->hasAll(['totalInvested', 'heldInEscrow', 'capitalOut', 'returnsReceived'])));

        $this->actingAs($this->investor())->get('/individual/kyc/finances')->assertNotFound();
    }

    public function test_an_account_not_verified_yet_stays_in_account_setup(): void
    {
        // TC-62-K03
        $pending = User::factory()->individual()->create();
        BorrowerProfile::factory()->individual()->for($pending)->create();

        $this->actingAs($pending)->get('/individual/kyc')->assertRedirect('/individual/onboarding');
        $this->actingAs($pending)->put('/individual/kyc/details', ['phone' => '7771234', 'national_id_no' => 'A111111'])->assertForbidden();
        // No finances section at all until borrowing is on.
        $this->actingAs($pending)->put('/individual/kyc/finances', $this->finances())->assertNotFound();
    }

    public function test_only_the_signed_in_users_own_role_reaches_update_kyc(): void
    {
        // TC-62-K04: account gates (ACCOUNTS-1). Another portal's Update KYC sends the user to
        // their own; its forms are refused; an administrator has none.
        $this->actingAs($this->borrower(sme: true))->get('/individual/kyc')->assertRedirect('/borrower/kyc');
        $this->actingAs($this->borrower())->get('/borrower/kyc')->assertRedirect('/individual/kyc');
        $this->actingAs($this->borrower(sme: true))->put('/individual/kyc/details', [])->assertForbidden();
        $this->actingAs($this->investor())->put('/borrower/kyc/details', [])->assertForbidden();
        $this->actingAs($this->admin)->get('/individual/kyc')->assertForbidden();
        $this->actingAs($this->admin)->get('/borrower/kyc')->assertForbidden();
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->get('/individual/kyc')->assertRedirect('/login');
        $this->get('/admin/kyc-updates')->assertRedirect('/login');
    }

    // ---- Changes wait for review ------------------------------------------------------------------

    public function test_a_change_to_the_finances_becomes_a_pending_update_and_the_verified_figures_stay(): void
    {
        // TC-62-K05
        $borrower = $this->borrower();

        $this->actingAs($borrower)->put('/individual/kyc/finances', $this->finances(['monthly_income' => '55000']))
            ->assertRedirect('/individual/kyc')
            ->assertSessionHas('status', 'Your changes have been sent for review. Your verified details stay in force until an administrator approves them.');

        $borrower->refresh();
        $this->assertSame('verified', $borrower->status);
        $this->assertSame('40000.00', $borrower->borrowerProfile->monthly_income, 'The verified figure is still in force.');
        $update = $borrower->pendingKycUpdate;
        $this->assertSame(['monthly_income' => ['old' => '40000.00', 'new' => '55000.00']], $update->changeList());
        $this->assertDatabaseHas('audit_logs', ['action' => 'kyc.update_submitted', 'subject_id' => $borrower->id]);
    }

    public function test_changes_are_stored_encrypted(): void
    {
        // TC-62-K06: the update can hold the national ID number, so it is encrypted at rest.
        $borrower = $this->borrower();
        $this->actingAs($borrower)->put('/individual/kyc/details', ['phone' => '7771234', 'national_id_no' => 'A999999']);

        $raw = DB::table('kyc_updates')->value('proposed_changes');
        $this->assertStringNotContainsString('A999999', $raw);
        $this->assertSame('A999999', KycUpdate::sole()->changeList()['national_id_no']['new']);
    }

    public function test_more_changes_join_the_same_pending_update_and_keep_the_verified_old_value(): void
    {
        // TC-62-K07: one pending update per user.
        $borrower = $this->borrower();
        $this->actingAs($borrower)->put('/individual/kyc/finances', $this->finances(['monthly_income' => '55000']));
        $this->actingAs($borrower)->put('/individual/kyc/finances', $this->finances(['monthly_income' => '60000', 'housing' => 'own']));

        $update = KycUpdate::sole();
        $this->assertSame(['old' => '40000.00', 'new' => '60000.00'], $update->changeList()['monthly_income']);
        $this->assertSame(['old' => 'rent', 'new' => 'own'], $update->changeList()['housing']);
    }

    public function test_changing_a_value_back_takes_it_out_and_an_empty_update_is_withdrawn(): void
    {
        // TC-62-K08
        $borrower = $this->borrower();
        $this->actingAs($borrower)->put('/individual/kyc/finances', $this->finances(['monthly_income' => '55000']));
        $this->actingAs($borrower)->put('/individual/kyc/finances', $this->finances());

        $this->assertSame(0, KycUpdate::count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'kyc.update_withdrawn']);
    }

    public function test_saving_the_verified_values_sends_nothing_for_review(): void
    {
        // TC-62-K09
        $borrower = $this->borrower();

        $this->actingAs($borrower)->put('/individual/kyc/finances', $this->finances())
            ->assertSessionHas('status', 'Nothing to review: these are your verified details.');
        $this->assertSame(0, KycUpdate::count());
    }

    public function test_a_new_phone_number_is_saved_at_once_without_review(): void
    {
        // TC-62-K10 (approved plan, Q6).
        $borrower = $this->borrower();

        $this->actingAs($borrower)->put('/individual/kyc/details', ['phone' => '7779876', 'national_id_no' => 'A123456'])
            ->assertSessionHas('status', 'Your phone number has been updated.');

        $this->assertSame('+960 7779876', $borrower->fresh()->borrowerProfile->phone);
        $this->assertSame(0, KycUpdate::count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'kyc.contact_changed']);
    }

    public function test_the_borrower_type_cannot_be_changed_in_update_kyc(): void
    {
        // TC-62-K11
        $borrower = $this->borrower();

        $this->actingAs($borrower)->put('/individual/kyc/details', ['borrower_type' => 'sme', 'phone' => '7771234', 'national_id_no' => 'A123456', 'business_name' => 'New Co'])
            ->assertSessionHasNoErrors();

        $this->assertSame('individual', $borrower->fresh()->borrowerProfile->borrower_type);
        $this->assertSame(0, KycUpdate::count());
    }

    /**
     * @return array<string, array{string, array<string, string>, string, string}>
     */
    public static function invalidChanges(): array
    {
        return [
            'TC-62-K12 income blank' => ['finances', ['monthly_income' => ''], 'monthly_income', 'Enter your monthly income before tax.'],
            'TC-62-K13 income 0' => ['finances', ['monthly_income' => '0'], 'monthly_income', 'Your monthly income must be more than 0.'],
            'TC-62-K14 ID in the wrong format' => ['details', ['phone' => '7771234', 'national_id_no' => '123'], 'national_id_no', 'Enter your ID card number as the letter A and 6 digits, like A123456.'],
            'TC-62-K15 island not in the atoll' => ['address', ['address_house' => 'H. Sea View', 'address_road' => 'Majeedhee Magu', 'atoll_id' => '1', 'island_id' => '999999', 'postcode' => '20026'], 'island_id', ''],
        ];
    }

    #[DataProvider('invalidChanges')]
    public function test_an_invalid_change_is_refused_with_a_clear_message_and_nothing_is_sent(string $section, array $values, string $field, string $message): void
    {
        $borrower = $this->borrower();
        $input = $section === 'finances' ? $this->finances($values) : $values;

        $response = $this->actingAs($borrower)->put("/individual/kyc/{$section}", $input);

        $message === '' ? $response->assertSessionHasErrors($field) : $response->assertSessionHasErrors([$field => $message]);
        $this->assertSame(0, KycUpdate::count());
    }

    // ---- SME business figures (moved from the request form) ----------------------------------------

    /**
     * @return array<string, array{array<string, string>, string, string}>
     */
    public static function invalidBusinessFigures(): array
    {
        return [
            'TC-62-B01 no profit' => [['monthly_profit' => ''], 'monthly_profit', 'Enter your business’s average monthly profit. Enter a loss as a negative number.'],
            'TC-62-B02 profit not a number' => [['monthly_profit' => 'lots'], 'monthly_profit', 'Enter the profit as a number, like 25000, or -5000 for a loss.'],
            'TC-62-B03 negative revenue' => [['revenue_latest_year' => '-1'], 'revenue_latest_year', 'Revenue can’t be negative.'],
            'TC-62-B04 no commitments figure' => [['monthly_business_commitments' => ''], 'monthly_business_commitments', 'Enter what the business pays each month on financing outside this platform. Enter 0 if it has none.'],
            'TC-62-B05 three decimals' => [['revenue_previous_year' => '1.005'], 'revenue_previous_year', 'Enter the amount with at most 2 decimal places.'],
        ];
    }

    #[DataProvider('invalidBusinessFigures')]
    public function test_invalid_business_figures_are_refused_with_a_clear_message(array $change, string $field, string $message): void
    {
        $sme = $this->borrower(sme: true);
        $input = ['monthly_profit' => '20000', 'revenue_latest_year' => '900000', 'revenue_previous_year' => '800000', 'monthly_business_commitments' => '0', 'employees' => '4', 'is_franchise' => false, ...$change];

        $this->actingAs($sme)->put('/borrower/kyc/business', $input)->assertSessionHasErrors([$field => $message]);
        $this->assertSame(0, KycUpdate::count());
    }

    public function test_a_loss_is_accepted_as_a_negative_profit(): void
    {
        // TC-62-B06
        $sme = $this->borrower(sme: true);
        $this->actingAs($sme)->put('/borrower/kyc/business', ['monthly_profit' => '-2500.50', 'revenue_latest_year' => '900000', 'revenue_previous_year' => '800000', 'monthly_business_commitments' => '0', 'employees' => '4', 'is_franchise' => false])
            ->assertSessionHasNoErrors();

        $this->assertSame('-2500.50', KycUpdate::sole()->changeList()['monthly_profit']['new']);
    }

    public function test_an_individual_has_no_business_section(): void
    {
        // TC-62-B07
        $this->actingAs($this->borrower())->get('/individual/kyc/business')->assertNotFound();
        $this->actingAs($this->borrower())->put('/individual/kyc/business', ['monthly_profit' => '1'])->assertNotFound();
    }

    // ---- Documents ---------------------------------------------------------------------------------

    public function test_a_new_document_waits_with_the_update_and_the_verified_one_stays_current(): void
    {
        // TC-62-D01
        $borrower = $this->borrower();
        $verified = KycDocument::factory()->ofType('proof_of_address')->for($borrower)->create(['status' => 'approved']);

        $this->actingAs($borrower)->post('/individual/kyc/documents', ['document_type' => 'proof_of_address', 'upload' => $this->staged($this->pdfFile('new-bill.pdf'), 'proof_of_address')])
            ->assertRedirect('/individual/kyc/documents');

        $current = $borrower->kycDocuments()->where('document_type', 'proof_of_address')->sole();
        $this->assertSame($verified->id, $current->id, 'The verified document is still the current one.');
        $new = KycDocument::where('original_name', 'new-bill.pdf')->sole();
        $this->assertSame('pending', $new->status);
        $this->assertSame([$new->id], $borrower->fresh()->pendingKycUpdate->documentIds());
    }

    public function test_a_document_for_a_slot_the_user_does_not_have_is_refused(): void
    {
        // TC-62-D02
        $this->actingAs($this->investor())->post('/individual/kyc/documents', ['document_type' => 'salary_slip', 'upload' => $this->staged($this->pdfFile(), 'salary_slip')])
            ->assertSessionHasErrors(['document_type' => 'Upload into one of the document slots shown. Other documents are not needed.']);
    }

    // ---- The administrator's decision ----------------------------------------------------------------

    public function test_the_admin_queue_lists_pending_updates_with_old_against_new(): void
    {
        // TC-62-A01
        $borrower = $this->borrower();
        $this->actingAs($borrower)->put('/individual/kyc/finances', $this->finances(['monthly_income' => '55000']));
        $update = KycUpdate::sole();

        $this->actingAs($this->admin)->get('/admin/kyc-updates')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/KycUpdates/Index')
                ->has('updates.data', 1)
                ->where('updates.data.0.summary', 'Monthly income before tax'));

        $this->actingAs($this->admin)->get("/admin/kyc-updates/{$update->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/KycUpdates/Show')
                ->where('changes.0', ['field' => 'monthly_income', 'label' => 'Monthly income before tax', 'old' => 'MVR 40,000.00', 'new' => 'MVR 55,000.00', 'mono' => true])
                ->where('canDecide', true));
    }

    public function test_the_queue_is_searched_and_filtered(): void
    {
        // TC-62-A02: the shared list filters (PB-54).
        $aishath = $this->borrower();
        $aishath->update(['name' => 'Aishath Borrower']);
        $ibrahim = $this->investor();
        $ibrahim->update(['name' => 'Ibrahim Investor']);
        KycUpdate::factory()->for($aishath)->create();
        KycUpdate::factory()->for($ibrahim)->create(['kind' => KycUpdate::KIND_CONFIRMATION]);

        $names = fn (string $query) => collect($this->actingAs($this->admin)->get("/admin/kyc-updates?{$query}")->inertiaProps('updates.data'))->pluck('name')->all();

        $this->assertSame(['Aishath Borrower'], $names('search=aishath'));
        $sme = $this->borrower(sme: true);
        $sme->update(['name' => 'Shifa SME']);
        KycUpdate::factory()->for($sme)->create();
        $this->assertSame(['Shifa SME'], $names('type=sme'));
        $this->assertSame(['Aishath Borrower', 'Ibrahim Investor'], $names('type=individual'));
        $this->assertSame(['Ibrahim Investor'], $names('kind=confirmation'));
    }

    public function test_only_administrators_reach_the_queue(): void
    {
        // TC-62-A03
        $update = KycUpdate::factory()->create();

        $this->actingAs($this->borrower())->get('/admin/kyc-updates')->assertForbidden();
        $this->actingAs($this->investor())->get("/admin/kyc-updates/{$update->id}")->assertForbidden();
        $this->actingAs($this->borrower())->post("/admin/kyc-updates/{$update->id}/decision", ['decision' => 'approve'])->assertForbidden();
        $this->assertSame(KycUpdate::STATUS_PENDING, $update->fresh()->status);
    }

    public function test_approving_applies_every_change_renews_the_review_and_notifies_the_user(): void
    {
        // TC-62-A04
        $borrower = $this->borrower(reviewedDaysAgo: 80);
        $old = KycDocument::factory()->ofType('proof_of_address')->for($borrower)->create(['status' => 'approved']);
        $this->actingAs($borrower)->put('/individual/kyc/finances', $this->finances(['monthly_income' => '55000']));
        $this->actingAs($borrower)->post('/individual/kyc/documents', ['document_type' => 'proof_of_address', 'upload' => $this->staged($this->pdfFile('new-bill.pdf'), 'proof_of_address')]);
        $update = KycUpdate::sole();

        $this->decide($update, 'approve')->assertRedirect('/admin/kyc-updates');

        $borrower->refresh();
        $this->assertSame('55000.00', $borrower->borrowerProfile->monthly_income);
        $this->assertSame(KycUpdate::STATUS_APPROVED, $update->fresh()->status);
        $this->assertSame($this->admin->id, $update->fresh()->reviewed_by);
        $this->assertTrue($borrower->kyc_reviewed_at->equalTo(now()), 'The review renews from today.');
        $this->assertSame(KycReview::CURRENT, KycReview::state($borrower));
        $current = $borrower->kycDocuments()->where('document_type', 'proof_of_address')->sole();
        $this->assertSame('new-bill.pdf', $current->original_name);
        $this->assertSame('approved', $current->status);
        $this->assertNotNull($old->fresh()->replaced_at, 'The old document is kept, marked replaced.');
        $this->assertDatabaseHas('audit_logs', ['action' => 'kyc.update_approved', 'actor_id' => $this->admin->id]);
        Notification::assertSentTo($borrower, KycUpdateDecided::class, fn (KycUpdateDecided $n) => $n->approved && $n->reviewRenewed);
    }

    public function test_rejecting_needs_a_reason_and_leaves_everything_as_it_was(): void
    {
        // TC-62-A05
        $borrower = $this->borrower(reviewedDaysAgo: 30);
        $reviewedAt = $borrower->kyc_reviewed_at;
        $verified = KycDocument::factory()->ofType('salary_slip')->for($borrower)->create(['status' => 'approved']);
        $this->actingAs($borrower)->put('/individual/kyc/finances', $this->finances(['monthly_income' => '99000']));
        $this->actingAs($borrower)->post('/individual/kyc/documents', ['document_type' => 'salary_slip', 'upload' => $this->staged($this->pdfFile('slip.pdf'), 'salary_slip')]);
        $update = KycUpdate::sole();

        $this->decide($update, 'reject')->assertSessionHasErrors(['reason' => 'Give a reason for the rejection. The user will see it.']);
        $this->decide($update, 'reject', 'The new salary slip shows a different income.')->assertRedirect('/admin/kyc-updates');

        $borrower->refresh();
        $this->assertSame('40000.00', $borrower->borrowerProfile->monthly_income);
        $this->assertTrue($borrower->kyc_reviewed_at->equalTo($reviewedAt), 'The review date is unchanged.');
        $this->assertSame($verified->id, $borrower->kycDocuments()->where('document_type', 'salary_slip')->sole()->id);
        $this->assertSame('rejected', KycDocument::where('original_name', 'slip.pdf')->sole()->status);
        $this->assertSame('The new salary slip shows a different income.', $update->fresh()->reason);
        Notification::assertSentTo($borrower, KycUpdateDecided::class, fn (KycUpdateDecided $n) => ! $n->approved);

        // The user sees why on Update KYC.
        $this->actingAs($borrower)->get('/individual/kyc')
            ->assertInertia(fn (Assert $page) => $page->where('lastDecision.status', 'rejected')->where('lastDecision.reason', 'The new salary slip shows a different income.'));
    }

    public function test_a_decided_update_cannot_be_decided_again(): void
    {
        // TC-62-A06
        $update = KycUpdate::factory()->for($this->borrower())->changing(['monthly_income' => ['old' => '40000.00', 'new' => '45000.00']])->create();
        app(KycUpdateService::class)->approve($update, $this->admin);

        $this->decide($update, 'reject', 'Changed my mind about this one.')->assertSessionHasErrors(['decision' => 'This update has already been decided.']);
        $this->assertSame(KycUpdate::STATUS_APPROVED, $update->fresh()->status);
    }

    public function test_a_second_pending_update_for_the_same_user_is_refused_by_the_database(): void
    {
        // TC-62-A07: the unique index on pending_user_id.
        $user = $this->borrower();
        KycUpdate::factory()->for($user)->create();

        $this->expectException(UniqueConstraintViolationException::class);
        KycUpdate::factory()->for($user)->create();
    }

    // ---- "Nothing has changed — confirm my details" -------------------------------------------------

    public function test_confirming_renews_the_review_at_once_with_no_admin_review(): void
    {
        // TC-62-C01: borrower and investor.
        foreach (['borrower' => $this->borrower(reviewedDaysAgo: 95), 'investor' => $this->investor(reviewedDaysAgo: 370)] as $role => $user) {
            $this->assertSame(KycReview::OVERDUE, KycReview::state($user));

            $this->actingAs($user)->post('/individual/kyc/confirm')->assertRedirect('/individual/kyc');

            $user->refresh();
            $this->assertTrue($user->kyc_reviewed_at->equalTo(now()), $role);
            $this->assertSame(KycReview::CURRENT, KycReview::state($user), $role);
        }
        $this->assertSame(0, KycUpdate::count());
        $this->assertSame(2, AuditLog::where('action', 'kyc.confirmed')->count());
    }

    public function test_confirming_is_not_possible_while_changes_are_waiting(): void
    {
        // TC-62-C02
        $borrower = $this->borrower(reviewedDaysAgo: 80);
        $this->actingAs($borrower)->put('/individual/kyc/finances', $this->finances(['monthly_income' => '55000']));
        $reviewedAt = $borrower->fresh()->kyc_reviewed_at;

        $this->actingAs($borrower)->post('/individual/kyc/confirm')->assertSessionHasErrors(['confirm' => KycUpdateService::PENDING_BLOCKS_CONFIRM]);
        $this->assertTrue($borrower->fresh()->kyc_reviewed_at->equalTo($reviewedAt));
    }

    public function test_an_sme_confirms_with_its_bank_statements_which_are_checked_first(): void
    {
        // TC-62-C03 (approved plan, Q2).
        $sme = $this->borrower(sme: true, reviewedDaysAgo: 85);

        $this->actingAs($sme)->post('/borrower/kyc/confirm')
            ->assertSessionHasErrors(['file' => 'Upload your business bank statements for the last 3 months to confirm your details.']);

        $this->actingAs($sme)->post('/borrower/kyc/confirm', ['file' => $this->staged($this->pdfFile('statements.pdf'), 'bank_statement')])->assertRedirect('/borrower/kyc');
        $update = KycUpdate::sole();
        $this->assertSame(KycUpdate::KIND_CONFIRMATION, $update->kind);
        $this->assertSame(KycReview::UNDER_REVIEW, KycReview::state($sme->fresh()));
        $this->assertTrue($sme->fresh()->kyc_reviewed_at->equalTo(now()->subDays(85)), 'Not renewed until approved.');

        $this->decide($update, 'approve');
        $this->assertTrue($sme->fresh()->kyc_reviewed_at->equalTo(now()));
        $this->assertSame('statements.pdf', $sme->fresh()->kycDocuments()->where('document_type', KycDocument::TYPE_BANK_STATEMENT)->sole()->original_name);
    }

    public function test_an_sme_update_without_new_bank_statements_applies_but_does_not_renew_the_review(): void
    {
        // TC-62-C04: one review per quarter needs that quarter's statements.
        $sme = $this->borrower(sme: true, reviewedDaysAgo: 85);
        $this->actingAs($sme)->put('/borrower/kyc/business', ['monthly_profit' => '30000', 'revenue_latest_year' => '900000', 'revenue_previous_year' => '800000', 'monthly_business_commitments' => '0', 'employees' => '4', 'is_franchise' => false]);

        $this->actingAs($this->admin)->get('/admin/kyc-updates/'.KycUpdate::sole()->id)->assertInertia(fn (Assert $page) => $page->where('renewsReview', false));
        $this->decide(KycUpdate::sole(), 'approve');

        $this->assertSame('30000.00', $sme->fresh()->borrowerProfile->monthly_profit);
        $this->assertTrue($sme->fresh()->kyc_reviewed_at->equalTo(now()->subDays(85)));
    }
}
