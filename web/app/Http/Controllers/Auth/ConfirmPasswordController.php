<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * PB-65: "Confirm your password", Laravel's password.confirm step before a sensitive action
 * (Download my data). On success the session remembers the confirmation for a few minutes and
 * the user goes back to what they asked for. A download can't be the page an Inertia form lands
 * on, so for the data export they go back to Settings, which starts the download itself.
 */
class ConfirmPasswordController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('Auth/ConfirmPassword');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(
            ['password' => ['required', 'string', 'current_password']],
            [
                'password.required' => 'Enter your password.',
                'password.string' => 'Enter your password.',
                'password.current_password' => 'Your password is incorrect.',
            ],
        );

        $request->session()->passwordConfirmed();

        $intended = $request->session()->pull('url.intended');
        if ($intended === route('account.data-export')) {
            return redirect()->route($request->user()->portalPrefix().'.settings')->with('download', $intended);
        }

        return redirect()->to($intended ?? route($request->user()->portalRoute()));
    }
}
