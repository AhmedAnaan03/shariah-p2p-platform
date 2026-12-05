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
 * - Shariah mode never says "interest" (CLAUDE.md), and must not misdescribe a conventional
 *   contract's interest as profit or markup either (PB-65), so a figure that includes one says
 *   what is true of every contract: it includes the return agreed for investors, and each
 *   contract's own page shows its terms (NEUTRAL).
 * - A Murabahah: the agreed markup, in either mode.
 * - A Mudarabah: only the planned capital return, since the profit share depends on what the
 *   business earns. Never "owed" or "repay": a Mudarabah is not a debt.
 */
final class OutstandingWording
{
    public const NOTHING = 'Nothing is being paid back on this platform yet.';

    /** PB-65: Shariah mode, when a conventional contract is among those being paid back. */
    public const NEUTRAL = 'Includes the return agreed for investors that is still to pay, so it is higher than the amount financed. Each contract’s page shows its own terms.';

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
        if ($conventional && $shariah) {
            $parts[] = self::NEUTRAL;
        } elseif ($murabahah || $conventional) {
            $what = match (true) {
                $murabahah && $conventional => 'the agreed markup and the interest',
                $murabahah => 'the agreed markup',
                default => 'the interest',
            };
            $parts[] = "Includes {$what} still to pay, so it is higher than the amount financed.";
        }
        if ($mudarabah) {
            $parts[] = self::MUDARABAH;
        }

        return implode(' ', $parts);
    }
}
