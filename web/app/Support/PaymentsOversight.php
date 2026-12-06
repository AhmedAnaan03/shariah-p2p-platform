<?php

namespace App\Support;

use App\Models\BusinessReport;
use App\Models\Campaign;
use App\Models\RepaymentSchedule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * PB-40: the payments that need an administrator's eye, one row of a schedule each, for campaigns
 * being paid back:
 *
 *  - LATE: a conventional or Murabahah instalment past its due date and not paid (no fee is
 *    ever added: late is a status, PB-35);
 *  - AWAITING_REVIEW: a Mudarabah period whose business report is waiting for a decision;
 *  - REPORT_MISSING: a Mudarabah period that has reached its planned date with no report waiting
 *    (never submitted, or the last one was not accepted). A planned capital return is not a
 *    debt, so this is never called late.
 *
 * Dates are Maldives dates (Campaign::today()). Used by the payments page, its CSV export and the
 * overview's counts, so all three always agree.
 */
final class PaymentsOversight
{
    public const LATE = 'late';

    public const AWAITING_REVIEW = 'awaiting_review';

    public const REPORT_MISSING = 'report_missing';

    public const KINDS = [
        self::LATE => 'Late instalment',
        self::AWAITING_REVIEW => 'Report waiting for review',
        self::REPORT_MISSING => 'Report not yet submitted',
    ];

    /**
     * Every row needing attention, or only one kind's.
     *
     * @return Builder<RepaymentSchedule>
     */
    public static function query(?string $kind = null): Builder
    {
        $query = RepaymentSchedule::query()
            ->where('repayment_schedules.status', '!=', 'paid')
            ->whereHas('campaign', fn ($q) => $q->where('status', Campaign::STATUS_REPAYING));

        return match ($kind) {
            self::LATE, self::AWAITING_REVIEW, self::REPORT_MISSING => $query->where(fn ($q) => self::constrain($q, $kind)),
            default => $query->where(fn ($q) => $q
                ->where(fn ($q) => self::constrain($q, self::LATE))
                ->orWhere(fn ($q) => self::constrain($q, self::AWAITING_REVIEW))
                ->orWhere(fn ($q) => self::constrain($q, self::REPORT_MISSING))),
        };
    }

    /**
     * How many rows of each kind.
     *
     * @return array<string, int>
     */
    public static function counts(): array
    {
        return collect(array_keys(self::KINDS))->mapWithKeys(fn (string $kind) => [$kind => self::query($kind)->count()])->all();
    }

    /**
     * Which kind a row (from query()) is. A Mudarabah row is waiting for review if a report for it
     * is; otherwise its report is missing.
     */
    public static function kindOf(RepaymentSchedule $row): string
    {
        if (! $row->campaign->isMudarabah()) {
            return self::LATE;
        }

        return self::submittedReport($row) !== null ? self::AWAITING_REVIEW : self::REPORT_MISSING;
    }

    public static function submittedReport(RepaymentSchedule $row): ?BusinessReport
    {
        return $row->relationLoaded('businessReports')
            ? $row->businessReports->firstWhere('status', BusinessReport::STATUS_SUBMITTED)
            : $row->businessReports()->where('status', BusinessReport::STATUS_SUBMITTED)->first();
    }

    /** Whole days from the row's date to today (0 on the day itself). */
    public static function daysSince(RepaymentSchedule $row): int
    {
        return (int) Carbon::parse($row->due_date->toDateString())->diffInDays(Carbon::parse(Campaign::today()), false);
    }

    /** @param  Builder<RepaymentSchedule>  $query */
    private static function constrain(Builder $query, string $kind): void
    {
        $today = Campaign::today();
        $submitted = fn ($q) => $q->where('status', BusinessReport::STATUS_SUBMITTED);

        match ($kind) {
            self::LATE => $query->whereHas('campaign', fn ($q) => $q->where('contract_type', '!=', Campaign::CONTRACT_MUDARABAH))
                ->whereDate('due_date', '<', $today),
            self::AWAITING_REVIEW => $query->whereHas('campaign', fn ($q) => $q->where('contract_type', Campaign::CONTRACT_MUDARABAH))
                ->whereHas('businessReports', $submitted),
            self::REPORT_MISSING => $query->whereHas('campaign', fn ($q) => $q->where('contract_type', Campaign::CONTRACT_MUDARABAH))
                ->whereDate('due_date', '<=', $today)
                ->whereDoesntHave('businessReports', $submitted),
        };
    }
}
