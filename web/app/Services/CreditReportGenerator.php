<?php

namespace App\Services;

use App\Models\User;
use App\Support\KycFields;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * PB-69: makes a SAMPLE credit report for a demo or test person with the risk service's
 * generator (risk-service/credit_report/generate.py), for demo:make-credit-report, the demo
 * seeder and the UAT sample files. Every report is marked SAMPLE, made up, and for a fictional
 * A99xxxx national ID: the generator refuses any other. Never run on a real report.
 *
 * The generator writes the PDF to stdout (`--out -`), so nothing is left on disk, and tests fake
 * it with the Process facade (Laravel's CI has no Python).
 */
class CreditReportGenerator
{
    public const VARIANTS = ['clean', 'name-mismatch', 'id-mismatch', 'dob-mismatch', 'stale', 'overdue', 'non-performing', 'suit-or-dishonour', 'undeclared-debt', 'scanned'];

    /**
     * A report matching what the account says: name, date of birth, national ID, and open loans
     * whose instalments add up to the declared monthly repayments.
     */
    public function forUser(User $user, string $variant = 'clean', ?CarbonInterface $generatedOn = null): string
    {
        $repayments = (int) round((float) KycFields::current($user, 'monthly_debt_repayments'));
        $lines = (int) (KycFields::current($user, 'open_credit_lines') ?? 1);

        return $this->generate([
            'name' => $user->name,
            'dob' => $user->date_of_birth ?? throw new RuntimeException("{$user->email} has no date of birth to put on a report."),
            'nid' => KycFields::current($user, 'national_id_no') ?? throw new RuntimeException("{$user->email} has no national ID to put on a report."),
            'accounts' => $repayments > 0 ? max(1, min($lines, 4)) : 0,
            'monthly_repayments' => $repayments,
        ], $variant, $generatedOn ?? now());
    }

    /**
     * @param  array{name: string, dob: string, nid: string, accounts: int, monthly_repayments: int}  $person
     */
    public function generate(array $person, string $variant, CarbonInterface $generatedOn): string
    {
        if (! in_array($variant, self::VARIANTS, true)) {
            throw new RuntimeException("Unknown variant {$variant}. Choose one of: ".implode(', ', self::VARIANTS).'.');
        }
        if (! str_starts_with($person['nid'], 'A99')) {
            throw new RuntimeException('SAMPLE reports are only made for fictional A99xxxx national IDs.');
        }

        $result = Process::path(config('services.risk.path'))->timeout(60)->run([
            config('services.risk.python'), '-m', 'credit_report.generate', '--out', '-',
            '--name', $person['name'], '--dob', $person['dob'], '--nid', $person['nid'],
            '--report-date', $generatedOn->toDateString(), '--accounts', (string) $person['accounts'],
            '--monthly-repayments', (string) $person['monthly_repayments'], '--variant', $variant,
        ]);

        if (! $result->successful() || ! str_starts_with($result->output(), '%PDF')) {
            throw new RuntimeException('The SAMPLE credit report generator failed. Check RISK_SERVICE_PYTHON points at risk-service/.venv/bin/python and its requirements-dev.txt is installed. '.trim($result->errorOutput()));
        }

        return $result->output();
    }
}
