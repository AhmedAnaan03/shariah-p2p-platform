<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * PB-65: Settings, Security, "Sign out of other devices". After the password is confirmed,
 * Auth::logoutOtherDevices re-hashes it, so every other session (and "remember me" cookie)
 * no longer matches and is signed out on its next request by the AuthenticateSession
 * middleware; this browser stays signed in.
 */
class OtherDevicesController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $request->validate(
            ['password' => ['required', 'string', 'current_password']],
            [
                'password.required' => 'Enter your password to sign out of your other devices.',
                'password.string' => 'Enter your password to sign out of your other devices.',
                'password.current_password' => 'Your password is incorrect.',
            ],
        );

        Auth::logoutOtherDevices($request->input('password'));
        // Remove the other sessions' rows too, so they can't be listed or resumed.
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $request->user()->id)
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }
        AuditLog::record('account.logged_out_other_devices', $request->user());

        return back()->with('status', 'You have been signed out of your other devices.');
    }
}
