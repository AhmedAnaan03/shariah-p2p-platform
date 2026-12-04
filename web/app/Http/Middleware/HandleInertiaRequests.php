<?php

namespace App\Http\Middleware;

use App\Support\AccountType;
use App\Support\GuestTheme;
use App\Support\KycReview;
use App\Support\Legal\LegalDocuments;
use App\Support\NotificationFeed;
use App\Support\PlatformMode;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),

            // Only the fields the React pages need; never the whole model (no password hash,
            // remember token or encrypted fields can leak into the page's JSON).
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    // ACCOUNTS-1: the account type picks the portal shell and rail; the
                    // capabilities say which sides are switched on.
                    'account_type' => $user->account_type,
                    'account_label' => AccountType::label($user->account_type),
                    'portal' => $user->portalPrefix(),
                    'can_invest' => $user->canInvest(),
                    'can_borrow' => $user->canBorrow(),
                    'status' => $user->status,
                    // The admin's reason after a rejection or suspension; shown to the user.
                    'status_reason' => $user->status_reason,
                    // PB-62: the periodic KYC review, for the banner and the "Update KYC" link.
                    // Null for admins and for accounts not verified yet.
                    'kyc' => KycReview::toArray($user),
                ] : null,
            ],

            // One-off message set with ->with('status', '...') on a redirect.
            'flash' => [
                'status' => fn () => $request->session()->get('status'),
                // An information message rather than a success, e.g. why a campaign page sent
                // the investor back to the marketplace (PB-31).
                'notice' => fn () => $request->session()->get('notice'),
            ],

            // The platform-wide palette (PB-51). Not lazy: app.blade.php also reads it to put
            // data-mode on <html>, so the first paint is already in the right colours.
            // ACCOUNTS-1: worked out for this page's side of the account (PlatformMode).
            'mode' => PlatformMode::forRequest($request),

            // The theme choice (PB-55, PB-57): light, dark or null (follow the device), and the
            // device's setting when it was chosen. Not lazy: app.blade.php puts both on <html>
            // for the first paint. A guest's choice on the landing page is kept in cookies
            // (PB-64); with none, guests follow their device.
            'theme' => $user
                ? ['choice' => $user->theme, 'systemAtChoice' => $user->theme_system_at_choice]
                : GuestTheme::fromCookies($request),

            // PB-65: Reduce motion (system, on, off) and the rail's default on desktop. Not lazy:
            // app.blade.php puts both on <html> (data-motion, data-rail) for the first paint, so
            // neither the motion nor the rail's width jumps once the page loads. Guests follow
            // their device, with the rail collapsed.
            'preferences' => [
                'reduceMotion' => $user?->reduce_motion ?? 'system',
                'sidebar' => $user?->sidebar ?? 'collapsed',
            ],

            // PB-65: the bell's recent notifications and unread count. Lazy: worked out only when a
            // page asks for it (every portal page's header does).
            'notifications' => fn () => $user ? NotificationFeed::for($user) : null,

            // PB-65: the legal documents in force, for the account menu and footers.
            'legal' => LegalDocuments::links(),

            // PB-34: the demo time tool's sidebar link, for administrators on a developer's
            // machine only (its routes exist only when APP_ENV is local).
            'demoTools' => app()->environment('local') && $user?->isAdmin(),

            // The top bar's Shariah-only switch, once investing is switched on. It sets the
            // investing side's preference (ACCOUNTS-1), so the investing pages follow it at once
            // and the shared pages when the borrowing side (if any) is Shariah too.
            'modeSwitch' => $user?->canInvest() ? [
                'available' => $user->investorProfile !== null,
                'url' => route('investor.preferences.shariah-only'),
            ] : null,
        ];
    }
}
