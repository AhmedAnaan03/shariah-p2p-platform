<?php

namespace Tests\Feature\Demo;

use App\Console\Commands\MakeCreditReport;
use App\Models\BorrowerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/**
 * PB-69: `demo:make-credit-report`, which asks the risk service's generator for a SAMPLE report
 * matching a demo account. The generator is faked (no Python in CI); what is checked is what it is
 * asked for, and where the PDF goes. The generator's own output is tested in the risk service.
 */
class MakeCreditReportTest extends TestCase
{
    use RefreshDatabase, SeedsDemo;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir().'/pb69-'.uniqid();
        self::fakeCreditReportGenerator();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    private function local(): void
    {
        $this->app['env'] = 'local';
    }

    private function aisha(string $nationalId = 'A990001'): User
    {
        $user = User::factory()->borrower()->verified()->create(['name' => 'Aisha Mohamed Ibrahim', 'email' => 'aisha@example.com', 'date_of_birth' => '1990-03-12']);
        BorrowerProfile::factory()->individual()->for($user)->create(['national_id_no' => $nationalId, 'monthly_debt_repayments' => 3000, 'open_credit_lines' => 2]);

        return $user;
    }

    public function test_tc_69_m01_a_report_matches_the_account_and_has_the_variant_asked_for(): void
    {
        $this->local();
        $this->aisha();
        $out = "{$this->folder}/report.pdf";

        $this->artisan('demo:make-credit-report', ['email' => 'aisha@example.com', '--variant' => 'overdue', '--date' => '2026-11-30', '--out' => $out])
            ->expectsOutput($out)->assertSuccessful();

        $this->assertStringStartsWith('%PDF', file_get_contents($out));
        Process::assertRan(function (PendingProcess $process) {
            $args = $process->command;

            return $args[1] === '-m' && $args[2] === 'credit_report.generate'
                && array_slice($args, 3) === ['--out', '-', '--name', 'Aisha Mohamed Ibrahim', '--dob', '1990-03-12', '--nid', 'A990001',
                    '--report-date', '2026-11-30', '--accounts', '2', '--monthly-repayments', '3000', '--variant', 'overdue'];
        });
    }

    public function test_tc_69_m02_only_fictional_a99_ids_and_known_variants(): void
    {
        $this->local();
        $this->aisha('A123456');

        $this->artisan('demo:make-credit-report', ['email' => 'aisha@example.com'])
            ->expectsOutput('SAMPLE reports are only made for fictional A99xxxx national IDs.')->assertFailed();
        $this->artisan('demo:make-credit-report', ['email' => 'aisha@example.com', '--variant' => 'forged'])->assertFailed();
        $this->artisan('demo:make-credit-report', ['email' => 'nobody@example.com'])->assertFailed();
        Process::assertNothingRan();
    }

    public function test_tc_69_m03_it_only_runs_in_the_local_environment(): void
    {
        $this->aisha();

        $this->artisan('demo:make-credit-report', ['email' => 'aisha@example.com'])->expectsOutput(MakeCreditReport::ONLY_LOCAL)->assertFailed();
        Process::assertNothingRan();
    }

    public function test_tc_69_m04_the_uat_files_are_one_matching_report_per_borrowing_tester_and_one_mismatch(): void
    {
        $this->seedDemo();
        $this->local();
        $this->artisan('demo:make-credit-report', ['--uat' => true, '--to' => $this->folder, '--date' => '2027-01-15'])->assertSuccessful();

        $files = array_map('basename', File::files($this->folder));
        $this->assertEqualsCanonicalizing([
            'SAMPLE-credit-report-borrower-tester1.pdf', 'SAMPLE-credit-report-borrower-tester2.pdf', 'SAMPLE-credit-report-borrower-tester3.pdf',
            'SAMPLE-credit-report-borrower-tester4.pdf', 'SAMPLE-credit-report-individual-tester1.pdf', 'SAMPLE-credit-report-individual-tester2-name-mismatch.pdf',
            'SAMPLE-credit-report-individual-tester2.pdf', 'SAMPLE-credit-report-sme-tester1.pdf', 'SAMPLE-credit-report-sme-tester2.pdf',
            'SAMPLE-credit-report-tester1.pdf', 'SAMPLE-credit-report-tester2.pdf',
            // Every other required upload, as a labelled dummy.
            'SAMPLE-business-bank-statements.pdf', 'SAMPLE-business-registration-certificate.pdf', 'SAMPLE-business-report-document.pdf',
            'SAMPLE-financial-statement.pdf', 'SAMPLE-national-id-card.pdf', 'SAMPLE-proof-of-address.pdf', 'SAMPLE-salary-slip.pdf',
        ], $files);
        $this->assertStringContainsString('Not a real document.', file_get_contents("{$this->folder}/SAMPLE-salary-slip.pdf"));
        // Every tester's report uses their fictional A99 ID, and a tester who hasn't given
        // finances yet gets the repayments the UAT guide tells them to declare.
        // (The demo seed ran the generator too, so only this run's date is counted.)
        Process::assertRanTimes(fn (PendingProcess $process) => in_array('2027-01-15', $process->command, true), 11);
        Process::assertDidntRun(fn (PendingProcess $process) => ! str_starts_with($process->command[array_search('--nid', $process->command) + 1], 'A99'));
        Process::assertRan(fn (PendingProcess $process) => in_array('Hawwa Rishma', $process->command, true)
            && $process->command[array_search('--monthly-repayments', $process->command) + 1] === '2000');
    }
}
