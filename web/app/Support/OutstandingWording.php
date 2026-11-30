<?php

namespace App\Support;

use App\Models\Campaign;

/**
 * Why a borrower's amount outstanding is more than they were financed (PB-62, reworded in
 * PB-37/38), for the contracts they are paying back and the mode the page is in. One place, so
 * Update KYC and the borrower dashboard always say the same thing and every combination is
 * tested.
 *
 * - A conventional contract in conventional mode: the amount includes the interest still to
 *   pay, said plainly.
 * - Shariah mode never says "interest" (CLAUDE.md), so a conventional contract shown there keeps
 *   the neutral "agreed profit" wording.
 * - A Murabahah: the agreed markup, in either mode.
 * - A Mudarabah: only the planned capital return, since the profit share depends on what the
 *   business earns. Never "owed" or "repay": a Mudarabah is not a debt.
 */
final class OutstandingWording
{
    public const NOTHING = 'Nothing is being paid back on this platform yet.';

    public const MUDARABAH = 'For a Mudarabah, only the planned capital return: the profit share depends on what the business earns.';

    /**
     * @param  list<string>  $contracts  the contract types being paid back (any order, repeats ignored)
     * @param  string  $mode  PlatformMode::CONVENTIONAL or PlatformMode::SHARIAH
     */
    public static function note(array $contracts, string $mode): string
    {
        $murabahah = in_array(Campaign::CONTRACT_MURABAHAH, $contracts, true);
        $conventional = in_array(Campaign::CONTRACT_CONVENTIONAL, $contracts, true);
        $mudarabah = in_array(Campaign::CONTRACT_MUDARABAH, $contracts, true);

        if (! $murabahah && ! $conventional && ! $mudarabah) {
            return self::NOTHING;
        }

        $shariah = $mode === PlatformMode::SHARIAH;
        $parts = [];
        if ($murabahah || $conventional) {
            $what = match (true) {
                $murabahah && $conventional => $shariah ? 'the agreed markup or profit' : 'the agreed markup and the interest',
                $murabahah => 'the agreed markup',
                default => $shariah ? 'the agreed profit' : 'the interest',
            };
            $parts[] = "Includes {$what} still to pay, so it is higher than the amount financed.";
        }
        if ($mudarabah) {
            $parts[] = self::MUDARABAH;
        }

        return implode(' ', $parts);
    }
}
