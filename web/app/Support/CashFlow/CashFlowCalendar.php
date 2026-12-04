<?php

namespace App\Support\CashFlow;

use App\Models\Campaign;
use App\Models\Pledge;
use App\Models\RepaymentSchedule;
use App\Models\User;
use App\Models\WalletAccount;
use App\Models\WalletTransaction;
use App\Support\CampaignInvestors;
use App\Support\InstalmentSplit;
use App\Support\KycReview;
use App\Support\Money;
use App\Support\SchedulePresenter;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The cash flow calendar (PB-63): every financing movement into or out of a user's wallet, by
 * day, for the calendar page and the dashboards' "Upcoming cash flow" widget.
 *
 * - Actual items come from the ledger (wallet_transactions): what really moved, on the day it moved.
 * - Expected items come from the unpaid schedule rows: what should move if paid as scheduled.
 *   A paid row is never shown twice: once paid, only its ledger entry appears.
 * - Markers (a funding deadline, a business report opening, the KYC review) carry no money of
 *   their own and are never counted in the totals.
 *
 * Only financing: top-ups, withdrawals and new pledges stay on the Wallet page (decisions.md).
 *
 * It takes a user and never checks their role: it adds borrower items for the user's own
 * requests and investor items for their pledges, so a future dual-role account works unchanged.
 * Investor items name the campaign only, never anything about the borrower.
 *
 * "Today" is Campaign::today() (the Maldives date), the same clock as the schedules, the
 * dashboards and the KYC review, so DemoClock's moves show here with no extra code.
 */
final class CashFlowCalendar
{
    /** The dashboard widget: the next 14 days (today included), at most 5 items. */
    public const UPCOMING_DAYS = 14;

    public const UPCOMING_LIMIT = 5;

    /** The months the page accepts in ?month=; anything else falls back to the current month. */
    public const FIRST_YEAR = 2000;

    public const LAST_YEAR = 2100;

    public const IN = 'in';

    public const OUT = 'out';

    public const NONE = 'none';

    /** It happened: it is in the ledger. */
    public const ACTUAL = 'actual';

    /** Its date is today or still ahead and it hasn't been paid. */
    public const EXPECTED = 'expected';

    /** A payment past its date and not paid. Never used for a Mudarabah. */
    public const OVERDUE = 'overdue';

    /** A Mudarabah planned capital return whose date has passed, waiting for the business report. */
    public const AWAITING = 'awaiting';

    /** A Mudarabah period whose report is waiting for an administrator. */
    public const REVIEW = 'review';

    /** A date to know about, with no money of its own. */
    public const MARKER = 'marker';

    /** Money still to come, shown as expected and never as certain. */
    public const EXPECTED_STATES = [self::EXPECTED, self::OVERDUE, self::AWAITING, self::REVIEW];

    /** What the widget shows first, whatever the date: money that should have moved and hasn't. */
    public const ATTENTION_STATES = [self::OVERDUE, self::AWAITING];

    public const KIND_PAYMENT = 'payment';

    public const KIND_CAPITAL_RETURN = 'capital_return';

    public const KIND_REPORT = 'report';

    public const KIND_DISTRIBUTION = 'distribution';

    public const KIND_DISBURSEMENT = 'disbursement';

    public const KIND_REFUND = 'refund';

    public const KIND_FUNDING = 'funding';

    public const KIND_KYC = 'kyc';

    /** The chip's short label for each kind. */
    public const SHORT = [
        self::KIND_PAYMENT => 'Payment',
        self::KIND_CAPITAL_RETURN => 'Capital return',
        self::KIND_REPORT => 'Report',
        self::KIND_DISTRIBUTION => 'Distribution',
        self::KIND_DISBURSEMENT => 'Disbursement',
        self::KIND_REFUND => 'Refund',
        self::KIND_FUNDING => 'Funding',
        self::KIND_KYC => 'KYC review',
    ];

    /** The ledger entries the calendar shows: financing only. type => [kind, title, state label]. */
    public const LEDGER = [
        WalletTransaction::DISBURSEMENT => [self::KIND_DISBURSEMENT, 'Financing paid out to you', 'Received'],
        WalletTransaction::REPAYMENT => [self::KIND_PAYMENT, 'Payment', 'Paid'],
        WalletTransaction::MUDARABAH_PAYMENT => [self::KIND_CAPITAL_RETURN, 'Capital and profit share to investors', 'Paid'],
        WalletTransaction::RETURN_PAYOUT => [self::KIND_DISTRIBUTION, 'Distribution', 'Received'],
        WalletTransaction::MUDARABAH_PAYOUT => [self::KIND_DISTRIBUTION, 'Capital and profit share', 'Received'],
        WalletTransaction::PLEDGE_REFUND => [self::KIND_REFUND, 'Pledge refunded', 'Refunded'],
    ];

