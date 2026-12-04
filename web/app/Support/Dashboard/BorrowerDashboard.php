<?php

namespace App\Support\Dashboard;

use App\Models\Campaign;
use App\Models\RepaymentSchedule;
use App\Models\User;
use App\Services\BusinessReportService;
use App\Services\WalletLedger;
use App\Support\CampaignPresenter;
use App\Support\CashFlow\CashFlowCalendar;
use App\Support\Money;
use App\Support\PlatformActivity;
use App\Support\RepaymentHistory;
use App\Support\RiskPresenter;
use App\Support\SchedulePresenter;
use Illuminate\Support\Collection;

/**
 * What the borrower / SME dashboard shows (PB-38). It summarises and links: the figures come
 * from the schedules (PlatformActivity, RepaymentHistory) and the ledger, and each widget links
 * to the request page that has the full schedule, pay panel, reports and assessment.
 *
 * It takes a user and never checks their role, so an account with both portals could call it
 * later without changes (decisions.md, the one-account note).
 *
 * Mudarabah wording follows SchedulePresenter: a planned capital return, never an instalment,
 * never owed or late.
 */
final class BorrowerDashboard
{
    /** How many active requests the dashboard lists before "View all". */
    public const LIST_LIMIT = 5;

    /** Requests still in progress: being reviewed, raising, paid out or being paid back. */
    public const ACTIVE = [Campaign::STATUS_SUBMITTED, Campaign::STATUS_LIVE, Campaign::STATUS_FUNDED, Campaign::STATUS_REPAYING];

    public const NEXT_PAYMENT = 'Next payment due';

    public const NEXT_CAPITAL_RETURN = 'Next planned capital return';

    /** Under "Payments made on time", when nothing has been due yet or nothing can be. */
    public const NO_PAYMENTS_YET = 'No payments due yet';

    public const ONLY_MUDARABAH = 'A Mudarabah has no fixed payments, so it isn’t counted here.';

    /**
     * @return array<string, mixed>
     */
    public static function for(User $borrower): array
    {
        $campaigns = $borrower->campaigns()->withFunding()->latest('id')->get();
        $next = $campaigns->where('status', Campaign::STATUS_REPAYING)
            ->mapWithKeys(fn (Campaign $campaign) => [$campaign->id => self::nextRow($campaign)])
            ->filter();
        $history = RepaymentHistory::for($borrower);
        $active = $campaigns->whereIn('status', self::ACTIVE)->values();

        return [
            'hasRequests' => $campaigns->isNotEmpty(),
            'stats' => [
                'next' => self::soonest($campaigns, $next->all()),
                // "—" for the amount outstanding until something has been financed.
                'hasFunded' => $history['fundedCampaigns'] > 0,
                'outstanding' => Money::fromCents(PlatformActivity::outstandingCents($borrower)),
                'outstandingNote' => PlatformActivity::outstandingNote($borrower),
                // "—" until a payment is due: 0 would read as none made on time.
                'paymentsDue' => $history['instalmentsDue'],
                'paidOnTime' => $history['paidOnTime'],
                'onTimeNote' => self::onTimeNote($campaigns, $history['instalmentsDue']),
                'walletBalance' => Money::fromCents(app(WalletLedger::class)->balanceFor($borrower)),
            ],
            'requests' => $active->take(self::LIST_LIMIT)
                ->map(fn (Campaign $campaign) => self::request($campaign, $borrower, $next[$campaign->id] ?? null))->values()->all(),
            'activeCount' => $active->count(),
            'requestCount' => $campaigns->count(),
            'assessment' => $campaigns->isEmpty() ? null : self::assessment($campaigns->first()),
            // PB-63: anything overdue, then the next 14 days.
            'cashFlow' => CashFlowCalendar::upcoming($borrower),
        ];
    }

    /**
     * One campaign's next unpaid row as the dashboard shows it, or null when every row is paid.
     *
     * @return array<string, mixed>|null
     */
    private static function nextRow(Campaign $campaign): ?array
    {
        $row = RepaymentSchedule::where('campaign_id', $campaign->id)->where('status', '!=', 'paid')
            ->with(['repayments', 'businessReports'])->orderBy('instalment_no')->first();
        if ($row === null) {
            return null;
        }
        [$state, $stateLabel] = SchedulePresenter::state($campaign, $row, Campaign::today());
        $mudarabah = $campaign->isMudarabah();

        return [
            'date' => $row->due_date->toDateString(),
            'label' => SchedulePresenter::labels($campaign)['row'].' '.$row->instalment_no,
            'dateLabel' => $row->due_date->format('j M Y'),
            'state' => $state,
            'stateLabel' => $stateLabel,
            // ACCOUNTS-2: a row whose date has passed carries the cash flow table's pill, so the
            // tile never shows a past date as if it were still to come.
            'pill' => self::pill($state, $stateLabel),
            // A Mudarabah's row is its planned capital return only; the profit share isn't known.
            'amount' => Money::fromCents(Money::fromDatabase($row->capital_due) + ($mudarabah ? 0 : Money::fromDatabase($row->return_due))),
        ];
    }

