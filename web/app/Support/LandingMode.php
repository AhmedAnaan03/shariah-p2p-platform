<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * The mode a visitor picks on the landing page (PB-64; the "Preview a mode" control since PB-67).
 *
 * The page writes it to a session cookie in the browser (`landing_mode`, left unencrypted so
 * JavaScript can write it), so it lasts for the visit and the server can paint the next visit to
 * `/` in the same mode with no flash. When the visitor opens the registration form, the choice is
 * copied into the server session, and on sign-up it becomes the account's Shariah mode setting
 * (PB-65): the one time it is set by anything but the toggle.
 */
final class LandingMode
{
    public const COOKIE = 'landing_mode';

    public const SESSION_KEY = 'landing_mode';

    /** The mode chosen on the landing page this visit, or null if none (or an unknown value). */
    public static function chosen(Request $request): ?string
    {
        $value = $request->cookie(self::COOKIE);

        return in_array($value, [PlatformMode::CONVENTIONAL, PlatformMode::SHARIAH], true) ? $value : null;
    }

    /** Copy the visitor's choice from the cookie into the session (registration). */
    public static function carry(Request $request): void
    {
        $mode = self::chosen($request);

        if ($mode !== null) {
            $request->session()->put(self::SESSION_KEY, $mode);
        }
    }

    /** True when the visitor chose Shariah on the landing page before signing up. */
    public static function prefersShariah(Request $request): bool
    {
        return $request->session()->get(self::SESSION_KEY) === PlatformMode::SHARIAH;
    }

    /** Once the account has its own setting, the landing page's choice no longer applies. */
    public static function forget(Request $request): void
    {
        $request->session()->forget(self::SESSION_KEY);
    }
}
