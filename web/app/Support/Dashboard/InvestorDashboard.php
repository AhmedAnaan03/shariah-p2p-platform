<?php

namespace App\Support\Dashboard;

use App\Models\Campaign;
use App\Models\RepaymentSchedule;
use App\Models\User;
use App\Models\WalletAccount;
use App\Models\WalletTransaction;
use App\Services\WalletLedger;
use App\Support\CampaignInvestors;
use App\Support\CampaignPresenter;
use App\Support\InstalmentSplit;
use App\Support\Money;
use App\Support\PortfolioPositions;
use App\Support\SchedulePresenter;
use Illuminate\Support\Collection;

/**
 * What the investor dashboard shows (PB-37). It summarises and links: every figure comes from
 * the ledger (wallet balance, recent activity) or from PortfolioPositions and the schedules, and
 * each widget links to the page that has the full detail (Wallet, Investments, a campaign).
 *
 * It takes a user and never checks their role, so an account with both portals could call it
 * later without changes (decisions.md, the one-account note). Money is sent as "12500.00"
 * strings, exactly as the server worked it out; the page only formats it.
 *
 * Investors see campaign-level details only (title, contract, grade, status), never anything
 * about the borrower as a person.
 */
final class InvestorDashboard
{
    /** How many rows each summary list shows before "View all". */
    public const LIST_LIMIT = 5;

    /** Every risk grade, so the chart always has the same five bars. */
    public const GRADES = ['A', 'B', 'C', 'D', 'E'];

    public const NOT_GRADED = 'Not graded';

    /**
     * Under "Returns received", after the expected amount (worded in lib/dashboard.js so it never
     * implies certainty): why a Mudarabah's profit isn't part of it.
     */
    public const MUDARABAH_NOTE = 'Mudarabah profit isn’t included: it depends on the business’s results.';

    /**
     * @return array<string, mixed>
     */
    public static function for(User $investor): array
    {
        $positions = PortfolioPositions::for($investor);
        $totals = PortfolioPositions::totals($positions);
        $paying = self::payingSchedules($positions);

        return [
            'hasInvestments' => $positions !== [],
            'stats' => [
                'walletBalance' => Money::fromCents(app(WalletLedger::class)->balanceFor($investor)),
                'invested' => Money::fromCents($totals['investedCents']),
                'held' => Money::fromCents($totals['heldCents']),
                'capitalOut' => Money::fromCents($totals['capitalOutCents']),
                'returnsReceived' => Money::fromCents($totals['returnsCents']),
                'expectedReturns' => self::expectedReturns($investor, $paying),
                'mudarabahNote' => self::holdsMudarabah($positions) ? self::MUDARABAH_NOTE : null,
            ],
            'atWork' => Money::fromCents(array_sum(array_map(PortfolioPositions::atWorkCents(...), $positions))),
            'byContract' => self::byContract($positions),
            'byGrade' => self::byGrade($positions),
            'upcoming' => self::upcoming($investor, $paying),
            'investments' => array_map(PortfolioPositions::toRow(...), array_slice($positions, 0, self::LIST_LIMIT)),
            'investmentCount' => count($positions),
            'activity' => self::activity($investor),
        ];
    }

    /**
     * Money at work (escrow plus capital still out) by contract, largest first, each with the
     * Investments page filtered to that contract. Contracts with nothing at work are left out.
     *
     * @param  list<array<string, mixed>>  $positions
     * @return list<array{key: string, label: string, value: string, percent: float, url: string}>
     */
    public static function byContract(array $positions): array
    {
        $cents = [];
        foreach ($positions as $position) {
            $type = $position['campaign']->contract_type;
            $cents[$type] = ($cents[$type] ?? 0) + PortfolioPositions::atWorkCents($position);
        }
        $cents = array_filter($cents);
        arsort($cents);
        $total = array_sum($cents);

        return array_map(fn (string $type) => [
            'key' => $type,
            'label' => CampaignPresenter::CONTRACT_LABELS[$type],
            'value' => Money::fromCents($cents[$type]),
            'percent' => self::percent($cents[$type], $total),
            'url' => route('investor.investments.index', ['contract' => $type], false),
        ], array_keys($cents));
    }

    /**
     * Money at work by risk grade: always A to E (zero included, so the bars compare), then
     * "Not graded" only when something is.
     *
     * @param  list<array<string, mixed>>  $positions
     * @return list<array{grade: string|null, label: string, value: string, percent: float}>
     */
    public static function byGrade(array $positions): array
    {
        $cents = array_fill_keys([...self::GRADES, ''], 0);
        foreach ($positions as $position) {
            $grade = $position['campaign']->currentRiskScore?->grade ?? '';
            $cents[$grade] += PortfolioPositions::atWorkCents($position);
        }

        $total = array_sum($cents);

        $rows = array_map(fn (string $grade) => [
            'grade' => $grade,
            'label' => "Grade {$grade}",
            'value' => Money::fromCents($cents[$grade]),
            'percent' => self::percent($cents[$grade], $total),
        ], self::GRADES);
        if ($cents[''] > 0) {
            $rows[] = ['grade' => null, 'label' => self::NOT_GRADED, 'value' => Money::fromCents($cents['']), 'percent' => self::percent($cents[''], $total)];
        }

        return $rows;
    }

