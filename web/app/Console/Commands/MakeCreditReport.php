<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\DemoCommand;
use App\Models\KycDocument;
use App\Models\User;
use App\Services\CreditReportGenerator;
use App\Support\KycFields;
use Database\Seeders\Demo\Testers;
use Database\Seeders\DemoData;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * DEMO TOOL, local environment only (PB-69): make a SAMPLE MMA credit report PDF matching a demo
 * account (name, date of birth, national ID, declared repayments), or one of its variants with a
 * problem the automatic checks should find. Every report is marked SAMPLE and made up, for a
 * fictional A99xxxx ID. Never use it on, or to imitate, a real person's report.
 *
 *   php artisan demo:make-credit-report hussain.areef@example.com
 *   php artisan demo:make-credit-report borrower-tester1@amanah.test --variant=overdue
 *   php artisan demo:make-credit-report --uat      the UAT testers' files in docs/uat/sample-documents
 *
 * Variants: clean, name-mismatch, id-mismatch, dob-mismatch, stale, overdue, non-performing,
 * suit-or-dishonour, undeclared-debt, scanned.
 */
#[Signature('demo:make-credit-report {email? : The demo account the report is for} {--variant=clean : A problem to put in the report} {--date= : The generated date, YYYY-MM-DD (default today)} {--out= : Where to write the PDF} {--uat : Make the UAT testers\' files} {--to= : The folder for --uat (default docs/uat/sample-documents)}')]
#[Description('DEMO TOOL (local only): make a SAMPLE credit report PDF matching a demo account')]
class MakeCreditReport extends Command
{
    use DemoCommand;

    /** For a tester who hasn't given finances yet (Apply for financing): the UAT guide says to declare this. */
    public const UAT_REPAYMENTS = 2000;

    /** The UAT files: one matching report per tester who borrows or can apply, and one mismatch. */
    public const UAT_MISMATCH = ['individual-tester2@amanah.test', 'name-mismatch'];

    /** With --uat, a labelled dummy PDF for every other document a flow requires. */
    public const UAT_DOCUMENTS = ['national_id', 'proof_of_address', 'salary_slip', 'business_registration', 'financial_statement',
        KycDocument::TYPE_BANK_STATEMENT, KycDocument::TYPE_BUSINESS_REPORT];

    public function handle(CreditReportGenerator $generator): int
    {
        if (! $this->local()) {
            return self::FAILURE;
        }
        $date = $this->option('date') ? Carbon::parse($this->option('date')) : now();

        try {
            if ($this->option('uat')) {
                return $this->uat($generator, $date);
            }

            $user = User::where('email', $this->argument('email'))->first();
            if ($user === null) {
                $this->error('No account has that email. Run demo:reset, or pass a demo account\'s email.');

                return self::FAILURE;
            }
            $variant = (string) $this->option('variant');
            $out = $this->option('out') ?: storage_path('app/demo-credit-reports/SAMPLE-credit-report-'.Str::before($user->email, '@')."-{$variant}.pdf");
            $this->write($out, $generator->forUser($user, $variant, $date));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function uat(CreditReportGenerator $generator, Carbon $date): int
    {
        $folder = $this->option('to') ?: base_path('../docs/uat/sample-documents');
        $emails = array_column([...Testers::BOTH, ...Testers::BORROWERS, ...Testers::NEW, ...Testers::SMES], 0);
        $users = User::whereIn('email', $emails)->with(['borrowerProfile', 'investorProfile'])->get()->keyBy('email');
        if ($users->count() !== count($emails)) {
            $this->error('The UAT testers aren\'t all in the database. Run demo:reset first.');

            return self::FAILURE;
        }

        foreach ([...array_map(fn ($email) => [$email, 'clean'], $emails), self::UAT_MISMATCH] as [$email, $variant]) {
            $user = $users[$email];
            $pdf = $user->borrowerProfile?->monthly_debt_repayments === null
                ? $generator->generate(['name' => $user->name, 'dob' => $user->date_of_birth, 'nid' => (string) KycFields::current($user, 'national_id_no'),
                    'accounts' => 1, 'monthly_repayments' => self::UAT_REPAYMENTS], $variant, $date)
                : $generator->forUser($user, $variant, $date);
            $suffix = $variant === 'clean' ? '' : "-{$variant}";
            $this->write("{$folder}/SAMPLE-credit-report-".Str::before($email, '@')."{$suffix}.pdf", $pdf);
        }
        foreach (self::UAT_DOCUMENTS as $type) {
            $label = KycDocument::TYPE_LABELS[$type];
            $this->write("{$folder}/SAMPLE-".Str::slug($label).'.pdf', DemoData::pdf("SAMPLE {$label}"));
        }
        $this->info('Generated on '.$date->format('j M Y').': upload them within 30 days, or run this again before the session.');

        return self::SUCCESS;
    }

    private function write(string $path, string $pdf): void
    {
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }
        file_put_contents($path, $pdf);
        $this->line($path);
    }
}
