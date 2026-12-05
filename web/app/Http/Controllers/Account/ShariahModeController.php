<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ShariahModeRequest;
use Illuminate\Http\RedirectResponse;

/**
 * Saves the Shariah mode toggle (PB-65; the top bar's switch and Settings). This is the only
 * place the setting changes after sign-up: no page, request or contract switches it.
 *
 * The switch has already changed the palette in the browser; this makes it stick, so the next
 * page (and the next sign-in) starts in the same mode. No user id in the URL: it only ever
 * changes the signed-in user's own setting.
 */
class ShariahModeController extends Controller
{
    public function __invoke(ShariahModeRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->shariah_mode = $request->boolean('shariah_mode');
        $user->save();

        return back()->with('status', $user->shariah_mode ? 'Shariah mode is on.' : 'Shariah mode is off.');
    }
}