    /**
     * A share of the total to one decimal place, as the design system shows percentages.
     */
    private static function percent(int $part, int $total): float
    {
        return $total === 0 ? 0.0 : round($part / $total * 100, 1);
    }

    /**
     * For each campaign being paid back that the investor funded: its unpaid rows, in order, and
     * the settled pledges every share is in proportion to (the split the payouts use).
     *
     * @param  list<array<string, mixed>>  $positions
     * @return list<array{campaign: Campaign, rows: Collection<int, RepaymentSchedule>, weights: array<int, int>}>
     */
    private static function payingSchedules(array $positions): array
    {
        $paying = [];
        foreach ($positions as $position) {
            $campaign = $position['campaign'];
            if ($position['settledCents'] === 0 || $campaign->status !== Campaign::STATUS_REPAYING) {
                continue;
            }
            $rows = $campaign->repaymentSchedules()->where('status', '!=', 'paid')
                ->with(['repayments', 'businessReports'])->orderBy('instalment_no')->get();
            if ($rows->isNotEmpty()) {
                $paying[] = ['campaign' => $campaign, 'rows' => $rows, 'weights' => CampaignInvestors::weights($campaign)];
            }
        }

        return $paying;
    }

    /**
     * The investor's share of the return still to come on fixed-return contracts (conventional
     * and Murabahah), or null when there are none. A Mudarabah's profit isn't known in advance,
     * so it is never included.
     *
     * @param  list<array<string, mixed>>  $paying
     */
    private static function expectedReturns(User $investor, array $paying): ?string
    {
        $fixed = array_filter($paying, fn (array $item) => ! $item['campaign']->isMudarabah());
        if ($fixed === []) {
            return null;
        }

        $cents = 0;
        foreach ($fixed as $item) {
            foreach ($item['rows'] as $row) {
                $cents += InstalmentSplit::shares(Money::fromDatabase($row->return_due), $item['weights'])[$investor->id] ?? 0;
            }
        }

        return Money::fromCents($cents);
    }

    /**
     * @param  list<array<string, mixed>>  $positions
     */
    private static function holdsMudarabah(array $positions): bool
    {
        foreach ($positions as $position) {
            if ($position['campaign']->isMudarabah() && PortfolioPositions::atWorkCents($position) > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * The next row of each campaign being paid back, soonest first: the investor's share of it,
     * worded for its contract (a Mudarabah's is a planned capital return, its profit not known).
     *
     * @param  list<array<string, mixed>>  $paying
     * @return list<array<string, mixed>>
     */
    private static function upcoming(User $investor, array $paying): array
    {
        $today = Campaign::today();
        $items = [];
        foreach ($paying as $item) {
            $campaign = $item['campaign'];
            $row = $item['rows']->first();
            $mudarabah = $campaign->isMudarabah();
            $share = InstalmentSplit::shares(Money::fromDatabase($row->capital_due), $item['weights'])[$investor->id] ?? 0;
            if (! $mudarabah) {
                $share += InstalmentSplit::shares(Money::fromDatabase($row->return_due), $item['weights'])[$investor->id] ?? 0;
            }
            [$state, $stateLabel] = SchedulePresenter::state($campaign, $row, $today);

            $items[] = [
                'id' => $row->id,
                'date' => $row->due_date->toDateString(),
                'campaign' => $campaign->title,
                'contract_type' => $campaign->contract_type,
                'label' => SchedulePresenter::labels($campaign)['row'].' '.$row->instalment_no,
                'dateLabel' => $row->due_date->format('j M Y'),
                'state' => $state,
                'stateLabel' => $stateLabel,
                'share' => Money::fromCents($share),
                'url' => route('investor.campaigns.show', $campaign, false),
            ];
        }

        usort($items, fn (array $a, array $b) => [$a['date'], $a['id']] <=> [$b['date'], $b['id']]);

        return array_slice($items, 0, self::LIST_LIMIT);
    }

    /**
     * The latest wallet entries, newest first: the Wallet page has the full, filterable history.
     *
     * @return list<array<string, mixed>>
     */
    public static function activity(User $user): array
    {
        $account = WalletAccount::where('user_id', $user->id)->first();
        if ($account === null) {
            return [];
        }

        return WalletTransaction::where('wallet_account_id', $account->id)->orderByDesc('id')->limit(self::LIST_LIMIT)->get()
            ->map(fn (WalletTransaction $entry) => [
                'id' => $entry->id,
                'type_label' => WalletTransaction::LABELS[$entry->type] ?? $entry->type,
                'description' => $entry->description,
                // Money into the wallet is positive, out of it negative, as on the Wallet page.
                'amount' => ($entry->direction === WalletTransaction::DEBIT ? '-' : '').$entry->amount,
                'created_at' => $entry->created_at?->toIso8601String(),
            ])->values()->all();
    }
}
