<?php

namespace App\Http\Middleware;

use App\Support\AccountType;
use App\Support\SideStart;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * ACCOUNTS-1: lets the request through only if the user has the side named in the route switched
 * on, e.g. ->middleware('capability:invest'). Authorisation checks capabilities, not account types
 * or roles. Always used after 'auth' and 'account:'.
 *
 * - The account type can never have the side (an SME investing, an administrator): 403.
 * - An Individual who hasn't switched it on yet, opening a page: a short "Start investing" or
 *   "Apply for financing" screen (200) instead of an error, so every rail item leads somewhere.
 * - The same Individual sending a form (a pledge, a request): 403. The screen is the only way in.
 */
class EnsureCapability
{
    public function handle(Request $request, Closure $next, string $side): Response
    {
        $user = $request->user();
        if ($user?->hasCapability($side)) {
            return $next($request);
        }

        abort_unless($user !== null && AccountType::allows($user->account_type, $side), 403);
        abort_unless($request->isMethod('GET'), 403);

        return Inertia::render('Individual/SideLocked', SideStart::props($user, $side, screen: true))->toResponse($request);
    }
}
