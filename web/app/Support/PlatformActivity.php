<?php

namespace App\Support;

use App\Models\Campaign;
use App\Models\InvestorPayout;
use App\Models\Pledge;
use App\Models\RepaymentSchedule;
use App\Models\Role;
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
 * received.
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
     * PB-62 review: why the amount outstanding is more than was financed, worded for the
     * contracts the borrower is paying back. A Murabahah's outstanding amount includes the
     * agreed markup and a conventional one the agreed return still to come, so it is higher than
     * the amount financed; a Mudarabah's is only its planned capital return, since the profit
     * share depends on what the business earns. Never "interest" (the page may be in Shariah
     * mode) and never "owed" (a Mudarabah is not a debt).
     */
    public static function outstandingNote(User $borrower): string
    {
        $contracts = $borrower->campaigns()->whereIn('status', self::PAYING)->distinct()->pluck('contract_type')->all();
        $murabahah = in_array(Campaign::CONTRACT_MURABAHAH, $contracts, true);
        $conventional = in_array(Campaign::CONTRACT_CONVENTIONAL, $contracts, true);
        $mudarabah = in_array(Campaign::CONTRACT_MUDARABAH, $contracts, true);

        if (! $murabahah && ! $conventional && ! $mudarabah) {
            return 'Nothing is being paid back on this platform yet.';
        }

        $parts = [];
        if ($murabahah || $conventional) {
            $what = match (true) {
                $murabahah && $conventional => 'the agreed markup or profit',
                $murabahah => 'the agreed markup',
                default => 'the agreed profit',
            };
            $parts[] = "Includes {$what} still to pay, so it is higher than the amount financed.";
        }
        if ($mudarabah) {
            $parts[] = 'For a Mudarabah, only the planned capital return: the profit share depends on what the business earns.';
        }

        return implode(' ', $parts);
    }

    /**
     * @return array<string, mixed>
     */
    public static function forInvestor(User $investor): array
    {
        $pledges = Pledge::where('investor_id', $investor->id);
        $settled = Money::fromDatabase((clone $pledges)->where('status', 'settled')->sum('amount'));
        $payouts = InvestorPayout::where('investor_id', $investor->id);
        $capitalBack = Money::fromDatabase((clone $payouts)->sum('capital_amount'))
            + Money::fromDatabase((clone $payouts)->sum('loss_restored_amount'));
        $losses = Money::fromDatabase((clone $payouts)->sum('loss_amount'));

        return [
            'totalInvested' => Money::fromCents(Money::fromDatabase((clone $pledges)->whereIn('status', Pledge::COUNTED_STATUSES)->sum('amount'))),
            'heldInEscrow' => Money::fromCents(Money::fromDatabase((clone $pledges)->where('status', 'held')->sum('amount'))),
            'capitalOut' => Money::fromCents(max(0, $settled - $capitalBack - $losses)),
            'returnsReceived' => Money::fromCents(Money::fromDatabase((clone $payouts)->sum('return_amount'))),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function for(User $user): array
    {
        return $user->hasRole(Role::INVESTOR) ? self::forInvestor($user) : self::forBorrower($user);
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
