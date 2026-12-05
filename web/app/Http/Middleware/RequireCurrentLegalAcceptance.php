<?php

namespace App\Http\Middleware;

use App\Support\Legal\LegalAcceptances;
use App\Support\Legal\LegalDocuments;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * PB-65: when a newer version of a legal document the user accepted is in force, every page
 * sends them to "We've updated our documents" until they accept it (the Terms and the Privacy
 * Policy say so). Only that screen, the documents themselves and signing out stay open.
 *
 * One query per session and set of versions: once the user is up to date, the versions in force
 * are remembered in the session, so the check runs again only when a version changes.
 */
class RequireCurrentLegalAcceptance
{
    public const SESSION_KEY = 'legal.up_to_date';

    /** Routes that stay open while acceptance is pending. */
    private const OPEN = ['legal.accept', 'legal.accept.store', 'logout', 'legal.terms', 'legal.privacy', 'legal.risk'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null || $request->routeIs(...self::OPEN)) {
            return $next($request);
        }

        $versions = self::fingerprint();
        if ($request->session()->get(self::SESSION_KEY) === $versions) {
            return $next($request);
        }

        if (LegalAcceptances::outdated($user) === []) {
            $request->session()->put(self::SESSION_KEY, $versions);

            return $next($request);
        }

        // A page they were opening is where they go once they accept; a form isn't.
        return $request->isMethod('GET') ? redirect()->guest(route('legal.accept')) : redirect()->route('legal.accept');
    }

    /** The versions in force, as one string. */
    public static function fingerprint(): string
    {
        return implode(',', array_map(fn (array $meta) => $meta['version'], LegalDocuments::all()));
    }
}
