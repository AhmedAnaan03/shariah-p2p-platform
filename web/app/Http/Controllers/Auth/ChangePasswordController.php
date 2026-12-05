<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

/**
 * Change password (PB-06), a form in Settings, Security since PB-65.
 */
class ChangePasswordController extends Controller
{
    /**
     * Save the new password. ChangePasswordRequest has already checked the current one.
     */
    public function update(ChangePasswordRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->update(['password' => $request->validated('password')]);
        // PB-65: AuthenticateSession compares the session's stored password hash with the user's;
        // keep this session's in step, so changing your password never signs you out here.
        $request->session()->put('password_hash_'.Auth::getDefaultDriver(), $user->getAuthPassword());

        return back()->with('status', 'Your password has been changed.');
    }
}