    public const IF_PAID = 'If paid as scheduled.';

    public const MUDARABAH_BORROWER_NOTE = 'Planned, if paid as scheduled. The capital returned depends on the business’s results.';

    public const MUDARABAH_INVESTOR_NOTE = 'Your share of the planned capital, if paid as scheduled. Profit depends on the business’s results, so no profit amount is shown.';

    public const REPORT_NOTE = 'You can submit the business report for this period from this date.';

    public const DEADLINE_NOTE = 'If the target is reached, the financing is paid out to your wallet. Not counted in the totals.';

    public const FUNDING_CLOSE_NOTE = 'Your pledge is released to the business if the campaign is funded, or refunded to your wallet if not. Not counted in the totals.';

    public const RELEASED_NOTE = 'Your pledge was released from escrow to the business. Not counted in the totals: it left your wallet when you pledged.';

    public const KYC_NOTE = 'Confirm or update your details in Update KYC by this date.';

    /** Within a day: what needs attention, then what is expected, what happened, and markers. */
    private const RANK = [self::OVERDUE => 0, self::AWAITING => 0, self::EXPECTED => 1, self::REVIEW => 1, self::ACTUAL => 2, self::MARKER => 3];

    /**
     * One month for the calendar page.
     *
     * The summary covers the whole month whatever the In/Out filter, so its totals don't change
     * as the filter does; only hiding the KYC marker takes it out of the item count.
     *
     * @param  array{direction?: string, kyc?: string}  $filters  direction: in|out (none = all); kyc: hide
     * @return array<string, mixed>
     */
    public static function forMonth(User $user, ?string $month, array $filters = []): array
    {
        $first = self::month($month);
        $all = self::events($user, $first->toDateString(), $first->endOfMonth()->toDateString());

        $showKyc = ($filters['kyc'] ?? null) !== 'hide';
        $direction = $filters['direction'] ?? null;
        $inMonth = array_values(array_filter($all, fn (array $item) => $showKyc || $item['kind'] !== self::KIND_KYC));
        // In and Out show that direction's money; the KYC marker has its own switch, so it stays.
        $shown = array_values(array_filter($inMonth, fn (array $item) => $direction === null
            || $item['direction'] === $direction || $item['kind'] === self::KIND_KYC));

        $today = CarbonImmutable::parse(Campaign::today());

        return [
            'month' => $first->format('Y-m'),
            'label' => $first->format('F Y'),
            'previous' => $first->subMonth()->format('Y-m'),
            'next' => $first->addMonth()->format('Y-m'),
            'current' => $today->format('Y-m'),
            'today' => $today->toDateString(),
            'items' => array_map(self::present(...), $shown),
            'summary' => self::summary($inMonth),
            'hasKyc' => KycReview::applies($user),
        ];
    }

    /**
     * The dashboard widget: anything overdue or awaiting a business report first (oldest first),
     * then what is expected or marked in the next 14 days. At most 5 in all.
     *
     * @return list<array<string, mixed>>
     */
    public static function upcoming(User $user): array
    {
        $today = CarbonImmutable::parse(Campaign::today());
        $yesterday = $today->subDay()->toDateString();
        $past = [
            ...self::borrowerSchedules($user, self::FIRST_YEAR.'-01-01', $yesterday),
            ...self::investorSchedules($user, self::FIRST_YEAR.'-01-01', $yesterday),
        ];
        $attention = array_filter($past, fn (array $item) => in_array($item['state'], self::ATTENTION_STATES, true));
        usort($attention, self::order(...));

        $window = self::events($user, $today->toDateString(), $today->addDays(self::UPCOMING_DAYS - 1)->toDateString());
        $ahead = array_filter($window, fn (array $item) => $item['state'] !== self::ACTUAL);

        return array_map(self::present(...), array_slice([...$attention, ...$ahead], 0, self::UPCOMING_LIMIT));
    }

