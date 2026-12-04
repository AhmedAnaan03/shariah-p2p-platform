<?php

namespace App\Support;

use App\Models\Campaign;
use App\Models\RepaymentSchedule;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * What the platform already knows about a user from their own activity (PB-62), worked out from
 * the schedules, pledges and payouts every time, never typed in. Shown read-only on Update KYC
 * under "From your activity on the platform", and used at submission: the platform commitments
 * go into the risk model's existing repayments and the business health check.
 *
 * Borrowers:
 *   - monthly commitments: for each financing being paid back, the next unpaid row of its
 *     schedule (a Mudarabah's is its planned capital return);
 *   - amount outstanding: every unpaid row, capital and return;
 *   - payment record: RepaymentHistory (PB-17), the same record investors see;
 *   - total financed: requests that were funded.
 *
 * Investors: invested in total, still held in escrow, capital not yet returned, and returns
 * received, added up from PortfolioPositions (PB-37).
 *
 * All amounts in cents.
 */
final class PlatformActivity
{
    /**
     * The statuses whose schedule is still being paid back.
     */
    private const PAYING = [Campaign::STATUS_REPAYING];

    /**
     * Monthly commitments on this platform, in cents: the next unpaid row of each schedule.
     */
    public static function monthlyCommitmentsCents(User $borrower): int
    {
        return self::unpaidRows($borrower)
            ->groupBy('campaign_id')
            ->sum(fn ($rows) => self::rowCents($rows->sortBy('instalment_no')->first()));
    }

    public static function outstandingCents(User $borrower): int
    {
        return self::unpaidRows($borrower)->sum(fn (RepaymentSchedule $row) => self::rowCents($row));
    }

    /**
     * ACCOUNTS-2: what has been paid of the financing still being paid back (its paid rows,
     * capital and return), the other half of the dashboard's repaid / outstanding ring. Same
     * schedules as outstandingCents, so the two add up to everything those schedules ask for.
     */
    public static function repaidCents(User $borrower): int
    {
        $campaigns = $borrower->campaigns()->whereIn('status', self::PAYING)->pluck('id');

        return RepaymentSchedule::whereIn('campaign_id', $campaigns)->where('status', 'paid')->get()->sum(fn (RepaymentSchedule $row) => self::rowCents($row));
    }

    public static function totalFinancedCents(User $borrower): int
    {
        return Money::fromDatabase($borrower->campaigns()->whereIn('status', RepaymentHistory::FUNDED_STATUSES)->sum('amount_requested'));
    }

    /**
     * @return array<string, mixed>
     */
    public static function forBorrower(User $borrower): array
    {
        $history = RepaymentHistory::for($borrower);

        return [
            'monthlyCommitments' => Money::fromCents(self::monthlyCommitmentsCents($borrower)),
            'outstanding' => Money::fromCents(self::outstandingCents($borrower)),
            'totalFinanced' => Money::fromCents(self::totalFinancedCents($borrower)),
            'outstandingNote' => self::outstandingNote($borrower),
            // Payments already due on their financing here, and how many were made on time.
            'paymentsDue' => $history['instalmentsDue'],
            'paidOnTime' => $history['paidOnTime'],
        ];
    }

    /**
     * Why the amount outstanding is more than was financed, worded for the contracts the
     * borrower is paying back and the mode their pages are in (OutstandingWording, PB-37/38).
     */
    public static function outstandingNote(User $borrower): string
    {
        $contracts = $borrower->campaigns()->whereIn('status', self::PAYING)->distinct()->pluck('contract_type')->all();

        return OutstandingWording::note($contracts, PlatformMode::for($borrower, AccountType::BORROW));
    }

    /**
     * @return array<string, mixed>
     */
    public static function forInvestor(User $investor): array
    {
        // PB-37: the same per-campaign positions the dashboard and the Investments page add up.
        $totals = PortfolioPositions::totals(PortfolioPositions::for($investor));

        return [
            'totalInvested' => Money::fromCents($totals['investedCents']),
            'heldInEscrow' => Money::fromCents($totals['heldCents']),
            'capitalOut' => Money::fromCents($totals['capitalOutCents']),
            'returnsReceived' => Money::fromCents($totals['returnsCents']),
        ];
    }

    /**
     * ACCOUNTS-1: each side the account has switched on, borrowing first (it is what the review
     * is mostly about), or null for a side that is off.
     *
     * @return array{borrowing: ?array<string, mixed>, investing: ?array<string, mixed>}
     */
    public static function for(User $user): array
    {
        return [
            'borrowing' => $user->canBorrow() ? self::forBorrower($user) : null,
            'investing' => $user->canInvest() ? self::forInvestor($user) : null,
        ];
    }

    /**
     * @return Collection<int, RepaymentSchedule>
     */
    private static function unpaidRows(User $borrower)
    {
        $campaigns = $borrower->campaigns()->whereIn('status', self::PAYING)->pluck('id');

        return RepaymentSchedule::whereIn('campaign_id', $campaigns)->where('status', '!=', 'paid')->get();
    }

    private static function rowCents(RepaymentSchedule $row): int
    {
        return Money::fromDatabase($row->capital_due) + Money::fromDatabase($row->return_due);
    }
}
