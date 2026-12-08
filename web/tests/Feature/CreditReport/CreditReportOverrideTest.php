<?php

namespace Tests\Feature\CreditReport;

use App\Models\AuditLog;
use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\CreditReportCheck;
use App\Models\KycUpdate;
use App\Models\RiskScore;
use App\Models\User;
use App\Services\KycDocumentStore;
use App\Support\CreditReports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesOnboardedUsers;
use Tests\Concerns\GivesCreditReports;
use Tests\Concerns\MakesKycFiles;
use Tests\TestCase;

/**
 * PB-69: nothing is approved automatically, and an administrator who approves while the credit
 * report needs manual review writes a short note on what they checked. The note and the names of
 * the failed checks go in the audit log. Applies to verifying an account, a financing
 * application or KYC update that brought a report, and a financing request.
 */
class CreditReportOverrideTest extends TestCase
{
    use CreatesOnboardedUsers, GivesCreditReports, MakesKycFiles, RefreshDatabase;

    private const NOTE = 'Checked the ID card: the report has the middle name the application left out.';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-02 06:00:00');
        Storage::fake(KycDocumentStore::DISK);
        Notification::fake();
        $this->admin = User::factory()->admin()->create();
    }

    /** An SME waiting for verification, whose report's checks came out as $status. */
    private function applicant(string $status): User
    {
        $user = $this->onboardedBorrower(sme: true);
        $document = self::giveCreditReport($user, status: $status);
        $document->creditReportCheck->forceFill(['checks' => [
            ['key' => 'name', 'label' => 'Name', 'passed' => $status === CreditReportCheck::STATUS_CLEAR, 'detail' => 'Name: application A, report B'],
        ]])->save();

        return $user->fresh();
    }

    /** @return array<string, array{array<string, string>, ?string}> */
    public static function notes(): array
    {
        return [
            'TC-69-O01 no note' => [[], CreditReports::NOTE_REQUIRED],
            'TC-69-O02 a blank note' => [['credit_report_note' => ''], CreditReports::NOTE_REQUIRED],
            'TC-69-O03 too short' => [['credit_report_note' => 'ok'], CreditReports::NOTE_TOO_SHORT],
            'TC-69-O04 too long' => [['credit_report_note' => str_repeat('a', 501)], CreditReports::NOTE_TOO_LONG],
            'TC-69-O05 a short note' => [['credit_report_note' => self::NOTE], null],
        ];
    }

    #[DataProvider('notes')]
    public function test_verifying_an_account_whose_report_needs_review_takes_a_note(array $note, ?string $error): void
    {
        $applicant = $this->applicant(CreditReportCheck::STATUS_REVIEW);

        $response = $this->actingAs($this->admin)->post("/admin/verifications/{$applicant->id}/decision", ['decision' => 'approve', 'dob_matches' => '1', ...$note]);

        if ($error !== null) {
            $response->assertSessionHasErrors(['credit_report_note' => $error]);
            $this->assertSame('pending_verification', $applicant->fresh()->status);
            $this->assertSame(0, AuditLog::where('action', 'credit_report.override')->count());

            return;
        }
        $response->assertSessionHasNoErrors();
        $this->assertSame('verified', $applicant->fresh()->status);
        $entry = AuditLog::where('action', 'credit_report.override')->sole();
        $this->assertSame($this->admin->id, $entry->actor_id);
        $this->assertEquals(['check_id' => $applicant->kycDocuments()->where('document_type', 'credit_report')->sole()->creditReportCheck->id,
            'status' => 'review', 'failed' => ['name'], 'note' => self::NOTE], $entry->details);
    }

    public function test_tc_69_o06_no_note_is_needed_when_every_check_passed_or_to_reject(): void
    {
        $clear = $this->applicant(CreditReportCheck::STATUS_CLEAR);
        $this->actingAs($this->admin)->post("/admin/verifications/{$clear->id}/decision", ['decision' => 'approve', 'dob_matches' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('verified', $clear->fresh()->status);

        $flagged = $this->applicant(CreditReportCheck::STATUS_REVIEW);
        $this->actingAs($this->admin)->post("/admin/verifications/{$flagged->id}/decision", ['decision' => 'reject', 'reason' => 'The credit report is for someone else.'])->assertSessionHasNoErrors();

        $this->assertSame(0, AuditLog::where('action', 'credit_report.override')->count());
    }

    public function test_tc_69_o07_a_report_still_checking_or_not_checked_automatically_also_takes_a_note(): void
    {
        $applicant = $this->applicant(CreditReportCheck::STATUS_CHECKING);

        $this->actingAs($this->admin)->post("/admin/verifications/{$applicant->id}/decision", ['decision' => 'approve', 'dob_matches' => '1'])
            ->assertSessionHasErrors(['credit_report_note' => CreditReports::NOTE_REQUIRED]);
    }

    public function test_tc_69_o08_a_financing_application_whose_report_needs_review_takes_a_note(): void
    {
        Http::fake(['risk-service.test/credit-report/parse' => Http::response(CreditReportChecksTest::fixture('overdue'))]);
        $user = User::factory()->investor()->verified()->create(['name' => 'Aisha Mohamed Ibrahim', 'date_of_birth' => '1990-03-12']);
        BorrowerProfile::factory()->individual()->withoutFinances()->for($user)->create(['national_id_no' => 'A990001']);
        $this->actingAs($user)->post('/individual/apply-for-financing', [
            'monthly_income' => '32000', 'monthly_debt_repayments' => '3000', 'employment_years' => '6', 'housing' => 'rent', 'open_credit_lines' => '2',
            'late_payments_2y' => '0', 'public_records' => '0', 'salary_slip' => $this->staged($this->pdfFile('slips.pdf'), 'salary_slip'), 'credit_report' => $this->staged($this->pdfFile('SAMPLE-credit-report.pdf'), 'credit_report'),
        ])->assertSessionHasNoErrors();
        $update = KycUpdate::sole();
        $this->assertSame(CreditReportCheck::STATUS_REVIEW, CreditReports::checkForUpdate($update)->status);

        $this->actingAs($this->admin)->post("/admin/kyc-updates/{$update->id}/decision", ['decision' => 'approve'])
            ->assertSessionHasErrors(['credit_report_note' => CreditReports::NOTE_REQUIRED]);
        $this->actingAs($this->admin)->post("/admin/kyc-updates/{$update->id}/decision", ['decision' => 'approve', 'credit_report_note' => self::NOTE])
            ->assertSessionHasNoErrors();

        $this->assertTrue($user->fresh()->canBorrow());
        $this->assertEquals(['findings'], AuditLog::where('action', 'credit_report.override')->sole()->details['failed']);
    }

    public function test_tc_69_o09_a_request_whose_report_needs_review_takes_a_note_and_an_older_request_doesnt(): void
    {
        $campaign = Campaign::factory()->submitted()->create();
        RiskScore::factory()->for($campaign)->create();
        $campaign->usedCreditReport()->associate(self::giveCreditReport($campaign->borrower, status: CreditReportCheck::STATUS_REVIEW))->save();

        $this->actingAs($this->admin)->post("/admin/campaigns/{$campaign->id}/decision", ['decision' => 'approve'])
            ->assertSessionHasErrors(['credit_report_note' => CreditReports::NOTE_REQUIRED]);
        $this->assertSame(Campaign::STATUS_SUBMITTED, $campaign->fresh()->status);
        $this->actingAs($this->admin)->post("/admin/campaigns/{$campaign->id}/decision", ['decision' => 'approve', 'credit_report_note' => self::NOTE])
            ->assertSessionHasNoErrors();
        $this->assertSame(Campaign::STATUS_LIVE, $campaign->fresh()->status);
        $this->assertSame($campaign->id, AuditLog::where('action', 'credit_report.override')->sole()->subject_id);

        // Before PB-69 a request had no checked report on the profile: nothing to note.
        $older = Campaign::factory()->submitted()->create();
        RiskScore::factory()->for($older)->create();
        $this->actingAs($this->admin)->post("/admin/campaigns/{$older->id}/decision", ['decision' => 'approve'])->assertSessionHasNoErrors();
    }
}
