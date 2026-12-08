<?php

namespace Tests\Feature\CreditReport;

use App\Jobs\CheckCreditReport;
use App\Models\AuditLog;
use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\CreditReportCheck;
use App\Models\KycDocument;
use App\Models\User;
use App\Services\CreditReportChecker;
use App\Services\CreditReportChecks;
use App\Services\KycDocumentStore;
use App\Services\RiskServiceClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\MakesKycFiles;
use Tests\TestCase;

/**
 * PB-69: an uploaded credit report is read by the risk service in the background and checked
 * against the application. The risk service is faked with its real answers for the generated
 * SAMPLE reports (tests/fixtures/credit-reports, kept in step with the parser by the risk
 * service's own tests), all for the fictional Aisha Mohamed Ibrahim, A990001, born 12 Mar 1990,
 * generated on 30 Nov 2026.
 */
class CreditReportChecksTest extends TestCase
{
    use MakesKycFiles, RefreshDatabase;

    private const PARSE_URL = 'risk-service.test/credit-report/parse';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-02 06:00:00'); // 11:00 in Malé, two days after the reports were generated
        Storage::fake(KycDocumentStore::DISK);
        Notification::fake();
    }

    /** @return array<string, mixed> the risk service's answer for a generated report */
    public static function fixture(string $variant): array
    {
        return json_decode(file_get_contents(base_path("tests/fixtures/credit-reports/{$variant}.json")), true, flags: JSON_THROW_ON_ERROR);
    }

    private function fakeService(string|array $answer, int $status = 200): void
    {
        Http::fake([self::PARSE_URL => Http::response(is_string($answer) ? self::fixture($answer) : $answer, $status)]);
    }

    /** The person the reports are for, verified, declaring MVR 3,000 a month in repayments. */
    private function aisha(array $profile = []): User
    {
        $user = User::factory()->borrower()->verified()->create(['name' => 'Aisha Mohamed Ibrahim', 'date_of_birth' => '1990-03-12']);
        BorrowerProfile::factory()->individual()->for($user)->create(['national_id_no' => 'A990001', 'monthly_debt_repayments' => 3000, ...$profile]);

        return $user->fresh();
    }

    private function upload(User $user, string $content = '%PDF-1.7 SAMPLE credit report'): CreditReportCheck
    {
        $file = UploadedFile::fake()->createWithContent('SAMPLE-credit-report.pdf', $content);
        $document = app(KycDocumentStore::class)->storeInSlot($user, $file, KycDocument::TYPE_CREDIT_REPORT);

        return $document->creditReportCheck()->sole();
    }

    // ---- Reading and checking ----------------------------------------------------------------

    public function test_tc_69_d01_a_matching_clean_report_needs_no_manual_review(): void
    {
        $this->fakeService('clean');

        $check = $this->upload($this->aisha(), '%PDF-1.7 the uploaded bytes');

        $this->assertSame(CreditReportCheck::STATUS_CLEAR, $check->status);
        $this->assertSame('No manual review needed', $check->label());
        $this->assertSame(array_keys(CreditReportChecker::LABELS), array_column($check->checks, 'key'));
        $this->assertSame([], $check->failures());
        $this->assertSame(['W-0000765958/2026', '2026-11-30', 'AISHA MOHAMED IBRAHIM', '1990-03-12', 'A990001'],
            [$check->report_number, $check->generated_on->toDateString(), $check->name, $check->date_of_birth, $check->national_id]);
        $this->assertCount(2, $check->open_accounts);
        $this->assertSame(1, $check->attempts);

        // The decrypted PDF went to the risk service, with the key, and nothing else did.
        Http::assertSent(fn (Request $request) => $request->url() === 'http://'.self::PARSE_URL
            && $request->body() === '%PDF-1.7 the uploaded bytes'
            && $request->hasHeader('Content-Type', 'application/pdf')
            && $request->hasHeader(RiskServiceClient::KEY_HEADER, 'testing-key'));
    }

    /**
     * [variant, the checks that fail, what the first failure says].
     *
     * @return array<string, array{string, list<string>, string}>
     */
    public static function variants(): array
    {
        return [
            'TC-69-D02 name-mismatch' => ['name-mismatch', ['name'], 'Name: application Aisha Mohamed Ibrahim, report AISHA IBRAHIM'],
            'TC-69-D03 id-mismatch' => ['id-mismatch', ['national_id'], 'National ID: application A990001, report A994322'],
            'TC-69-D04 dob-mismatch' => ['dob-mismatch', ['date_of_birth'], 'Date of birth: application 12-Mar-1990, report 21-Mar-1990'],
            'TC-69-D05 stale' => ['stale', ['fresh'], 'Generated 16-Oct-2026, 47 days before it was uploaded on 02-Dec-2026 (the limit is 30 days).'],
            'TC-69-D06 overdue' => ['overdue', ['findings'], 'Overdue now: MVR 3,000.00 on 1 facility; late in the last 24 months: up to 75 days past due; 1 facility classified Special Mention.'],
            'TC-69-D07 non-performing' => ['non-performing', ['findings'], 'Overdue now: MVR 7,500.00 on 1 facility; late in the last 24 months: up to 150 days past due; 1 facility classified Substandard.'],
            'TC-69-D08 suit-or-dishonour' => ['suit-or-dishonour', ['findings'], '1 suit filed; 1 dishonoured cheque.'],
            'TC-69-D09 undeclared-debt' => ['undeclared-debt', ['commitments'], 'Declared commitments: application MVR 3,000.00 a month, report MVR 5,400.00 a month. The difference, MVR 2,400.00, is more than MVR 540.00.'],
            'TC-69-D10 scanned' => ['scanned', ['readable'], 'The PDF is a scan or photo, so its text can’t be read. Ask for the PDF as downloaded from MMA.'],
        ];
    }

    #[DataProvider('variants')]
    public function test_each_problem_is_flagged_for_manual_review_in_plain_words(string $variant, array $failed, string $detail): void
    {
        $this->fakeService($variant);

        $check = $this->upload($this->aisha());

        $this->assertSame(CreditReportCheck::STATUS_REVIEW, $check->status);
        $this->assertSame('Manual review needed', $check->label());
        $this->assertSame($failed, array_column($check->failures(), 'key'));
        $this->assertSame($detail, $check->failures()[0]['detail']);
        $this->assertSame($variant === 'scanned' ? 'image_only' : null, $check->unreadable_reason);
        // assertEquals: MySQL's JSON column keeps its own key order.
        $this->assertEquals(['check_id' => $check->id, 'status' => 'review', 'failed' => $failed, ...($variant === 'scanned' ? ['reason' => 'image_only'] : []), 'attempts' => 1],
            AuditLog::where('action', 'credit_report.checked')->sole()->details);
    }

    public function test_tc_69_d11_the_same_report_number_from_another_account_is_flagged_but_not_from_the_same_one(): void
    {
        $this->fakeService('clean');
        $first = $this->aisha();
        $this->upload($first);
        // The same person uploading it again (replacing it) is fine.
        $this->assertSame(CreditReportCheck::STATUS_CLEAR, $this->upload($first)->status);

        $other = User::factory()->borrower()->verified()->create(['name' => 'Aisha Mohamed Ibrahim', 'date_of_birth' => '1990-03-12']);
        BorrowerProfile::factory()->individual()->for($other)->create(['national_id_no' => 'A990001', 'monthly_debt_repayments' => 3000]);
        $check = $this->upload($other->fresh());

        $this->assertSame(['unique'], array_column($check->failures(), 'key'));
        $this->assertSame("Report W-0000765958/2026 was also uploaded by account {$first->ref}.", $check->failures()[0]['detail']);
    }

    public function test_tc_69_d12_a_financing_application_is_compared_with_the_figures_applied_for(): void
    {
        $this->fakeService('clean');
        $user = User::factory()->investor()->verified()->create(['name' => 'Aisha Mohamed Ibrahim', 'date_of_birth' => '1990-03-12']);
        BorrowerProfile::factory()->individual()->withoutFinances()->for($user)->create(['national_id_no' => 'A990001']);
        $this->actingAs($user);
        $input = ['monthly_income' => '32000', 'employment_years' => '6', 'housing' => 'rent', 'open_credit_lines' => '2', 'late_payments_2y' => '0', 'public_records' => '0',
            'salary_slip' => $this->staged($this->pdfFile('slips.pdf'), 'salary_slip'), 'credit_report' => $this->staged($this->pdfFile('SAMPLE-credit-report.pdf'), 'credit_report')];

        $this->actingAs($user)->post('/individual/apply-for-financing', [...$input, 'monthly_debt_repayments' => '1000'])->assertSessionHasNoErrors();

        $check = CreditReportCheck::sole();
        $this->assertNotNull($check->document->kyc_update_id, 'The report waits with the application.');
        $this->assertSame(['commitments'], array_column($check->failures(), 'key'));
        $this->assertStringStartsWith('Declared commitments: application MVR 1,000.00 a month, report MVR 3,000.00 a month.', $check->failures()[0]['detail']);
    }

    public function test_tc_69_d13_only_the_whitelisted_fields_are_kept(): void
    {
        $answer = self::fixture('clean');
        $answer['report']['address'] = 'H. Example, Majeedhee Magu';
        $answer['report']['open_accounts'][0]['institution'] = 'SAMPLE BANK PLC';
        $answer['report']['open_accounts'][0]['account_number'] = '7701-000-123';
        $this->fakeService($answer);

        $check = $this->upload($this->aisha());

        $this->assertArrayNotHasKey('address', $check->getAttributes());
        $this->assertEqualsCanonicalizing(['product', 'sanctioned', 'outstanding', 'instalment', 'overdue', 'classification', 'restructured_on', 'days_past_due'], array_keys($check->open_accounts[0]));
        $row = json_encode(DB::table('credit_report_checks')->where('id', $check->id)->first());
        $this->assertStringNotContainsString('Majeedhee', $row);
        $this->assertStringNotContainsString('7701-000-123', $row);
    }

    public function test_tc_69_d14_personal_values_are_encrypted_at_rest_and_never_in_the_audit_log(): void
    {
        $this->fakeService('dob-mismatch');

        $check = $this->upload($this->aisha());

        $row = (array) DB::table('credit_report_checks')->where('id', $check->id)->first();
        foreach (['name', 'date_of_birth', 'national_id', 'checks'] as $column) {
            $this->assertStringNotContainsString('1990', $row[$column], $column);
            $this->assertStringNotContainsString('A99', $row[$column], $column);
            $this->assertStringNotContainsString('AISHA', $row[$column], $column);
        }
        $log = json_encode(AuditLog::pluck('details'));
        foreach (['A990001', '1990', 'AISHA', 'Aisha', 'W-0000'] as $value) {
            $this->assertStringNotContainsString($value, $log);
        }
        // Not sent to pages either, unless a page picks the fields out.
        $this->assertArrayNotHasKey('national_id', $check->toArray());
    }

    public function test_tc_69_d15_a_report_attached_to_an_older_request_is_not_checked(): void
    {
        Http::fake();
        $user = $this->aisha();
        $campaign = Campaign::factory()->for($user, 'borrower')->create();

        app(KycDocumentStore::class)->store($user, $this->pdfFile('mma.pdf'), KycDocument::TYPE_CREDIT_REPORT, $campaign);

        $this->assertSame(0, CreditReportCheck::count());
        Http::assertNothingSent();
    }

    public function test_tc_69_d23_the_borrower_is_only_told_the_report_was_received(): void
    {
        $this->fakeService('dob-mismatch');
        $user = User::factory()->sme()->create(['name' => 'Aisha Mohamed Ibrahim', 'date_of_birth' => '1990-03-12']);
        BorrowerProfile::factory()->for($user)->create(['national_id_no' => 'A990001']);

        $this->actingAs($user)->post('/borrower/onboarding/documents', ['document_type' => 'credit_report', 'upload' => $this->staged($this->pdfFile('SAMPLE-credit-report.pdf'), 'credit_report')])
            ->assertSessionHas('status', 'Credit report received.');
        $this->assertSame(CreditReportCheck::STATUS_REVIEW, CreditReportCheck::sole()->status);

        $response = $this->actingAs($user)->get('/borrower/onboarding/documents')
            ->assertInertia(fn (Assert $page) => $page
                ->where('slots', fn ($slots) => collect($slots)->firstWhere('type', 'credit_report')['receivedLabel'] === 'Credit report received'
                    && collect($slots)->firstWhere('type', 'credit_report')['pdfOnly'] === true));
        foreach (['Manual review', 'No manual review', 'Date of birth: application', '21-Mar-1990', 'Checking', 'checks'] as $text) {
            $this->assertStringNotContainsString($text, $response->getContent());
        }
    }

    // ---- When the risk service is down -------------------------------------------------------

    public function test_tc_69_d16_the_upload_succeeds_while_the_service_is_down_and_shows_checking(): void
    {
        $this->fakeService(['message' => 'down'], 503);
        $user = User::factory()->sme()->create(['name' => 'Aisha Mohamed Ibrahim', 'date_of_birth' => '1990-03-12']);
        BorrowerProfile::factory()->for($user)->create(['national_id_no' => 'A990001']);

        $this->actingAs($user)->post('/borrower/onboarding/documents', ['document_type' => 'credit_report', 'upload' => $this->staged($this->pdfFile('SAMPLE-credit-report.pdf'), 'credit_report')])
            ->assertSessionHasNoErrors()->assertRedirect();

        $check = CreditReportCheck::sole();
        $this->assertSame(['checking', 'Checking', 1], [$check->status, $check->label(), $check->attempts]);
        $this->assertTrue(Storage::disk(KycDocumentStore::DISK)->exists($check->document->storage_path));
    }

    public function test_tc_69_d17_after_the_final_retry_it_shows_couldnt_check_automatically(): void
    {
        $calls = 0;
        Http::fake([self::PARSE_URL => function () use (&$calls) {
            $calls++;
            throw new ConnectionException('Connection refused');
        }]);
        $check = $this->upload($this->aisha());
        $checks = app(CreditReportChecks::class);

        for ($try = 2; $try < CreditReportChecks::MAX_ATTEMPTS; $try++) {
            $check = $checks->attempt($check);
            $this->assertSame([CreditReportCheck::STATUS_CHECKING, $try], [$check->status, $check->attempts]);
        }
        $check = $checks->attempt($check);

        $this->assertSame([CreditReportCheck::STATUS_REVIEW, CreditReportCheck::UNAVAILABLE, 'Manual review needed'], [$check->status, $check->unreadable_reason, $check->label()]);
        $this->assertSame('Couldn’t check automatically: the risk service didn’t answer. Re-run the checks, or review the report by hand.', $check->failures()[0]['detail']);
        $this->assertEquals(['check_id' => $check->id, 'attempts' => CreditReportChecks::MAX_ATTEMPTS], AuditLog::where('action', 'credit_report.unavailable')->sole()->details);
        $this->assertSame(CreditReportChecks::MAX_ATTEMPTS, $calls);
    }

    public function test_tc_69_d18_an_answer_that_isnt_a_report_counts_as_no_answer(): void
    {
        $this->fakeService(['probability_of_default' => 0.1, 'grade' => 'A']);

        $check = $this->upload($this->aisha());

        $this->assertSame([CreditReportCheck::STATUS_CHECKING, 1], [$check->status, $check->attempts]);
    }

    public function test_tc_69_d19_a_job_that_fails_unexpectedly_never_leaves_it_checking(): void
    {
        $this->fakeService(['message' => 'down'], 503);
        $check = $this->upload($this->aisha());

        (new CheckCreditReport($check))->failed(new RuntimeException('The file is missing.'));

        $this->assertSame([CreditReportCheck::STATUS_REVIEW, CreditReportCheck::UNAVAILABLE], [$check->fresh()->status, $check->fresh()->unreadable_reason]);
    }

    public function test_tc_69_d20_the_retries_back_off_like_scoring(): void
    {
        $this->assertSame([30, 120, 600, 1800, 1800], array_map(CreditReportChecks::backoffFor(...), [1, 2, 3, 4, 5]));
        $this->assertSame(CreditReportChecks::MAX_ATTEMPTS, (new CheckCreditReport(new CreditReportCheck))->tries);
    }

    // ---- Re-run checks -----------------------------------------------------------------------

    public function test_tc_69_d21_an_administrator_can_re_run_the_checks_and_it_is_logged(): void
    {
        $up = false;
        Http::fake([self::PARSE_URL => function () use (&$up) {
            return $up ? Http::response(self::fixture('clean')) : Http::response(['message' => 'down'], 503);
        }]);
        $check = $this->upload($this->aisha());
        app(CreditReportChecks::class)->giveUp($check);
        $admin = User::factory()->admin()->create();

        $up = true;
        $this->actingAs($admin)->from('/admin/verifications')->post("/admin/credit-report-checks/{$check->id}/recheck")
            ->assertRedirect('/admin/verifications')
            ->assertSessionHas('status', 'The credit report checks are running again. This page shows the result when they finish.');

        $check->refresh();
        $this->assertSame([CreditReportCheck::STATUS_CLEAR, null, 1], [$check->status, $check->unreadable_reason, $check->attempts]);
        $entry = AuditLog::where('action', 'credit_report.rechecked')->sole();
        $this->assertSame([$admin->id, ['check_id' => $check->id]], [$entry->actor_id, $entry->details]);
    }

    public function test_tc_69_d22_only_administrators_can_re_run_the_checks(): void
    {
        $this->fakeService('clean');
        $owner = $this->aisha();
        $check = $this->upload($owner);
        $url = "/admin/credit-report-checks/{$check->id}/recheck";

        $this->post($url)->assertRedirect('/login');
        $this->actingAs($owner)->post($url)->assertForbidden();
        $this->actingAs(User::factory()->investor()->verified()->create())->post($url)->assertForbidden();
        $this->assertSame(0, AuditLog::where('action', 'credit_report.rechecked')->count());
    }
}
