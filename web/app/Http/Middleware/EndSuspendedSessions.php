<?php

namespace App\Http\Middleware;

use App\Http\Requests\Auth\LoginRequest;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * PB-43: a suspended or closed account is signed out on its next request, wherever it is still
 * signed in. AccountSuspension already deletes its sessions and replaces its "remember me" token;
 * this catches anything those can't reach (another session driver, a request already under
 * way), and tells the user why on the sign-in page. A no-op for guests.
 */
class EndSuspendedSessions
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && $user->isSuspended()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => LoginRequest::refusal($user)]);
        }

        return $next($request);
    }
}
