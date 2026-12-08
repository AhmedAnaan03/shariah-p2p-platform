<?php

use App\Http\Middleware\EndSuspendedSessions;
use App\Http\Middleware\EnsureAccountType;
use App\Http\Middleware\EnsureCapability;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireCurrentLegalAcceptance;
use App\Http\Middleware\SecurityHeaders;
use App\Support\GuestTheme;
use App\Support\LandingMode;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // PB-44: the security headers (CSP with a per-request nonce, framing, sniffing, referrer,
        // permissions, HSTS over HTTPS). Global, not in the web group, so they are on every
        // response: a 404 for an unknown URL never reaches the web group's middleware.
        $middleware->prepend(SecurityHeaders::class);

        // PB-44: the demo's HTTPS proxy (npm run serve:https) runs on this machine and says the
        // request arrived over HTTPS. Only a proxy on this machine is believed; behind a real load
        // balancer, list its address here.
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);

        $middleware->web(append: [
            // PB-65: a session whose password hash no longer matches the user's (after "Sign out
            // of other devices") is signed out on its next request. A no-op for guests.
            AuthenticateSession::class,
            // PB-43: a suspended or closed account is signed out on its next request.
            EndSuspendedSessions::class,
            HandleInertiaRequests::class,
            // PB-65: a newer version of a legal document the user accepted must be accepted
            // before anything else (after Inertia, so its redirects are Inertia redirects).
            RequireCurrentLegalAcceptance::class,
        ]);

        // Cookies the browser writes itself (PB-64): the landing page's mode for the visit and a
        // guest's theme choice. Encrypted cookies can only be written by the server.
        $middleware->encryptCookies(except: [LandingMode::COOKIE, GuestTheme::CHOICE_COOKIE, GuestTheme::SYSTEM_COOKIE]);

        // ACCOUNTS-1: ->middleware('account:individual,sme') picks the portal by account type, and
        // ->middleware('capability:invest') checks that a side is switched on.
        $middleware->alias([
            'account' => EnsureAccountType::class,
            'capability' => EnsureCapability::class,
        ]);

        // 'auth' sends guests to the sign-in page; 'guest' sends signed-in users to their own
        // portal (e.g. a signed-in Individual opening /login lands on /individual).
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn (Request $request) => route($request->user()->portalRoute()));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // PB-69: a refused date of birth isn't flashed into the session with the old input, so
        // nothing about a refused registration is kept beyond the request log. (Inertia forms
        // keep their own values, so nothing is lost on screen.)
        $exceptions->dontFlash(['date_of_birth']);

        // A signed-out browser sending a form to a signed-in route (the session expired, then
        // Sign out, a pledge, a top-up): Laravel would remember the page the form was sent from
        // as the "intended" URL, and whoever signs in next in this browser would be sent there.
        // A form isn't a page to return to, so: Sign out lands on the home page (they are signed
        // out already), anything else on the sign-in page, and nothing is remembered. A page
        // someone tried to open (GET) is still remembered; IntendedUrl checks it at sign-in.
        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if ($request->expectsJson() || $request->isMethod('GET') || $request->isMethod('HEAD')) {
                return null; // Laravel's default
            }

            return $request->routeIs('logout') ? redirect()->route('home') : redirect()->route('login');
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
