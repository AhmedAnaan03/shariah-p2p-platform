<?php

namespace App\Support;

use App\Models\Campaign;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Which palette the whole interface uses for a user: conventional (cool grey canvas, calm blue
 * accent) or Shariah (pale sage canvas, mint accent). See docs/design-system-v2/README.md, "Modes
 * and themes".
 *
 * One place decides it, so the server-rendered <html data-mode> (first paint) and the `mode`
 * prop React reads can never disagree.
 *
 * ACCOUNTS-1: per side of the account, since an Individual can invest and borrow.
 *
 * - Investing pages (/investor/...): Shariah when the Individual has turned on Shariah-only
 *   (investor_profiles.shariah_only). The preference belongs to the investing side only.
 * - Borrowing pages (an SME's portal, and the financing pages): Shariah when the most recent
 *   financing request is a Murabahah or Mudarabah (PB-13). While a new request is filled in,
 *   the page follows the contract picked.
 * - The pages both sides share (an Individual's home, wallet, cash flow, Update KYC): Shariah
 *   only when every side switched on is Shariah. Those pages show figures from both sides, and
 *   Shariah mode must never sit over a conventional financing's figures; so an Individual who
 *   invests Shariah-only but repays a conventional request sees them in conventional mode.
 * - Administrators and guests: conventional. Administrators stay conventional (PB-32
 *   decision): their pages show both kinds of contract side by side, including conventional
 *   rates.
 */
final class PlatformMode
{
    public const CONVENTIONAL = 'conventional';

    public const SHARIAH = 'shariah';

    /**
     * @param  ?string  $side  AccountType::INVEST or AccountType::BORROW for that side's pages;
     *                         null for the pages both sides share
     */
    public static function for(?User $user, ?string $side = null): string
    {
        if ($user === null || $user->isAdmin()) {
            return self::CONVENTIONAL;
        }

        if ($side !== null) {
            return self::forSide($user, $side) ? self::SHARIAH : self::CONVENTIONAL;
        }

        $sides = array_filter([AccountType::INVEST, AccountType::BORROW], fn (string $side) => $user->hasCapability($side));
        foreach ($sides as $side) {
            if (! self::forSide($user, $side)) {
                return self::CONVENTIONAL;
            }
        }

        return $sides === [] ? self::CONVENTIONAL : self::SHARIAH;
    }

    /**
     * The mode for the page being requested: its side comes from the route name.
     */
    public static function forRequest(Request $request): string
    {
        return self::for($request->user(), self::sideOf($request));
    }

    /**
     * investor.* pages are the investing side; borrower.* pages the borrowing side (the whole
     * of an SME's portal is borrowing). Everything else is shared.
     */
    public static function sideOf(Request $request): ?string
    {
        $name = (string) $request->route()?->getName();

        return match (true) {
            str_starts_with($name, 'investor.') => AccountType::INVEST,
            str_starts_with($name, 'borrower.') => AccountType::BORROW,
            default => null,
        };
    }

    private static function forSide(User $user, string $side): bool
    {
        if (! $user->hasCapability($side)) {
            return false;
        }

        return $side === AccountType::INVEST
            ? (bool) $user->investorProfile?->shariah_only
            : Campaign::isShariahContract($user->campaigns()->latest('id')->value('contract_type'));
    }
}
