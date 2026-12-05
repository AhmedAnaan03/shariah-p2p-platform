<?php

namespace App\Support;

use App\Models\User;

/**
 * Which palette and wording the interface uses for a user: conventional (cool grey canvas, calm
 * blue accent) or Shariah (pale sage canvas, mint accent). See docs/design-system-v2/README.md,
 * "Modes and themes".
 *
 * One place decides it, so the server-rendered <html data-mode> (first paint) and the `mode`
 * prop React reads can never disagree.
 *
 * PB-65 (reverses ACCOUNTS-1's per-side rule; docs/decisions.md): the mode is one setting per
 * user, users.shariah_mode, and the user is always in control of it. It is pre-set once from the
 * landing page's choice at sign-up and afterwards changes only with the toggle (the top bar and
 * Settings). No page, request or contract switches it, for Individuals and SMEs alike. It
 * governs the palette, the marketplace (Shariah: Murabahah and Mudarabah only), the dashboard and
 * the shared pages, and the new request form (Shariah: those two contracts only).
 *
 * The pages about one existing contract (its page, schedule, pay panel and cash flow rows) use
 * that contract's own wording and badge whatever the mode: a conventional financing still says
 * "interest" on its own page in Shariah mode. Figures that add contracts together use neutral
 * wording in Shariah mode (OutstandingWording).
 *
 * Administrators and guests are conventional (PB-32 decision): an administrator's pages show both
 * kinds of contract side by side, including conventional rates.
 */
final class PlatformMode
{
    public const CONVENTIONAL = 'conventional';

    public const SHARIAH = 'shariah';

    public static function for(?User $user): string
    {
        return $user?->shariahMode() ? self::SHARIAH : self::CONVENTIONAL;
    }
}
