<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * ACCOUNTS-1: lets the request through only if the signed-in user's account type is one of those
 * named in the route, e.g. ->middleware('account:individual,sme'). Always used after 'auth'.
 *
 * The account type decides the portal (its shell, rail and dashboard), not what the user may do:
 * that is the capability middleware's job. So the pages every portal has (home, wallet, cash
 * flow, account setup, Update KYC) answer someone from another portal by sending them to the
 * same page in their own portal, which keeps old links and bookmarks working (an Individual who
 * was a borrower opening /borrower/wallet lands on /individual/wallet). Anything else is 403.
 */
class EnsureAccountType
{
    /** The route-name suffixes every non-admin portal registers. */
    public const SHARED_PAGES = ['portal', 'wallet.show', 'cash-flow', 'onboarding', 'onboarding.show', 'kyc.show', 'kyc.edit', 'profile.edit', 'documents.index', 'settings'];

    public function handle(Request $request, Closure $next, string ...$types): Response
    {
        $user = $request->user();
        if (in_array($user?->account_type, $types, true)) {
            return $next($request);
        }

        if ($user !== null && ! $user->isAdmin() && $request->isMethod('GET') && ($own = self::ownPage($request)) !== null) {
            return redirect($own);
        }

        // 403 Forbidden rather than a redirect: the user is signed in, this portal just isn't
        // theirs, and a 403 is what the access tests check for.
        abort(403);
    }

    /**
     * The URL of the same shared page in the user's own portal, or null if the page isn't one.
     */
    private static function ownPage(Request $request): ?string
    {
        $name = (string) $request->route()?->getName();
        // Only between the Individual and SME portals; the admin portal is never redirected to
        // or from, it is 403.
        if (! str_starts_with($name, 'individual.') && ! str_starts_with($name, 'borrower.')) {
            return null;
        }
        $suffix = substr($name, strpos($name, '.') + 1);
        $target = $request->user()->portalPrefix().'.'.$suffix;
        if (! in_array($suffix, self::SHARED_PAGES, true) || ! Route::has($target)) {
            return null;
        }

        try {
            $url = route($target, $request->route()->parameters());
        } catch (\Throwable) {
            return null; // e.g. a step the other portal doesn't have
        }
        $query = $request->getQueryString();

        return $query ? "{$url}?{$query}" : $url;
    }
}
