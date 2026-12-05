<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\AppearanceRequest;
use App\Http\Requests\Account\NotificationPreferencesRequest;
use App\Http\Requests\Account\PhoneRequest;
use App\Services\KycUpdateService;
use App\Support\AccountClosure;
use App\Support\Legal\LegalAcceptances;
use App\Support\NotificationPreferences;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * PB-65: one Settings page per portal (/individual/settings, /borrower/settings, /admin/settings),
 * always the signed-in user's own (no id in the URL), and the small saves its sections make:
 *
 *   Account        name and email (read-only: they change through KYC), phone (saved at once)
 *   Security       change password, sign out of other devices (OtherDevicesController)
 *   Appearance     theme, Reduce motion, the rail's default (stored on the user, painted first)
 *   Investing      Shariah mode (the existing preference endpoint), only while investing is on
 *   Notifications  email on or off per category
 *   Privacy & data Download my data (DataExportController), whether the account can be closed
 *   Legal          the documents, with the versions and dates accepted
 */
class SettingsController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $request->user();
        $profile = $user->isAdmin() ? null : $user->identityProfile();
        $portal = $user->portalPrefix();

        return Inertia::render('Account/Settings', [
            'account' => [
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $profile?->phone,
                // An administrator has no profile; anyone else's phone is on their identity profile.
                'canEditPhone' => $profile !== null && $user->status === 'verified',
                'kycUrl' => $user->isAdmin() ? null : route("{$portal}.kyc.show"),
            ],
            'appearance' => [
                'theme' => $user->theme ?? 'system',
                'reduceMotion' => $user->reduce_motion,
                'sidebar' => $user->sidebar,
            ],
            // Not "notifications": that is the bell's shared prop, which a page prop would replace.
            'emails' => [
                'categories' => NotificationPreferences::forSettings($user),
                'always' => NotificationPreferences::ALWAYS,
            ],
            'privacy' => [
                'exportUrl' => route('account.data-export'),
                'closure' => $user->isAdmin() ? null : AccountClosure::check($user),
            ],
            'legal' => LegalAcceptances::forSettings($user),
            'urls' => [
                'phone' => route('account.phone'),
                'password' => route('password.update'),
                'otherDevices' => route('account.other-devices'),
                'appearance' => route('account.appearance'),
                'notifications' => route('account.notifications'),
            ],
            // Set after the password was confirmed for a download: the page starts it.
            'download' => $request->session()->get('download'),
        ]);
    }

    /** The phone number, saved at once (as on Update KYC: it isn't checked by an administrator). */
    public function phone(PhoneRequest $request, KycUpdateService $updates): RedirectResponse
    {
        $updates->propose($request->user(), 'details', ['phone' => $request->phone()]);

        return back()->with('status', 'Your phone number has been updated.');
    }

    /**
     * Theme, Reduce motion and the rail's default. The browser has already applied them; this
     * makes them stick, so the next page is painted with them.
     */
    /**
     * The users columns each appearance field writes. Nothing else is ever written, and every one
     * of them comes from a migration (SettingsTest checks each exists): theme and
     * theme_system_at_choice (PB-55/57), reduce_motion and sidebar (PB-65).
     */
    public const APPEARANCE_COLUMNS = [
        'theme' => ['theme', 'theme_system_at_choice'],
        'reduce_motion' => ['reduce_motion'],
        'sidebar' => ['sidebar'],
    ];

    /** Saves only the fields sent: the rail's toggle sends just `sidebar`, the theme switch just the theme. */
    public function appearance(AppearanceRequest $request): RedirectResponse
    {
        $user = $request->user();
        if ($request->has('theme')) {
            $theme = $request->validated('theme');
            $user->theme = $theme === 'system' ? null : $theme;
            $user->theme_system_at_choice = $theme === 'system' ? null : $request->validated('system');
        }
        foreach (['reduce_motion', 'sidebar'] as $field) {
            if ($request->has($field)) {
                $user->{$field} = $request->validated($field);
            }
        }
        $user->save();

        return back();
    }

    public function notifications(NotificationPreferencesRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->notification_preferences = [...($user->notification_preferences ?? []), ...$request->preferences()];
        $user->save();

        return back()->with('status', 'Your email choices have been saved.');
    }
}