    /**
     * Every item from $from to $to (Maldives dates, both included), in order. The figures inside
     * are in cents, as `cents` and, for a fixed-return row, `returnCents`; present() turns an item
     * into what the page gets.
     *
     * @return list<array<string, mixed>>
     */
    public static function events(User $user, string $from, string $to): array
    {
        $items = [
            ...self::ledger($user, $from, $to),
            ...self::borrowerSchedules($user, $from, $to),
            ...self::borrowerDeadlines($user, $from, $to),
            ...self::investorSchedules($user, $from, $to),
            ...self::investorFunding($user, $from, $to),
            ...self::kyc($user, $from, $to),
        ];
        usort($items, self::order(...));

        return $items;
    }

    /**
     * The first day of the month in ?month=2026-12, or of the current month when it is missing,
     * malformed or out of range. Never an error: an old or edited link still opens the page.
     */
    public static function month(?string $month): CarbonImmutable
    {
        if (is_string($month) && preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $month, $parts)
            && (int) $parts[1] >= self::FIRST_YEAR && (int) $parts[1] <= self::LAST_YEAR) {
            return CarbonImmutable::create((int) $parts[1], (int) $parts[2], 1);
        }

        return CarbonImmutable::parse(Campaign::today())->startOfMonth();
    }

    /**
     * Total in and out (and how much of each is still expected) and the number of items.
     *
     * @param  list<array<string, mixed>>  $items
     * @return array{in: string, out: string, expectedIn: string, expectedOut: string, count: int}
     */
    public static function summary(array $items): array
    {
        $sum = fn (string $direction, bool $expectedOnly) => array_sum(array_map(
            fn (array $item) => $item['counted'] && $item['direction'] === $direction
                && (! $expectedOnly || in_array($item['state'], self::EXPECTED_STATES, true)) ? $item['cents'] : 0,
            $items,
        ));

        return [
            'in' => Money::fromCents($sum(self::IN, false)),
            'out' => Money::fromCents($sum(self::OUT, false)),
            'expectedIn' => Money::fromCents($sum(self::IN, true)),
            'expectedOut' => Money::fromCents($sum(self::OUT, true)),
            'count' => count($items),
        ];
    }

    /**
     * An item as the page gets it: money as "1240.50" strings, no cents.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    public static function present(array $item): array
    {
        $shown = $item;
        unset($shown['cents'], $shown['returnCents']);

        return [...$shown, 'amount' => $item['cents'] === null ? null : Money::fromCents($item['cents'])];
    }

    // ---- Actual: the ledger -------------------------------------------------------------------------

    /**
     * The user's financing ledger entries. Each is one leg of a transfer whose other leg is a
     * campaign's escrow account (a payout, a payment, a refund), which names the campaign.
     *
     * @return list<array<string, mixed>>
     */
    private static function ledger(User $user, string $from, string $to): array
    {
        $account = WalletAccount::where('user_id', $user->id)->value('id');
        if ($account === null) {
            return [];
        }

        $rows = DB::table('wallet_transactions as t')
            ->join('wallet_transactions as o', fn ($join) => $join->on('o.transfer_ref', '=', 't.transfer_ref')->on('o.id', '!=', 't.id'))
            ->join('wallet_accounts as a', 'a.id', '=', 'o.wallet_account_id')
            ->where('t.wallet_account_id', $account)
            ->whereIn('t.type', array_keys(self::LEDGER))
            ->where('a.type', WalletAccount::TYPE_ESCROW)
            // Stored in UTC; the calendar's days are Maldives days.
            ->where('t.created_at', '>=', self::utc($from))
            ->where('t.created_at', '<', self::utc(CarbonImmutable::parse($to)->addDay()->toDateString()))
            ->orderBy('t.id')
            ->get(['t.id', 't.type', 't.direction', 't.amount', 't.created_at', 'a.campaign_id']);
        $campaigns = Campaign::whereIn('id', $rows->pluck('campaign_id')->unique())->get()->keyBy('id');

        return $rows->map(function (object $row) use ($campaigns, $user) {
            [$kind, $title, $label] = self::LEDGER[$row->type];

            return self::item(
                id: "ledger-{$row->id}",
                date: self::localDay($row->created_at),
                kind: $kind,
                direction: $row->direction === WalletTransaction::CREDIT ? self::IN : self::OUT,
                cents: Money::fromDatabase($row->amount),
                state: self::ACTUAL,
                stateLabel: $label,
                title: $title,
                campaign: $campaigns[$row->campaign_id],
                user: $user,
            );
        })->all();
    }

    // ---- Expected: the schedules --------------------------------------------------------------------

    /**
     * The unpaid rows of the user's own requests being paid back: a payment (conventional,
     * Murabahah) or a planned capital return (Mudarabah), plus a marker for the day each
     * Mudarabah business report can be sent.
     *
     * @return list<array<string, mixed>>
     */
    private static function borrowerSchedules(User $user, string $from, string $to): array
    {
        $items = [];
        $campaigns = Campaign::where('borrower_id', $user->id)->where('status', Campaign::STATUS_REPAYING)->get();
        foreach ($campaigns as $campaign) {
            $mudarabah = $campaign->isMudarabah();
            foreach (self::unpaidRows($campaign, $from, $to) as $row) {
                [$state, $label, $scheduleLabel] = self::rowState($campaign, $row);
                if ($state === null) {
                    continue;
                }
                $return = $mudarabah ? 0 : Money::fromDatabase($row->return_due);
                $items[] = self::item(
                    id: "schedule-{$row->id}",
                    date: $row->due_date->toDateString(),
                    kind: $mudarabah ? self::KIND_CAPITAL_RETURN : self::KIND_PAYMENT,
                    direction: self::OUT,
                    cents: Money::fromDatabase($row->capital_due) + $return,
                    returnCents: $return,
                    state: $state,
                    stateLabel: $label,
                    title: self::rowTitle($campaign, $row),
                    campaign: $campaign,
                    user: $user,
                    note: match (true) {
                        $state === self::OVERDUE => self::sentence($scheduleLabel).' '.SchedulePresenter::NO_FEES_NOTE,
                        $mudarabah => self::MUDARABAH_BORROWER_NOTE,
                        default => self::IF_PAID,
                    },
                );
                if ($mudarabah && $state === self::EXPECTED) {
                    $items[] = self::item(
                        id: "report-{$row->id}",
                        date: $row->due_date->toDateString(),
                        kind: self::KIND_REPORT,
                        direction: self::NONE,
                        cents: null,
                        state: self::MARKER,
                        stateLabel: 'Report opens',
                        title: "Business report, period {$row->instalment_no}",
                        campaign: $campaign,
                        user: $user,
                        note: self::REPORT_NOTE,
                    );
                }
            }
        }

        return $items;
    }

    /**
     * The investor's share of each unpaid row of the campaigns they funded, split as the payouts
     * will be (InstalmentSplit). For a Mudarabah only the planned capital: its profit isn't known.
     *
     * @return list<array<string, mixed>>
     */
    private static function investorSchedules(User $user, string $from, string $to): array
    {
        $funded = Pledge::where('investor_id', $user->id)->where('status', 'settled')->distinct()->pluck('campaign_id');
        $campaigns = Campaign::whereIn('id', $funded)->where('status', Campaign::STATUS_REPAYING)->get();

        $items = [];
        foreach ($campaigns as $campaign) {
            $rows = self::unpaidRows($campaign, $from, $to);
            if ($rows->isEmpty()) {
                continue;
            }
            $mudarabah = $campaign->isMudarabah();
            $weights = CampaignInvestors::weights($campaign);
            foreach ($rows as $row) {
                [$state, $label, $scheduleLabel] = self::rowState($campaign, $row);
                if ($state === null) {
                    continue;
                }
                $capital = InstalmentSplit::shares(Money::fromDatabase($row->capital_due), $weights)[$user->id] ?? 0;
                $return = $mudarabah ? 0 : InstalmentSplit::shares(Money::fromDatabase($row->return_due), $weights)[$user->id] ?? 0;
                $items[] = self::item(
                    id: "share-{$row->id}",
                    date: $row->due_date->toDateString(),
                    kind: $mudarabah ? self::KIND_CAPITAL_RETURN : self::KIND_DISTRIBUTION,
                    direction: self::IN,
                    cents: $capital + $return,
                    returnCents: $return,
                    state: $state,
                    stateLabel: $label,
                    title: self::rowTitle($campaign, $row),
                    campaign: $campaign,
                    user: $user,
                    note: match (true) {
                        $mudarabah => self::MUDARABAH_INVESTOR_NOTE,
                        $state === self::OVERDUE => 'Not received yet: the payment is '.$scheduleLabel.'.',
                        default => self::IF_PAID,
                    },
                );
            }
        }

        return $items;
    }

    /**
     * @return Collection<int, RepaymentSchedule>
     */
    private static function unpaidRows(Campaign $campaign, string $from, string $to)
    {
        return $campaign->repaymentSchedules()->where('status', '!=', 'paid')
            ->whereBetween('due_date', [$from, $to])
            ->with(['repayments', 'businessReports'])->orderBy('instalment_no')->get();
    }

    /**
     * A row's calendar state and label, from SchedulePresenter's own reading of it, so the
     * calendar and the request page never disagree. Null for a row the calendar leaves out (a
     * Mudarabah period not needed because the capital was settled early).
     *
     * @return array{0: string|null, 1: string, 2: string}
     */
    private static function rowState(Campaign $campaign, RepaymentSchedule $row): array
    {
        [$state, $label] = SchedulePresenter::state($campaign, $row, Campaign::today());

        return match ($state) {
            SchedulePresenter::STATE_UPCOMING, SchedulePresenter::STATE_DUE => [self::EXPECTED, $campaign->isMudarabah() ? 'Planned' : 'Expected', $label],
            SchedulePresenter::STATE_LATE => [self::OVERDUE, 'Overdue', $label],
            SchedulePresenter::STATE_AWAITING => [self::AWAITING, $label, $label],
            SchedulePresenter::STATE_REVIEW => [self::REVIEW, $label, $label],
            default => [null, $label, $label],
        };
    }

    private static function rowTitle(Campaign $campaign, RepaymentSchedule $row): string
    {
        return SchedulePresenter::labels($campaign)['row'].' '.$row->instalment_no;
    }

    // ---- Markers ------------------------------------------------------------------------------------

    /**
     * The funding deadline of each of the user's live requests, with its target.
     *
     * @return list<array<string, mixed>>
     */
    private static function borrowerDeadlines(User $user, string $from, string $to): array
    {
        return Campaign::where('borrower_id', $user->id)->where('status', Campaign::STATUS_LIVE)->whereNotNull('funding_deadline')->get()
            ->map(fn (Campaign $campaign) => self::item(
                id: "deadline-{$campaign->id}",
                date: self::localDay($campaign->funding_deadline),
                kind: self::KIND_FUNDING,
                direction: self::NONE,
                cents: Money::fromDatabase($campaign->amount_requested),
                state: self::MARKER,
                stateLabel: self::closingLabel(self::localDay($campaign->funding_deadline)),
                title: 'Funding deadline',
                campaign: $campaign,
                user: $user,
                note: self::DEADLINE_NOTE,
            ))
            ->filter(fn (array $item) => $item['date'] >= $from && $item['date'] <= $to)->values()->all();
    }

    /**
     * When the investor's pledges leave escrow: the funding deadline while a pledge is still held,
     * and the day it was released to the business once the campaign was paid out. A refund is a
     * real movement back into the wallet, so it comes from the ledger instead.
     *
     * @return list<array<string, mixed>>
     */
    private static function investorFunding(User $user, string $from, string $to): array
    {
        $pledged = Pledge::where('investor_id', $user->id)->whereIn('status', ['held', 'settled'])
            ->selectRaw('campaign_id, status, SUM(amount) as total')->groupBy('campaign_id', 'status')->get();
        if ($pledged->isEmpty()) {
            return [];
        }
        $campaigns = Campaign::whereIn('id', $pledged->pluck('campaign_id')->unique())->get()->keyBy('id');
        $released = DB::table('wallet_transactions as t')
            ->join('wallet_accounts as a', 'a.id', '=', 't.wallet_account_id')
            ->whereIn('a.campaign_id', $pledged->where('status', 'settled')->pluck('campaign_id'))
            ->where('t.type', WalletTransaction::DISBURSEMENT)->where('t.direction', WalletTransaction::DEBIT)
            ->pluck('t.created_at', 'a.campaign_id');

        $items = [];
        foreach ($pledged as $row) {
            $campaign = $campaigns[$row->campaign_id];
            $held = $row->status === 'held';
            $moment = $held ? $campaign->funding_deadline : ($released[$campaign->id] ?? null);
            if ($moment === null) {
                continue;
            }
            $date = self::localDay($moment);
            $items[] = self::item(
                id: ($held ? 'closes-' : 'released-').$campaign->id,
                date: $date,
                kind: self::KIND_FUNDING,
                direction: self::NONE,
                cents: Money::fromDatabase($row->total),
                state: self::MARKER,
                stateLabel: $held ? self::closingLabel($date) : 'Released to the business',
                title: $held ? 'Funding closes' : 'Funding closed',
                campaign: $campaign,
                user: $user,
                note: $held ? self::FUNDING_CLOSE_NOTE : self::RELEASED_NOTE,
            );
        }

        return array_values(array_filter($items, fn (array $item) => $item['date'] >= $from && $item['date'] <= $to));
    }

    /**
     * The periodic KYC review date (PB-62), for a verified borrower or investor.
     *
     * @return list<array<string, mixed>>
     */
    private static function kyc(User $user, string $from, string $to): array
    {
        if (! KycReview::applies($user)) {
            return [];
        }
        $date = KycReview::dueDate($user)->toDateString();
        if ($date < $from || $date > $to) {
            return [];
        }

        return [self::item(
            id: 'kyc',
            date: $date,
            kind: self::KIND_KYC,
            direction: self::NONE,
            cents: null,
            state: self::MARKER,
            stateLabel: KycReview::state($user) === KycReview::UNDER_REVIEW ? 'Update with an administrator' : 'Review date',
            title: 'KYC review',
            campaign: null,
            user: $user,
            note: self::KYC_NOTE,
            url: route($user->portalPrefix().'.kyc.show', [], false),
        )];
    }

    /** A funding deadline still ahead closes; one passed is waiting for the settlement run. */
    private static function closingLabel(string $date): string
    {
        return $date >= Campaign::today() ? 'Funding closes' : 'Being settled';
    }

    // ---- Helpers ------------------------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private static function item(
        string $id,
        string $date,
        string $kind,
        string $direction,
        ?int $cents,
        string $state,
        string $stateLabel,
        string $title,
        ?Campaign $campaign,
        User $user,
        ?string $note = null,
        int $returnCents = 0,
        ?string $url = null,
    ): array {
        // The campaign page for the user's side of it: their own request, or a campaign they funded.
        $url ??= $campaign === null ? null : route($campaign->borrower_id === $user->id ? 'borrower.campaigns.show' : 'investor.campaigns.show', $campaign, false);

        return [
            'id' => $id,
            'date' => $date,
            'dateLabel' => CarbonImmutable::parse($date)->format('j M Y'),
            // ACCOUNTS-2: the table's date column, "5 Dec"; the year only when it isn't this year's.
            'dateShort' => self::shortDate($date),
            'kind' => $kind,
            'short' => self::SHORT[$kind],
            'direction' => $direction,
            'state' => $state,
            'stateLabel' => $stateLabel,
            'title' => $title,
            'campaign' => $campaign?->title,
            'contract_type' => $campaign?->contract_type,
            'note' => $note,
            'url' => $url,
            'counted' => $cents !== null && $direction !== self::NONE && $state !== self::MARKER,
            'cents' => $cents,
            'returnCents' => $returnCents,
        ];
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    private static function order(array $a, array $b): int
    {
        return [$a['date'], self::RANK[$a['state']], $a['id']] <=> [$b['date'], self::RANK[$b['state']], $b['id']];
    }

    /** "5 Dec" for a date this year (in the Maldives), "28 Nov 2025" for another year. */
    public static function shortDate(string $date): string
    {
        $day = CarbonImmutable::parse($date);

        return $day->format($day->year === CarbonImmutable::parse(Campaign::today())->year ? 'j M' : 'j M Y');
    }

    /** "2026-12-05" for a moment stored in UTC, as its Maldives date. */
    private static function localDay(DateTimeInterface|string $moment): string
    {
        $utc = $moment instanceof DateTimeInterface ? CarbonImmutable::instance($moment) : CarbonImmutable::parse($moment, 'UTC');

        return $utc->setTimezone(Campaign::LOCAL_TIMEZONE)->toDateString();
    }

    /** The UTC moment a Maldives day starts, for comparing with created_at. */
    private static function utc(string $date): string
    {
        return CarbonImmutable::parse($date, Campaign::LOCAL_TIMEZONE)->startOfDay()->utc()->format('Y-m-d H:i:s');
    }

    /** "3 days late" → "3 days late." with a capital first letter. */
    private static function sentence(string $text): string
    {
        return ucfirst($text).'.';
    }
}
