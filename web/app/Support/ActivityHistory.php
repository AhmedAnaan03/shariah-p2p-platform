<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\BusinessReport;
use App\Models\Campaign;
use App\Models\User;
use App\Models\WalletAccount;
use App\Models\WalletTransaction;
use Illuminate\Support\Collection;

/**
 * ACCOUNTS-2: one person's own history across both sides of their account, newest first, for
 * the Individual dashboard (the last 10) and the full history page (paginated, with ListFilters).
 *
 * Two sources, never the frontend:
 *   - money rows from the ledger: every entry on the user's own wallet account (top-ups,
 *     withdrawals, pledges, refunds, distributions received, financing paid out, payments made),
 *     signed (into the wallet positive, out of it negative), so they add up to the wallet balance;
 *   - status rows from the records' audit entries: the user's own financing requests (submitted,
 *     approved, not approved, funded, closed without full funding) and the business reports of
 *     their Mudarabah (submitted, approved, returned). They have no amount.
 *
 * Every activity is written in plain words for the person ("Your financing request was
 * approved"), never as the audit log's internal event name. The words suit both modes (no
 * "interest" or "guaranteed") and a Mudarabah's never read as a debt (no repay, instalment or
 * late: RiskWording::MUDARABAH_BANNED).
 *
 * Each row's side says which filter shows it: invest, borrow, or wallet (top-ups and
 * withdrawals, shown under All only).
 */
final class ActivityHistory
{
    public const INVEST = 'invest';

    public const BORROW = 'borrow';

    public const WALLET = 'wallet';

    public const ALL = 'all';

    /** The dashboard's segmented filter, value => label. */
    public const FILTERS = [
        self::ALL => 'All',
        self::INVEST => 'Investing',
        self::BORROW => 'Borrowing',
    ];

    public const DASHBOARD_LIMIT = 10;

    /**
     * Ledger entry type => [side, activity, status, tone]. A pledge's status is the pledge's own
     * (PLEDGE_STATUSES); a Mudarabah's money has its own words (no "repayment").
     */
    private const LEDGER = [
        WalletTransaction::TOP_UP => [self::WALLET, 'Top-up', 'Completed', 'success'],
        WalletTransaction::WITHDRAWAL => [self::WALLET, 'Withdrawal', 'Completed', 'success'],
        WalletTransaction::PLEDGE => [self::INVEST, 'Pledge', null, null],
        WalletTransaction::PLEDGE_REFUND => [self::INVEST, 'Refund of your pledge', 'Refunded', 'neutral'],
        WalletTransaction::RETURN_PAYOUT => [self::INVEST, 'Distribution received', 'Received', 'success'],
        WalletTransaction::MUDARABAH_PAYOUT => [self::INVEST, 'Distribution received', 'Received', 'success'],
        WalletTransaction::DISBURSEMENT => [self::BORROW, 'Financing paid out to your wallet', 'Received', 'success'],
        WalletTransaction::REPAYMENT => [self::BORROW, 'Payment made', 'Paid', 'success'],
        WalletTransaction::MUDARABAH_PAYMENT => [self::BORROW, 'Capital and profit share paid to investors', 'Paid', 'success'],
    ];

    /** A pledge's status, as its row's pill. */
    private const PLEDGE_STATUSES = [
        'held' => ['Held', 'info'],
        'settled' => ['Invested', 'success'],
        'refunded' => ['Refunded', 'neutral'],
    ];

    /** Audit action => [activity, status, tone], all on the borrowing side. */
    private const EVENTS = [
        'campaign.submitted' => ['You submitted a financing request', 'Submitted', 'info'],
        'campaign.approved' => ['Your financing request was approved', 'Approved', 'success'],
        'campaign.rejected' => ['Your financing request was not approved', 'Rejected', 'danger'],
        'campaign.funded' => ['Your financing request was fully funded', 'Funded', 'success'],
        'campaign.not_funded' => ['Your financing request closed without full funding', 'Not funded', 'neutral'],
        'business_report.submitted' => ['You submitted a business report', 'Submitted', 'info'],
        'business_report.approved' => ['Your business report was approved', 'Approved', 'success'],
        'business_report.rejected' => ['Your business report was returned for changes', 'Returned', 'warning'],
    ];

