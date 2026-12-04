<?php

namespace App\Support;

use App\Models\Campaign;
use App\Models\Pledge;
use App\Models\User;
use App\Services\WalletLedger;

/**
 * PB-65: whether an account could be closed now, and what stands in the way. Closing is done by
 * an administrator on request (Settings says how to ask); nothing here deletes or changes
 * anything, and nothing is ever deleted automatically.
 *
 * An account can be closed when none of these is true:
 *   - a financing request is being reviewed, raising money, or being paid back;
 *   - money is held in the user's pledges (a campaign still raising);
 *   - the wallet has money in it (withdraw it first).
 */
final class AccountClosure
{
    /** Requests that keep an account open: in review, raising, paid out or being paid back. */
    private const OPEN_REQUESTS = [Campaign::STATUS_SUBMITTED, Campaign::STATUS_LIVE, Campaign::STATUS_FUNDED, Campaign::STATUS_REPAYING];

    public const HOW_TO_ASK = 'To close your account, contact the platform administrator from the email address you registered with. This prototype has no closure tool: the administrator checks the conditions below and handles the request by hand. Your records are kept as the Privacy Policy describes; nothing is deleted automatically.';

    /**
     * @return array{possible: bool, blockers: list<string>, how: string}
     */
    public static function check(User $user): array
    {
        $blockers = [];

        $requests = Campaign::where('borrower_id', $user->id)->whereIn('status', self::OPEN_REQUESTS)->count();
        if ($requests > 0) {
            $blockers[] = $requests === 1
                ? 'You have a financing request that is being reviewed, raising money or being paid back.'
                : "You have {$requests} financing requests that are being reviewed, raising money or being paid back.";
        }

        $held = Money::fromDatabase(Pledge::where('investor_id', $user->id)->where('status', 'held')->sum('amount'));
        if ($held > 0) {
            $blockers[] = 'You have '.Money::format($held).' held in pledges to campaigns that are still raising money.';
        }

        $balance = app(WalletLedger::class)->balanceFor($user);
        if ($balance > 0) {
            $blockers[] = 'Your wallet holds '.Money::format($balance).'. Withdraw it first.';
        }

        return ['possible' => $blockers === [], 'blockers' => $blockers, 'how' => self::HOW_TO_ASK];
    }
}
