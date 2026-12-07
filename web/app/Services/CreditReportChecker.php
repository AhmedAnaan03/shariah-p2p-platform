<?php

namespace App\Services;

use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * PB-69: the automatic checks on a credit report, as plain functions of what was read from the
 * report and what the application says. No database, no HTTP: CreditReportChecks gathers the
 * inputs and saves the result, which keeps every rule easy to test with a table of cases.
 *
 * Each check is {key, label, passed, detail}. `detail` says what was compared in plain words,
 * with both values where they differ ("Date of birth: application 12-Mar-1990, report
 * 21-Mar-1990"), for the administrator only. Nothing here decides anything: a failed check
 * means "Manual review needed", never a refusal.
 *
 * These checks compare the report with the application. They can't confirm the report was
 * issued by MMA.
 */
final class CreditReportChecker
{
    /** A report must have been generated at most this many days before it was uploaded. */
    public const FRESH_DAYS = 30;

    /** Declared commitments may differ from the report by up to the larger of these. */
    public const COMMITMENT_TOLERANCE_MVR = 500;

    public const COMMITMENT_TOLERANCE_PERCENT = 10;

    /** The only classification that isn't a finding. */
    public const PERFORMING = 'Pass';

    public const LABELS = [
        'readable' => 'Readable',
        'fresh' => 'Fresh',
        'unique' => 'Unique report number',
        'name' => 'Name',
        'date_of_birth' => 'Date of birth',
        'national_id' => 'National ID',
        'findings' => 'Credit findings',
        'commitments' => 'Declared commitments',
    ];

    public const UNREADABLE = [
        'image_only' => 'The PDF is a scan or photo, so its text can’t be read. Ask for the PDF as downloaded from MMA.',
        'unrecognised' => 'This doesn’t look like an MMA Self Inquiry Consumer Credit Report.',
        'invalid' => 'The file couldn’t be opened as a PDF.',
        'unavailable' => 'Couldn’t check automatically: the risk service didn’t answer. Re-run the checks, or review the report by hand.',
    ];

    /** Dates in the checks are written as the report writes them: 12-Mar-1990. */
    public const DATE_FORMAT = 'd-M-Y';

    /**
     * Every check on a report that was read.
     *
     * @param  array<string, mixed>  $report  CreditReportClient::parse()['report']
     * @param  array{name: ?string, date_of_birth: ?string, national_id: ?string, monthly_debt_repayments: ?string}  $application
     * @param  ?string  $duplicateOf  the reference of another account that uploaded the same report number
     * @return list<array{key: string, label: string, passed: bool, detail: string}>
     */
    public static function run(array $report, array $application, CarbonImmutable $uploadedOn, ?string $duplicateOf): array
    {
        return [
            self::check('readable', true, 'The report was read.'),
            self::fresh($report['generated_on'] ?? null, $uploadedOn),
            self::unique($report['report_number'] ?? null, $duplicateOf),
            self::name($application['name'], $report['name'] ?? null),
            self::exact('date_of_birth', self::date($application['date_of_birth']), self::date($report['date_of_birth'] ?? null)),
            self::exact('national_id', self::id($application['national_id']), self::id($report['national_id'] ?? null)),
            self::findings($report),
            self::commitments($application['monthly_debt_repayments'], $report['open_accounts'] ?? []),
        ];
    }

    /**
     * A report that couldn't be read: only the Readable check, failed.
     *
     * @return list<array{key: string, label: string, passed: bool, detail: string}>
     */
    public static function unreadable(string $reason): array
    {
        return [self::check('readable', false, self::UNREADABLE[$reason] ?? self::UNREADABLE['unrecognised'])];
    }

    /** @return array{key: string, label: string, passed: bool, detail: string} */
    public static function fresh(?string $generatedOn, CarbonImmutable $uploadedOn): array
    {
        if ($generatedOn === null) {
            return self::check('fresh', false, 'The report’s generated date couldn’t be read.');
        }
        // Both calendar dates in the upload's timezone (Malé), so the gap is whole days.
        $generated = CarbonImmutable::parse($generatedOn, $uploadedOn->getTimezone())->startOfDay();
        $uploaded = $uploadedOn->startOfDay();
        $days = (int) $generated->diffInDays($uploaded, false);

        if ($days < 0) {
            return self::check('fresh', false, 'Generated '.$generated->format(self::DATE_FORMAT).', after it was uploaded on '.$uploaded->format(self::DATE_FORMAT).'.');
        }
        $when = 'Generated '.$generated->format(self::DATE_FORMAT).', '.self::days($days).' before it was uploaded on '.$uploaded->format(self::DATE_FORMAT);

        return $days <= self::FRESH_DAYS
            ? self::check('fresh', true, $when.'.')
            : self::check('fresh', false, $when.' (the limit is '.self::FRESH_DAYS.' days).');
    }

    /** @return array{key: string, label: string, passed: bool, detail: string} */
    public static function unique(?string $reportNumber, ?string $duplicateOf): array
    {
        if ($reportNumber === null) {
            return self::check('unique', false, 'The report number couldn’t be read.');
        }

        return $duplicateOf === null
            ? self::check('unique', true, 'No other account has uploaded report '.$reportNumber.'.')
            : self::check('unique', false, 'Report '.$reportNumber.' was also uploaded by account '.$duplicateOf.'.');
    }

    /**
     * The same name parts in the same order, ignoring case, spacing and punctuation only. A
     * missing or extra part, or a different spelling, is a mismatch.
     *
     * @return array{key: string, label: string, passed: bool, detail: string}
     */
    public static function name(?string $application, ?string $report): array
    {
        if (blank($application) || blank($report)) {
            return self::check('name', false, 'Name: '.self::both($application, $report));
        }

        return self::nameParts($application) === self::nameParts($report)
            ? self::check('name', true, 'The name matches the application.')
            : self::check('name', false, 'Name: application '.$application.', report '.$report);
    }

    /** @return list<string> */
    public static function nameParts(string $name): array
    {
        $plain = preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($name));

        return array_values(array_filter(explode(' ', (string) $plain), fn ($part) => $part !== ''));
    }

    /**
     * Anything on the report that an administrator should look at: amounts overdue now, late
     * payments in the 24-month history, a classification other than Pass, a restructured or
     * written-off facility, suits and dishonoured cheques.
     *
     * @param  array<string, mixed>  $report
     * @return array{key: string, label: string, passed: bool, detail: string}
     */
    public static function findings(array $report): array
    {
        $open = $report['open_accounts'] ?? [];
        $overview = $report['overview'] ?? [];
        $found = [];

        $overdue = array_filter($open, fn ($account) => ($account['overdue'] ?? 0) > 0);
        if ($overdue !== []) {
            $found[] = 'overdue now: '.self::mvr(array_sum(array_column($overdue, 'overdue'))).' on '.self::count(count($overdue), 'facility', 'facilities');
        }

        $late = array_filter(array_merge(...array_map(fn ($account) => $account['days_past_due'] ?? [], $open ?: [[]])), 'is_int');
        $worst = max([0, ...$late, (int) ($overview['max_days_overdue_12m'] ?? 0)]);
        if ($worst > 0) {
            $found[] = 'late in the last 24 months: up to '.$worst.' days past due';
        }

        $classes = array_count_values(array_filter(array_map(fn ($account) => $account['classification'] ?? null, $open), fn ($class) => $class !== null && $class !== self::PERFORMING));
        foreach ($classes as $class => $n) {
            $found[] = self::count($n, 'facility', 'facilities').' classified '.$class;
        }

        foreach ($open as $account) {
            if (filled($account['restructured_on'] ?? null)) {
                $found[] = 'restructured on '.self::date($account['restructured_on']);
            }
        }

        foreach ($report['closed_accounts'] ?? [] as $account) {
            if (($account['written_off'] ?? 0) > 0) {
                $found[] = 'written off on a closed facility: '.self::mvr($account['written_off']);
            } elseif (filled($account['classification_at_closure'] ?? null) && $account['classification_at_closure'] !== self::PERFORMING) {
                $found[] = 'a facility closed while classified '.$account['classification_at_closure'];
            }
        }

        if (($report['suits'] ?? 0) > 0) {
            $found[] = self::count($report['suits'], 'suit', 'suits').' filed';
        }
        if (($report['dishonours'] ?? 0) > 0) {
            $found[] = self::count($report['dishonours'], 'dishonoured cheque', 'dishonoured cheques');
        }

        return $found === []
            ? self::check('findings', true, 'No overdue amounts, late payments, suits or dishonoured cheques.')
            : self::check('findings', false, ucfirst(implode('; ', $found)).'.');
    }

    /**
     * The monthly instalments on the report's open facilities against "Monthly repayments outside
     * this platform" on the application. Home and housing loans aren't counted, because the form
     * asks borrowers to leave a home loan out.
     *
     * @param  list<array<string, mixed>>  $openAccounts
     * @return array{key: string, label: string, passed: bool, detail: string}
     */
    public static function commitments(?string $declared, array $openAccounts): array
    {
        $counted = array_filter($openAccounts, fn ($account) => ! preg_match('/\b(home|housing)\b/i', (string) ($account['product'] ?? '')));
        $onReport = (float) array_sum(array_map(fn ($account) => (float) ($account['instalment'] ?? 0), $counted));
        $note = count($counted) < count($openAccounts) ? ' (home loans not counted)' : '';

        if ($declared === null) {
            return self::check('commitments', false, 'Declared commitments: the application has no monthly repayments to compare; the report shows '.self::mvr($onReport).' a month'.$note.'.');
        }

        $difference = abs((float) $declared - $onReport);
        $allowed = max(self::COMMITMENT_TOLERANCE_MVR, $onReport * self::COMMITMENT_TOLERANCE_PERCENT / 100);
        $values = 'application '.self::mvr($declared).' a month, report '.self::mvr($onReport).' a month'.$note;

        return $difference <= $allowed
            ? self::check('commitments', true, 'Declared commitments match the report: '.$values.'.')
            : self::check('commitments', false, 'Declared commitments: '.$values.'. The difference, '.self::mvr($difference).', is more than '.self::mvr($allowed).'.');
    }

    /** @return array{key: string, label: string, passed: bool, detail: string} */
    private static function exact(string $key, ?string $application, ?string $report): array
    {
        $label = self::LABELS[$key];

        return $application !== null && $application === $report
            ? self::check($key, true, "The {$label} matches the application.")
            : self::check($key, false, "{$label}: ".self::both($application, $report));
    }

    /** @return array{key: string, label: string, passed: bool, detail: string} */
    private static function check(string $key, bool $passed, string $detail): array
    {
        return ['key' => $key, 'label' => self::LABELS[$key], 'passed' => $passed, 'detail' => $detail];
    }

    private static function both(?string $application, ?string $report): string
    {
        return 'application '.(blank($application) ? 'not given' : $application).', report '.(blank($report) ? 'not found' : $report);
    }

    /** 1990-03-12 as 12-Mar-1990; null stays null. */
    private static function date(?string $date): ?string
    {
        return blank($date) ? null : CarbonImmutable::parse($date)->format(self::DATE_FORMAT);
    }

    /** National IDs compared without case, spaces or punctuation: "a 990-001" is A990001. */
    private static function id(?string $id): ?string
    {
        $plain = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $id));

        return $plain === '' ? null : $plain;
    }

    /** MVR 1,234.50 for an amount in rufiyaa (the report's and the profile's unit). */
    private static function mvr(float|int|string $amount): string
    {
        return Money::format((int) round((float) $amount * 100));
    }

    private static function days(int $n): string
    {
        return $n === 1 ? '1 day' : "{$n} days";
    }

    private static function count(int $n, string $one, string $many): string
    {
        return $n.' '.($n === 1 ? $one : $many);
    }
}
