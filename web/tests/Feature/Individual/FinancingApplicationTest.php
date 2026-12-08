<?php

namespace Tests\Feature\Individual;

use App\Models\BorrowerProfile;
use App\Models\KycDocument;
use App\Models\KycUpdate;
use App\Models\User;
use App\Notifications\KycUpdateDecided;
use App\Services\KycDocumentStore;
use App\Support\KycReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MakesKycFiles;
use Tests\TestCase;

/**
 * ACCOUNTS-1, "Apply for financing": a verified Individual sends their financial profile and
 * salary slips as one financing application. It goes through the existing administrator KYC
 * review, because the figures feed credit decisions; borrowing switches on only when it is
 * approved.
 */
class FinancingApplicationTest extends TestCase
{
    use MakesKycFiles, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-04 10:00:00');
        Storage::fake(KycDocumentStore::DISK);
        Notification::fake();
        $this->admin = User::factory()->admin()->create();
    }

    /** A verified Individual (investing on, so their review is the 365-day one) with no finances yet. */
    private function individual(int $reviewedDaysAgo = 200): User
    {
        $user = User::factory()->investor()->verified()->kycReviewedDaysAgo($reviewedDaysAgo)->create();
        BorrowerProfile::factory()->individual()->withoutFinances()->for($user)->create();

        return $user->fresh();
    }

    /**
     * @return array<string, mixed>
     */
    private function input(array $change = []): array
    {
        return [
            'monthly_income' => '32000', 'monthly_debt_repayments' => '3000', 'employment_years' => '6', 'housing' => 'rent',
            'open_credit_lines' => '2', 'late_payments_2y' => '0', 'public_records' => '0',
            'salary_slip' => $this->pdfFile('slips.pdf'),
            // PB-69: required with the application.
            'credit_report' => $this->pdfFile('SAMPLE-credit-report.pdf'),
            ...$change,
        ];
    }

    /**
     * PB-69: each file uploads from its slot when chosen (POST /uploads), and the form sends the
     * ids. A file refused at upload answers there, in JSON, as the page reads it.
     */
    private function apply(User $user, array $change = [])
    {
        $this->actingAs($user);
        $input = $this->input($change);
        foreach (['salary_slip', 'credit_report'] as $field) {
            if ($input[$field] instanceof UploadedFile) {
                $staged = $this->postJson('/uploads', ['purpose' => $field, 'file' => $input[$field]]);
                if ($staged->status() !== 201) {
                    return $staged;
                }
                $input[$field] = $staged->json('id');
            }
        }

        return $this->from('/individual/apply-for-financing')->post('/individual/apply-for-financing', $input);
    }

    public function test_tc_a1_f01_the_page_asks_for_the_finances_and_the_salary_slip(): void
    {
        $this->actingAs($this->individual())->get('/individual/apply-for-financing')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Individual/ApplyForFinancing')
                ->where('finances.monthly_income', '')
                ->where('salarySlip.type', 'salary_slip')
                ->where('creditReport.type', 'credit_report')
                ->where('salarySlip.label', 'Salary slip')
                ->has('housing', 4)
                ->where('submitUrl', route('individual.apply-for-financing.store'))
            );
    }

    public function test_tc_a1_f02_applying_sends_one_financing_application_and_switches_nothing_on_yet(): void
    {
        $user = $this->individual();

        $this->apply($user)->assertRedirect('/individual')->assertSessionHasNoErrors();

        $update = KycUpdate::sole();
        $this->assertSame(KycUpdate::KIND_FINANCING, $update->kind);
        $this->assertSame(KycUpdate::STATUS_PENDING, $update->status);
        $this->assertSame(['old' => null, 'new' => '32000.00'], $update->changeList()['monthly_income']);
        $this->assertCount(7, $update->changeList());
        $slip = KycDocument::where('document_type', 'salary_slip')->sole();
        $report = KycDocument::where('document_type', 'credit_report')->sole();
        $this->assertSame([$slip->id, $report->id], $update->documentIds());
        $this->assertSame($update->id, $slip->kyc_update_id, 'It waits with the application.');
        $this->assertSame($update->id, $report->kyc_update_id, 'So does the credit report (PB-69).');

        $user->refresh();
        $this->assertFalse($user->canBorrow());
        $this->assertNull($user->borrowerProfile->monthly_income, 'Nothing is applied before approval.');
        $this->assertSame(KycReview::UNDER_REVIEW, KycReview::state($user));
        // The financing pages say it is being reviewed.
        $this->actingAs($user)->get('/borrower/campaigns')
            ->assertInertia(fn (Assert $page) => $page->component('Individual/SideLocked')->where('actionUrl', null)
                ->where('notice.message', fn (string $text) => str_contains($text, 'Your financing application is with an administrator')));
    }

    /**
     * TC-A1-F03..: [changed input, field, expected message]
     *
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalidInputs(): array
    {
        return [
            'income blank' => [['monthly_income' => ''], 'monthly_income', 'Enter your monthly income before tax.'],
            'income zero' => [['monthly_income' => '0'], 'monthly_income', 'Your monthly income must be more than 0.'],
            'housing not offered' => [['housing' => 'castle'], 'housing', 'Choose your housing situation from the list.'],
            'no salary slip' => [['salary_slip' => null], 'salary_slip', 'Upload your salary slips for the last 3 months.'],
            'salary slip of the wrong type' => [['salary_slip' => UploadedFile::fake()->create('slips.exe', 10, 'application/x-msdownload')], 'salary_slip', 'Upload a PDF, JPG or PNG file.'],
            'salary slip over 5 MB' => [['salary_slip' => UploadedFile::fake()->create('slips.pdf', 5121, 'application/pdf')], 'salary_slip', 'Files must be 5 MB or smaller.'],
            // PB-69: the credit report is required, and must be the PDF.
            'TC-69-A01 no credit report' => [['credit_report' => null], 'credit_report', 'Upload your MMA credit report.'],
            'TC-69-A02 credit report as a photo' => [['credit_report' => UploadedFile::fake()->image('report.jpg')], 'credit_report', 'Upload your credit report as the PDF from the MMA Credit Information System, not a photo.'],
            'TC-69-A03 credit report over 5 MB' => [['credit_report' => UploadedFile::fake()->create('report.pdf', 5121, 'application/pdf')], 'credit_report', 'Files must be 5 MB or smaller.'],
        ];
    }

    #[DataProvider('invalidInputs')]
    public function test_invalid_input_is_refused_and_nothing_is_sent(array $change, string $field, string $message): void
    {
        $user = $this->individual();

        $response = $this->apply($user, $change);
        if ($response->status() === 422) {
            // Refused when chosen: the slot shows it and stays empty.
            $response->assertJsonValidationErrors(['file' => $message]);
        } else {
            $response->assertRedirect('/individual/apply-for-financing')->assertSessionHasErrors([$field => $message]);
        }

        $this->assertSame(0, KycUpdate::count());
        $this->assertSame(0, KycDocument::count());
    }

    public function test_tc_a1_f04_the_admin_sees_it_as_a_financing_application_in_the_kyc_queue(): void
    {
        $this->apply($this->individual());
        $update = KycUpdate::sole();

        $this->actingAs($this->admin)->get('/admin/kyc-updates?kind=financing')
            ->assertInertia(fn (Assert $page) => $page
                ->has('updates.data', 1)
                ->where('updates.data.0.kind_label', 'Financing application')
                ->where('updates.data.0.summary', 'Financial profile, salary slips and credit report')
                ->where('updates.data.0.account_type', 'individual'));
        $this->actingAs($this->admin)->get("/admin/kyc-updates/{$update->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('update.kind_label', 'Financing application')
                ->where('changes.0.label', 'Monthly income before tax')
                ->where('documents.0.proposed.type_label', 'Salary slip'));
    }

    public function test_tc_a1_f05_approving_switches_borrowing_on_applies_the_finances_and_renews_the_review(): void
    {
        $user = $this->individual(reviewedDaysAgo: 200);
        $this->apply($user);
        $update = KycUpdate::sole();

        // PB-69: the credit report is still being checked here (no risk service in this test),
        // so approving takes a note on what the administrator checked.
        $this->actingAs($this->admin)->post("/admin/kyc-updates/{$update->id}/decision", ['decision' => 'approve', 'credit_report_note' => 'Read the report myself: nothing overdue.'])
            ->assertRedirect('/admin/kyc-updates')
            ->assertSessionHas('status', "{$user->name}’s financing application has been approved. Borrowing is now switched on and they have been notified.");

        $user->refresh();
        $this->assertTrue($user->canBorrow());
        $this->assertTrue($user->borrowing_enabled_at->equalTo(now()));
        $this->assertTrue($user->canInvest(), 'The other side stays on.');
        $this->assertSame('32000.00', $user->borrowerProfile->monthly_income);
        $this->assertTrue($user->borrowerProfile->hasFinancialProfile());
        $slip = $user->kycDocuments->firstWhere('document_type', 'salary_slip');
        $this->assertNotNull($slip, 'The salary slip is a current document now.');
        $this->assertSame('approved', $slip->status);
        // Borrowing's 90-day period, starting today, so the account isn't overdue at once.
        $this->assertSame(90, KycReview::periodDays($user));
        $this->assertTrue($user->kyc_reviewed_at->equalTo(now()));
        $this->assertSame(KycReview::CURRENT, KycReview::state($user));
        Notification::assertSentTo($user, KycUpdateDecided::class, fn (KycUpdateDecided $n) => $n->approved && $n->kind === KycUpdate::KIND_FINANCING
            && $n->toArray($user)['message'] === 'Your financing application has been approved. You can now submit financing requests.');

        // The financing pages open, and Update KYC now keeps the finances and salary slip up to date.
        $this->actingAs($user)->get('/borrower/campaigns')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Borrower/Campaigns/Index'));
        $this->actingAs($user)->get('/individual/kyc')
            ->assertInertia(fn (Assert $page) => $page->where('sections', fn ($sections) => collect($sections)->pluck('key')->all() === ['details', 'address', 'finances']));
        $this->actingAs($user)->get('/individual/apply-for-financing')->assertRedirect('/borrower/campaigns');
    }

    public function test_tc_a1_f06_rejecting_leaves_borrowing_off_and_the_individual_can_apply_again(): void
    {
        $user = $this->individual();
        $this->apply($user);
        $update = KycUpdate::sole();

        $this->actingAs($this->admin)->post("/admin/kyc-updates/{$update->id}/decision", ['decision' => 'reject', 'reason' => 'The salary slip is for a different person.'])
            ->assertRedirect('/admin/kyc-updates');

        $user->refresh();
        $this->assertFalse($user->canBorrow());
        $this->assertNull($user->borrowerProfile->monthly_income);
        Notification::assertSentTo($user, KycUpdateDecided::class, fn (KycUpdateDecided $n) => ! $n->approved && $n->reason === 'The salary slip is for a different person.');

        $this->apply($user)->assertSessionHasNoErrors();
        $this->assertSame(1, KycUpdate::where('status', KycUpdate::STATUS_PENDING)->count());
    }

    public function test_tc_a1_f07_one_application_at_a_time_and_none_while_other_changes_are_waiting(): void
    {
        $user = $this->individual();
        $this->apply($user);
        $this->apply($user)->assertSessionHasErrors(['application' => 'Your financing application is already with an administrator.']);

        $other = $this->individual();
        KycUpdate::factory()->for($other)->changing(['address_house' => ['old' => 'H. Old', 'new' => 'H. New']])->create();
        $this->apply($other)->assertSessionHasErrors(['application' => 'You have changes to your details waiting for an administrator. You can apply for financing once they are decided.']);
        $this->actingAs($other)->get('/individual/apply-for-financing')
            ->assertInertia(fn (Assert $page) => $page->component('Individual/SideLocked')->where('actionUrl', null));
    }

    public function test_tc_a1_f08_an_individual_not_verified_yet_finishes_account_setup_first(): void
    {
        $pending = User::factory()->individual()->create();
        BorrowerProfile::factory()->individual()->withoutFinances()->for($pending)->create();

        $this->actingAs($pending)->get('/individual/apply-for-financing')
            ->assertInertia(fn (Assert $page) => $page->component('Individual/SideLocked')->where('side', 'borrow')
                ->where('notice.linkUrl', route('individual.onboarding')));
        $this->apply($pending)->assertForbidden();
        $this->assertSame(0, KycUpdate::count());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function otherAccounts(): array
    {
        return ['an SME (a borrowing account already)' => ['sme'], 'an administrator' => ['admin']];
    }

    #[DataProvider('otherAccounts')]
    public function test_only_an_individual_applies_for_financing(string $state): void
    {
        $user = User::factory()->{$state}()->verified()->create();

        $this->actingAs($user)->get('/individual/apply-for-financing')->assertForbidden();
        $this->actingAs($user)->post('/individual/apply-for-financing', $this->input())->assertForbidden();
    }

    public function test_tc_a1_f09_a_profile_kept_from_before_account_types_is_pre_filled(): void
    {
        // A borrower who registered before account types and was still pending: their finances
        // stayed on the profile, so the form starts from them.
        $user = User::factory()->individual()->verified()->create();
        BorrowerProfile::factory()->individual()->for($user)->create(['monthly_income' => 27_500]);

        $this->actingAs($user)->get('/individual/apply-for-financing')
            ->assertInertia(fn (Assert $page) => $page->where('finances.monthly_income', '27500.00'));
    }
}