    /**
     * Every row of the user's history, newest first.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function for(User $user): Collection
    {
        return self::ledgerRows($user)
            ->concat(self::eventRows($user))
            // Newest first; at the same moment a status row (funded) comes before its money row.
            ->sort(fn (array $a, array $b) => [$b['at'], $b['rank'], $b['order']] <=> [$a['at'], $a['rank'], $a['order']])
            ->values();
    }

    /**
     * The dashboard's last rows for each filter.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public static function latest(User $user, int $limit = self::DASHBOARD_LIMIT): array
    {
        $rows = self::for($user);

        return collect(array_keys(self::FILTERS))
            ->mapWithKeys(fn (string $side) => [$side => self::onSide($rows, $side)->take($limit)->map(self::present(...))->values()->all()])
            ->all();
    }

    /**
     * The rows a filter shows: All shows every row, Investing and Borrowing only their side's.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    public static function onSide(Collection $rows, ?string $side): Collection
    {
        return $side === null || $side === self::ALL ? $rows : $rows->where('side', $side)->values();
    }

    /**
     * Rows whose activity, campaign or reference contains the search text (case-insensitive, literal).
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    public static function search(Collection $rows, ?string $search): Collection
    {
        if ($search === null || $search === '') {
            return $rows;
        }
        $needle = mb_strtolower($search);

        return $rows->filter(fn (array $row) => str_contains(mb_strtolower($row['activity'].' '.($row['campaign'] ?? '').' '.($row['ref'] ?? '')), $needle))->values();
    }

    /**
     * What the page gets for a row (the sort keys stay on the server).
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public static function present(array $row): array
    {
        return [
            'id' => $row['id'],
            // PB-68: the user's own reference for the row: the transfer, or their own request.
            'ref' => $row['ref'] ?? null,
            'date' => $row['at']->toIso8601String(),
            'dateLabel' => $row['at']->copy()->setTimezone(Campaign::LOCAL_TIMEZONE)->format('j M Y'),
            'side' => $row['side'],
            'activity' => $row['activity'],
            'campaign' => $row['campaign'],
            'url' => $row['url'],
            'status' => $row['status'],
            'tone' => $row['tone'],
            'amount' => $row['cents'] === null ? null : Money::fromCents($row['cents']),
        ];
    }

    /**
     * Every entry on the user's own wallet account. A movement's campaign is the escrow account on
     * its other leg (a pledge, a refund, a payout, a payment), as on the Wallet page.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private static function ledgerRows(User $user): Collection
    {
        $account = WalletAccount::where('user_id', $user->id)->first();
        if ($account === null) {
            return collect();
        }

        $entries = WalletTransaction::where('wallet_account_id', $account->id)->with('pledge:id,status')->orderByDesc('id')->get();
        $campaignIds = WalletTransaction::whereIn('transfer_ref', $entries->pluck('transfer_ref')->unique())
            ->join('wallet_accounts', 'wallet_accounts.id', '=', 'wallet_transactions.wallet_account_id')
            ->whereNotNull('wallet_accounts.campaign_id')
            ->pluck('wallet_accounts.campaign_id', 'wallet_transactions.transfer_ref');
        $campaigns = Campaign::whereIn('id', $campaignIds->unique())->get(['id', 'title', 'borrower_id', 'contract_type'])->keyBy('id');

        return $entries->map(function (WalletTransaction $entry) use ($user, $campaignIds, $campaigns) {
            [$side, $activity, $status, $tone] = self::LEDGER[$entry->type];
            if ($entry->type === WalletTransaction::PLEDGE) {
                [$status, $tone] = self::PLEDGE_STATUSES[$entry->pledge?->status] ?? ['Held', 'info'];
            }
            $campaign = $campaigns[$campaignIds[$entry->transfer_ref] ?? 0] ?? null;
            $cents = Money::fromDatabase($entry->amount);

            return [
                'id' => "ledger-{$entry->id}",
                'ref' => $entry->transfer_ref,
                'at' => $entry->created_at,
                'rank' => 0,
                'order' => $entry->id,
                'side' => $side,
                'activity' => $activity,
                'campaign' => $campaign?->title,
                'url' => self::campaignUrl($campaign, $user),
                'status' => $status,
                'tone' => $tone,
                'cents' => $entry->direction === WalletTransaction::DEBIT ? -$cents : $cents,
            ];
        });
    }

    /**
     * The audit entries of the user's own financing requests and their business reports.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private static function eventRows(User $user): Collection
    {
        $campaigns = Campaign::where('borrower_id', $user->id)->get(['id', 'ref', 'title', 'borrower_id', 'contract_type'])->keyBy('id');
        if ($campaigns->isEmpty()) {
            return collect();
        }
        $reports = BusinessReport::whereIn('campaign_id', $campaigns->keys())->pluck('campaign_id', 'id');

        return AuditLog::whereIn('action', array_keys(self::EVENTS))
            ->where(fn ($query) => $query
                ->where(fn ($q) => $q->where('subject_type', (new Campaign)->getMorphClass())->whereIn('subject_id', $campaigns->keys()))
                ->orWhere(fn ($q) => $q->where('subject_type', (new BusinessReport)->getMorphClass())->whereIn('subject_id', $reports->keys())))
            ->orderByDesc('id')
            ->get()
            ->map(function (AuditLog $log) use ($user, $campaigns, $reports) {
                [$activity, $status, $tone] = self::EVENTS[$log->action];
                $campaignId = $log->subject_type === (new Campaign)->getMorphClass() ? $log->subject_id : $reports[$log->subject_id];
                $campaign = $campaigns[$campaignId];

                return [
                    'id' => "event-{$log->id}",
                    'ref' => $campaign->ref,
                    'at' => $log->created_at,
                    'rank' => 1,
                    'order' => $log->id,
                    'side' => self::BORROW,
                    'activity' => $activity,
                    'campaign' => $campaign->title,
                    'url' => self::campaignUrl($campaign, $user),
                    'status' => $status,
                    'tone' => $tone,
                    'cents' => null,
                ];
            });
    }

    /** The campaign page for the user's side of it: their own request, or one they funded. */
    private static function campaignUrl(?Campaign $campaign, User $user): ?string
    {
        if ($campaign === null) {
            return null;
        }

        return route($campaign->borrower_id === $user->id ? 'borrower.campaigns.show' : 'investor.campaigns.show', $campaign, false);
    }

    /**
     * Every activity, status and filter label, for the wording tests.
     *
     * @return list<string>
     */
    public static function allText(): array
    {
        return [
            ...array_merge(...array_map(fn (array $row) => array_filter([$row[1], $row[2]]), array_values(self::LEDGER))),
            ...array_merge(...array_map(fn (array $row) => [$row[0]], array_values(self::PLEDGE_STATUSES))),
            ...array_merge(...array_map(fn (array $row) => [$row[0], $row[1]], array_values(self::EVENTS))),
            ...array_values(self::FILTERS),
        ];
    }

    /** The Mudarabah-only texts (its money and its business reports), for the Mudarabah wording test. */
    public static function mudarabahText(): array
    {
        return [
            self::LEDGER[WalletTransaction::MUDARABAH_PAYMENT][1],
            self::LEDGER[WalletTransaction::MUDARABAH_PAYOUT][1],
            ...array_map(fn (string $action) => self::EVENTS[$action][0], ['business_report.submitted', 'business_report.approved', 'business_report.rejected']),
        ];
    }
}
