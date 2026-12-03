<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * The mode a visitor picks with the landing page's "View the platform as" control (PB-64).
 *
 * The page writes it to a session cookie in the browser (`landing_mode`, left unencrypted so
 * JavaScript can write it), so it lasts for the visit and the server can paint the next visit to
 * `/` in the same mode with no flash. When the visitor opens the registration form, the choice is
 * copied into the server session: that survives signing up, so the investor onboarding step can
 * pre-tick Shariah-only from it. Nothing is stored in the database until the investor saves that
 * step.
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

    /** Once the investor has saved their own choice, the landing page's one no longer applies. */
    public static function forget(Request $request): void
    {
        $request->session()->forget(self::SESSION_KEY);
    }
}
