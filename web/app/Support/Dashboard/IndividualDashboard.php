<?php

namespace App\Support\Dashboard;

use App\Models\User;
use App\Services\WalletLedger;
use App\Support\AccountType;
use App\Support\ActivityHistory;
use App\Support\CashFlow\CashFlowCalendar;
use App\Support\Money;
use App\Support\PlatformActivity;
use App\Support\SideStart;

/**
 * ACCOUNTS-2: the Individual dashboard, one composition for both sides of the account:
 *
 *   1. key figures: wallet balance, then for each side that is on its figures (investing: capital
 *      at work; borrowing: amount outstanding and the next payment or capital return). A side that
 *      is off has its "Start investing" / "Apply for financing" tile in their place instead;
 *   2. charts: the portfolio by contract and by grade (investing), and how much of the financing
 *      being paid back is paid (borrowing);
 *   3. the upcoming cash flow in both directions and the KYC card;
 *   4. the person's own activity history, the last rows for All, Investing and Borrowing.
 *
 * Every figure comes from the ledger and the records (InvestorDashboard, BorrowerDashboard,
 * PlatformActivity, ActivityHistory), never the page.
 */
final class IndividualDashboard
{
    /**
     * @return array<string, mixed>
     */
    public static function for(User $user): array
    {
        return [
            'walletBalance' => Money::fromCents(app(WalletLedger::class)->balanceFor($user)),
            'investing' => $user->canInvest() ? self::investing($user) : null,
            'borrowing' => $user->canBorrow() ? self::borrowing($user) : null,
            'start' => [
                AccountType::INVEST => $user->canInvest() ? null : SideStart::props($user, AccountType::INVEST),
                AccountType::BORROW => $user->canBorrow() ? null : SideStart::props($user, AccountType::BORROW),
            ],
            'cashFlow' => CashFlowCalendar::upcoming($user),
            'activity' => ActivityHistory::latest($user),
            'filters' => ActivityHistory::FILTERS,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function investing(User $user): array
    {
        $dashboard = InvestorDashboard::for($user);

        return [
            'hasInvestments' => $dashboard['hasInvestments'],
            'atWork' => $dashboard['atWork'],
            'byContract' => $dashboard['byContract'],
            'byGrade' => $dashboard['byGrade'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function borrowing(User $user): array
    {
        $dashboard = BorrowerDashboard::for($user);
        $repaid = PlatformActivity::repaidCents($user);
        $outstanding = PlatformActivity::outstandingCents($user);
        $total = $repaid + $outstanding;

        return [
            'hasFunded' => $dashboard['stats']['hasFunded'],
            'outstanding' => $dashboard['stats']['outstanding'],
            'outstandingNote' => $dashboard['stats']['outstandingNote'],
            'next' => $dashboard['stats']['next'],
            'repaid' => Money::fromCents($repaid),
            // Of the financing being paid back; null when nothing is (no ring to draw).
            'repaidPercent' => $total > 0 ? round($repaid / $total * 100, 1) : null,
        ];
    }
}