    /**
     * The pill for a row that needs attention, worded as in the cash flow table
     * (CashFlowCalendar): "Overdue" for a fixed payment past its date; for a Mudarabah, "Planned
     * date passed, awaiting business report" (or the report's own state). Null while the date is
     * still to come or is today.
     *
     * @return array{state: string, label: string}|null
     */
    public static function pill(string $state, string $stateLabel): ?array
    {
        return match ($state) {
            SchedulePresenter::STATE_LATE => ['state' => CashFlowCalendar::OVERDUE, 'label' => 'Overdue'],
            SchedulePresenter::STATE_AWAITING => ['state' => CashFlowCalendar::AWAITING, 'label' => $stateLabel],
            SchedulePresenter::STATE_REVIEW => ['state' => CashFlowCalendar::REVIEW, 'label' => $stateLabel],
            default => null,
        };
    }

    /**
     * The soonest next row across everything being paid back, for the first stat card, labelled
     * for its contract.
     *
     * @param  Collection<int, Campaign>  $campaigns
     * @param  array<int, array<string, mixed>>  $next
     * @return array<string, mixed>|null
     */
    private static function soonest($campaigns, array $next): ?array
    {
        if ($next === []) {
            return null;
        }
        uksort($next, fn (int $a, int $b) => [$next[$a]['date'], $a] <=> [$next[$b]['date'], $b]);
        $id = array_key_first($next);
        $campaign = $campaigns->firstWhere('id', $id);

        return [
            ...$next[$id],
            'cardLabel' => $campaign->isMudarabah() ? self::NEXT_CAPITAL_RETURN : self::NEXT_PAYMENT,
            'campaign' => $campaign->title,
            'url' => route('borrower.campaigns.show', $campaign, false),
        ];
    }

    /**
     * @param  Collection<int, Campaign>  $campaigns
     */
    private static function onTimeNote($campaigns, int $due): string
    {
        if ($due > 0) {
            return "of {$due} due so far";
        }
        $funded = $campaigns->whereIn('status', RepaymentHistory::FUNDED_STATUSES);
        if ($funded->isNotEmpty() && $funded->every(fn (Campaign $campaign) => $campaign->isMudarabah())) {
            return self::ONLY_MUDARABAH;
        }

        return self::NO_PAYMENTS_YET;
    }

    /**
     * An active request: its status, and what is happening next. A live request shows how much
     * it has raised; one being paid back its next row and, for a Mudarabah, its next business
     * report.
     *
     * @param  array<string, mixed>|null  $next
     * @return array<string, mixed>
     */
    private static function request(Campaign $campaign, User $borrower, ?array $next): array
    {
        $raised = Money::fromDatabase($campaign->raised_amount);
        $target = Money::fromDatabase($campaign->amount_requested);

        return [
            'id' => $campaign->id,
            'title' => $campaign->title,
            'contract_type' => $campaign->contract_type,
            'badge_status' => CampaignPresenter::badgeStatus($campaign),
            'url' => route('borrower.campaigns.show', $campaign, false),
            'funding' => $campaign->status === Campaign::STATUS_LIVE ? [
                'raised' => Money::fromCents($raised),
                'target' => Money::fromCents($target),
                'percent' => $target > 0 ? round($raised / $target * 100, 1) : 0.0,
            ] : null,
            'next' => $next,
            'report' => self::nextReport($campaign, $borrower),
        ];
    }

    /**
     * A Mudarabah's next business report: the period and when it can be sent, in
     * BusinessReportService's own words. Null for other contracts and before the payout.
     *
     * @return array{label: string, note: string, ready: bool}|null
     */
    private static function nextReport(Campaign $campaign, User $borrower): ?array
    {
        if (! $campaign->isMudarabah() || $campaign->status !== Campaign::STATUS_REPAYING) {
            return null;
        }
        $period = BusinessReportService::nextPeriod($campaign, $borrower);
        if ($period['schedule'] === null) {
            return null;
        }
        $no = $period['schedule']->instalment_no;

        return [
            'label' => "Business report, period {$no}",
            'note' => $period['refusal'] ?? "The report for period {$no} can be submitted now.",
            'ready' => $period['refusal'] === null,
        ];
    }

    /**
     * The latest request's risk grade and, for an SME, its business health result: the summary
     * only. The request page has the factors and every check.
     *
     * @return array<string, mixed>
     */
    private static function assessment(Campaign $campaign): array
    {
        $shown = RiskPresenter::forBorrower($campaign);
        $risk = $shown['risk'];
        $health = $shown['health'];

        return [
            'title' => $campaign->title,
            'url' => route('borrower.campaigns.show', $campaign, false),
            'risk' => [
                'state' => $risk['state'],
                'label' => $risk['label'],
                'grade' => $risk['grade'],
                'meaning' => $risk['meaning'],
            ],
            'health' => $health === null ? null : [
                'label' => $health['label'],
                'summary' => $health['summary'],
                'passed' => $health['passed'],
                'total' => $health['total'],
            ],
        ];
    }
}
