<?php

namespace App\Support;

use App\Models\CreditReportCheck;
use App\Models\KycDocument;
use App\Services\CreditReportChecker;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;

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

    /** The queue filter: each value and its label. */
    public const QUEUE_FILTERS = [
        'review' => 'Manual review needed',
        'checking' => 'Checking',
        'clear' => 'No manual review needed',
        'none' => 'No checked report',
    ];

    /** Sorting the column ascending puts what needs attention first. */
    private const QUEUE_RANK = ['review' => 0, 'checking' => 1, 'clear' => 2, 'none' => 3];

    /**
     * The credit report column in a review queue: a short status, its pill and its sort rank.
     * "none" is no report, or one attached before reports were checked automatically.
     *
     * @return array{status: string, label: string, tone: string, rank: int}
     */
    public static function forQueue(?KycDocument $document): array
    {
        $check = $document?->creditReportCheck;
        $status = $check?->status ?? 'none';

        return [
            'status' => $status,
            'label' => match (true) {
                $document === null => 'No report',
                $check === null => self::NOT_CHECKED_LABEL,
                default => self::label($check),
            },
            'tone' => ['review' => 'warning', 'clear' => 'success'][$status] ?? 'neutral',
            'rank' => self::QUEUE_RANK[$status],
        ];
    }

    /**
     * A queue's credit report filter, through the relation to the report ("creditReport" on a
     * KYC update, "usedCreditReport" on a request). "none": no report, or one never checked.
     */
    public static function filter(Builder $query, string $relation, ?string $status): Builder
    {
        return match ($status) {
            null => $query,
            'none' => $query->whereDoesntHave("{$relation}.creditReportCheck"),
            default => $query->whereHas("{$relation}.creditReportCheck", fn ($checks) => $checks->where('status', $status)),
        };
    }

    /**
     * Order a queue by its credit report column: `$checkFor` narrows credit_report_checks to the
     * row's report. Ascending puts reports needing manual review first and rows without one last.
     */
    public static function orderBy(Builder $query, Closure $checkFor, string $direction): Builder
    {
        $rank = $checkFor(CreditReportCheck::query()->toBase()
            ->selectRaw("case credit_report_checks.status when 'review' then 0 when 'checking' then 1 else 2 end")
            ->limit(1));

        return $query->orderByRaw('coalesce(('.$rank->toSql().'), 3) '.($direction === 'desc' ? 'desc' : 'asc'), $rank->getBindings());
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
