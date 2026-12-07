<?php

namespace App\Support;

use App\Models\CreditReportCheck;
use App\Models\KycDocument;
use App\Services\CreditReportChecker;
use Carbon\CarbonImmutable;

/**
 * PB-69: the Credit report panel on the administrator's review pages (account verification, KYC
 * update or financing application, financing request): the status pill, the checks, a compact
 * summary of the report (open facilities, total instalments, the 24-month days-past-due strip)
 * and links to open the PDF and re-run the checks.
 *
 * For administrators only. A borrower is only ever told "Credit report received".
 */
final class CreditReportPresenter
{
    public const DISCLAIMER = 'These checks compare the report with the application. They can’t confirm the report was issued by MMA.';

    public const UNAVAILABLE_LABEL = 'Couldn’t check automatically';

    public const NOT_CHECKED_LABEL = 'Not checked automatically';

    /**
     * @return array<string, mixed>|null null when there is no report to show
     */
    public static function forAdmin(?KycDocument $document): ?array
    {
        if ($document === null) {
            return null;
        }
        $check = $document->creditReportCheck;

        return [
            'status' => $check?->status,
            'label' => self::label($check),
            'tone' => match ($check?->status) {
                CreditReportCheck::STATUS_CLEAR => 'success',
                CreditReportCheck::STATUS_REVIEW => 'warning',
                default => 'neutral',
            },
            'disclaimer' => self::DISCLAIMER,
            // A report attached to a request before PB-69 was never read.
            'notChecked' => $check === null ? 'This report was attached before reports were checked automatically. Open it and compare it with the application.' : null,
            'checks' => $check?->checks ?? [],
            'summary' => $check?->generated_on === null ? null : self::summary($check),
            'checkedAt' => $check?->checked_at?->toIso8601String(),
            'document' => ['name' => $document->original_name, 'url' => route('documents.show', $document)],
            'recheckUrl' => $check === null ? null : route('admin.credit-report-checks.recheck', $check),
            'needsNote' => CreditReports::needsNote($check),
        ];
    }

    private static function label(?CreditReportCheck $check): string
    {
        if ($check === null) {
            return self::NOT_CHECKED_LABEL;
        }

        return $check->unreadable_reason === CreditReportCheck::UNAVAILABLE && $check->status === CreditReportCheck::STATUS_REVIEW
            ? self::UNAVAILABLE_LABEL
            : $check->label();
    }

    /** @return array<string, mixed> */
    private static function summary(CreditReportCheck $check): array
    {
        $open = $check->open_accounts ?? [];

        return [
            'reportNumber' => $check->report_number,
            'generatedOn' => $check->generated_on->format(CreditReportChecker::DATE_FORMAT),
            'openFacilities' => count($open),
            'totalInstalments' => Money::format((int) round(array_sum(array_map(fn ($a) => (float) ($a['instalment'] ?? 0), $open)) * 100)),
            'months' => self::months($check->generated_on->toImmutable(), $open),
        ];
    }

    /**
     * The 24 months of the days-past-due history, oldest first (as read left to right), each the
     * worst across the open facilities: "OK", a number of days, or null where the report has no
     * data (ND).
     *
     * @param  list<array<string, mixed>>  $open
     * @return list<array{label: string, value: string|int|null}>
     */
    public static function months(CarbonImmutable $generated, array $open): array
    {
        $months = [];
        for ($i = 23; $i >= 0; $i--) {
            $values = array_map(fn ($account) => $account['days_past_due'][$i] ?? null, $open);
            $late = array_filter($values, 'is_int');
            $months[] = [
                'label' => $generated->startOfMonth()->subMonthsNoOverflow($i)->format('M Y'),
                'value' => $late !== [] ? max($late) : (in_array('OK', $values, true) ? 'OK' : null),
            ];
        }

        return $months;
    }
}
