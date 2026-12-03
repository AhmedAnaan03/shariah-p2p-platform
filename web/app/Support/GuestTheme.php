<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * A guest's light / dark choice (PB-64). Signed-in users keep theirs on the account (PB-55,
 * PB-57); a visitor on the landing page has no account, so the theme toggle writes the same two
 * values to cookies instead: the choice, and the device's setting when it was made.
 *
 * HandleInertiaRequests shares them as the usual `theme` prop, so app.blade.php's head script
 * applies them before the first paint exactly as it does for an account, with no flash. Both
 * cookies are left unencrypted because the browser writes them.
 */
final class GuestTheme
{
    public const CHOICE_COOKIE = 'theme_choice';

    public const SYSTEM_COOKIE = 'theme_system_at_choice';

    /**
     * @return array{choice: ?string, systemAtChoice: ?string}
     */
    public static function fromCookies(Request $request): array
    {
        return [
            'choice' => self::valid($request->cookie(self::CHOICE_COOKIE)),
            'systemAtChoice' => self::valid($request->cookie(self::SYSTEM_COOKIE)),
        ];
    }

    private static function valid(mixed $value): ?string
    {
        return in_array($value, ['light', 'dark'], true) ? $value : null;
    }
}
