<?php

namespace Tests\Feature\CreditReport;

use App\Models\AuditLog;
use App\Models\CreditReportCheck;
use App\Models\KycDocument;
use App\Services\KycDocumentStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * PB-69: `credit-report:check-format {path}` prints only the PDF type and which sections and
 * fields were found, yes or no. These tests prove it never prints, logs or stores a value from the
 * report, even if the risk service's answer were to contain one. Only dummy files are used.
 */
class CheckFormatCommandTest extends TestCase
{
    use RefreshDatabase;

    /** Values from the dummy report; none may appear in the output, a log or the database. */
    private const VALUES = ['AISHA', 'Aisha', 'MOHAMED', 'A990001', '1990-03-12', '12-Mar-1990', 'W-0000102321', 'SAMPLE BANK', '45500'];

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(KycDocumentStore::DISK);
        // A dummy "report" whose bytes contain the values, so a leak of the file would show.
        $this->file = tempnam(sys_get_temp_dir(), 'pb69').'.pdf';
        file_put_contents($this->file, '%PDF-1.7 SAMPLE AISHA MOHAMED IBRAHIM A990001 12-Mar-1990 W-0000102321/2026 SAMPLE BANK 45500');
    }

    protected function tearDown(): void
    {
        File::delete($this->file);
        parent::tearDown();
    }

    private function checkFormat(array $answer): string
    {
        Http::fake(['risk-service.test/credit-report/format' => Http::response($answer)]);
        Log::spy();

        $code = Artisan::call('credit-report:check-format', ['path' => $this->file]);
        $this->assertSame(0, $code);

        return Artisan::output();
    }

    private function assertNothingKept(string $output): void
    {
        foreach (self::VALUES as $value) {
            $this->assertStringNotContainsString($value, $output, "The output shows {$value}.");
        }
        foreach (['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug', 'log', 'write'] as $level) {
            Log::shouldNotHaveReceived($level);
        }
        $this->assertSame([0, 0, 0], [AuditLog::count(), KycDocument::count(), CreditReportCheck::count()]);
        $this->assertSame([], Storage::disk(KycDocumentStore::DISK)->allFiles());
    }

    public function test_tc_69_f01_it_prints_the_pdf_type_and_yes_or_no_for_each_section_and_field(): void
    {
        $output = $this->checkFormat(CreditReportChecksTest::fixture('format-clean'));

        $this->assertStringContainsString('PDF type: text', $output);
        $this->assertStringContainsString('Title "Self Inquiry Consumer Credit Report" found: yes', $output);
        $this->assertMatchesRegularExpression('/\| overview\s+\| yes\s+\|/', $output);
        $this->assertMatchesRegularExpression('/\| open_accounts.days_past_due\s+\| yes\s+\|/', $output);
        $this->assertNothingKept($output);
        // The file went to the risk service, and nowhere else.
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/credit-report/format') && str_contains($request->body(), 'A990001'));
        Http::assertSentCount(1);
    }

    public function test_tc_69_f02_a_value_in_the_answer_is_never_printed(): void
    {
        $output = $this->checkFormat([
            'pdf_type' => 'AISHA MOHAMED IBRAHIM',
            'title_found' => 'A990001',
            'sections' => ['subject' => true, 'name' => 'AISHA MOHAMED IBRAHIM', 'A990001' => true, 'W-0000102321' => false],
            'fields' => ['date_of_birth' => '1990-03-12', 'report_number' => ['W-0000102321/2026'], 'national_id' => false],
            'report' => ['name' => 'AISHA MOHAMED IBRAHIM'],
        ]);

        $this->assertStringContainsString('PDF type: unknown', $output);
        $this->assertMatchesRegularExpression('/\| subject\s+\| yes\s+\|/', $output);
        $this->assertMatchesRegularExpression('/\| national_id\s+\| no\s+\|/', $output);
        $this->assertStringContainsString("6 part(s) of the answer weren't a name with yes or no, so they weren't shown.", $output);
        $this->assertNothingKept($output);
    }

    public function test_tc_69_f03_when_the_service_is_down_it_says_so_without_the_error_details(): void
    {
        Http::fake(['risk-service.test/credit-report/format' => Http::response('AISHA MOHAMED IBRAHIM A990001', 500)]);

        $code = Artisan::call('credit-report:check-format', ['path' => $this->file]);

        $this->assertSame(1, $code);
        $this->assertSame("The risk service didn't answer. Start it (composer run dev) and try again.", trim(Artisan::output()));
    }

    public function test_tc_69_f04_a_missing_file_is_refused_before_anything_is_sent(): void
    {
        Http::fake();

        $this->assertSame(1, Artisan::call('credit-report:check-format', ['path' => '/no/such/report.pdf']));
        $this->assertSame("That file doesn't exist or can't be read.", trim(Artisan::output()));
        Http::assertNothingSent();
    }
}
