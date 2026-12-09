<?php

namespace App\Support\Search;

use App\Models\Campaign;
use App\Models\RepaymentSchedule;
use App\Support\Money;
use App\Support\SchedulePresenter;

/**
 * One result of the global search (PB-71), the same shape in every scope and group, for the
 * command palette and the search page:
 *
 *   group         records, marketplace or pages (GlobalSearch)
 *   ref           its reference number, or null (a page, a marketplace campaign, a document)
 *   type          what kind of thing it is, in plain words ("Pledge", "Page")
 *   title         a short label
 *   detail        one line more, or null
 *   url           the page that shows it, or null (a transfer the admin sees on the search page)
 *   status        a StatusBadge status, or null
 *   status_label  the badge's words when they differ from StatusBadge's own, or null
 *   amount        a decimal string ("1500.00") for <Money>, or null
 */
final class SearchResult
{
    /**
     * @return array<string, mixed>
     */
    public static function make(string $group, ?string $ref, string $type, string $title, ?string $detail, ?string $url, ?string $status = null, ?string $amount = null, ?string $statusLabel = null): array
    {
        return [
            'group' => $group,
            'ref' => $ref,
            'type' => $type,
            'title' => $title,
            'detail' => $detail,
            'url' => $url,
            'status' => $status,
            'status_label' => $statusLabel,
            'amount' => $amount,
        ];
    }

    /**
     * "Instalment 3", or "Planned capital return 3" for a Mudarabah, which is never called an
     * instalment (PB-34): the schedule's own words.
     */
    public static function scheduleLabel(RepaymentSchedule $row): string
    {
        return SchedulePresenter::labels($row->campaign)['row'].' '.$row->instalment_no;
    }

    /** What the row is for: capital plus any return, as the schedule shows it. */
    public static function scheduleAmount(RepaymentSchedule $row): string
    {
        return Money::fromCents(Money::fromDatabase($row->capital_due) + ($row->return_due === null ? 0 : Money::fromDatabase($row->return_due)));
    }

    /**
     * Where a schedule row stands, as its schedule words it (SchedulePresenter::state, so a
     * Mudarabah row is never "late"), with the StatusBadge status that matches.
     *
     * @return array{0: string, 1: string}
     */
    public static function scheduleState(RepaymentSchedule $row): array
    {
        $row->loadMissing('businessReports');
        [$state, $label] = SchedulePresenter::state($row->campaign, $row, Campaign::today());

        $badge = match ($state) {
            SchedulePresenter::STATE_PAID => 'paid',
            SchedulePresenter::STATE_DUE => 'due',
            SchedulePresenter::STATE_LATE => 'late',
            SchedulePresenter::STATE_AWAITING, SchedulePresenter::STATE_REVIEW => 'pending',
            SchedulePresenter::STATE_CLOSED => 'closed',
            default => 'draft',
        };

        return [$badge, $label];
    }
}
