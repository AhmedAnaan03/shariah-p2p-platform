<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * PB-44: the security headers on every web response.
 *
 *  - Content-Security-Policy (HTML pages only): scripts and stylesheets only from this site, plus
 *    the inline theme script and Vite's tags, which carry this request's nonce; no inline styles
 *    (the <style> elements Inertia, Radix and Motion add at run time get the nonce too:
 *    resources/js/lib/cspNonce.js; React's style props go through the CSSOM, which CSP allows);
 *    no plugins, no framing, forms post only here. Not sent while the Vite dev server is running
 *    (a developer's machine): CSP can't name its IPv6 address ([::1]), so it would block the dev
 *    server's own scripts.
 *  - X-Frame-Options and frame-ancestors: no other site can frame the app (clickjacking).
 *  - X-Content-Type-Options: nosniff, so a browser never runs an upload as a script.
 *  - Referrer-Policy: other sites see only the origin, never a page's path or query.
 *  - Permissions-Policy: camera, microphone, location, payment and the like are switched off.
 *  - Cross-Origin-Opener-Policy: a page opened from another site can't reach this window (on
 *    HTTPS or this machine only, where browsers apply it).
 *  - Cross-Origin-Resource-Policy: no other site can load the app's responses (a KYC document,
 *    an export) into its own page; Cross-Origin-Embedder-Policy (with the CSP): the pages load
 *    nothing from other sites that hasn't agreed to it.
 *  - Strict-Transport-Security, only over HTTPS and never for this machine (localhost or an IP
 *    address): the browser keeps to HTTPS for that host, on every port, for a year. Sent to
 *    localhost by the HTTPS demo, it would force http://localhost:8000 onto HTTPS too.
 *  - Cache-Control: no-store on a signed-in user's responses, and Inertia's history encryption
 *    (on HTTPS or this machine), so nothing personal is left in the browser after signing out.
 *  - No X-Powered-By: the PHP version isn't advertised.
 */
class SecurityHeaders
{
    public const PERMISSIONS = 'accelerometer=(), autoplay=(), camera=(), display-capture=(), geolocation=(), gyroscope=(), magnetometer=(), microphone=(), midi=(), payment=(), publickey-credentials-get=(), usb=(), interest-cohort=()';

    public const HSTS = 'max-age=31536000; includeSubDomains';

    public function handle(Request $request, Closure $next): Response
    {
        // One nonce per request; @vite and the theme script in app.blade.php print it.
        $nonce = Vite::useCspNonce();

        // Browsers offer COOP, COEP and the crypto Inertia's history encryption needs only on a
        // trustworthy origin: HTTPS, or this machine. A demo opened over plain HTTP by its network
        // address goes without them.
        $trustworthy = $request->isSecure() || in_array($request->getHost(), ['localhost', '127.0.0.1', '::1', '[::1]'], true);

        // The pages Inertia keeps in the browser's history are encrypted with a key held in the
        // session, so Back after signing out (SessionController::destroy clears the history)
        // can't show the last user's figures.
        if ($trustworthy) {
            Inertia::encryptHistory();
        }

        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', self::PERMISSIONS);
        $headers->set('Cross-Origin-Resource-Policy', 'same-origin');
        if ($trustworthy) {
            $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        }
        if ($request->isSecure() && ! self::isLocalHost($request->getHost())) {
            $headers->set('Strict-Transport-Security', self::HSTS);
        }
        if (self::isHtml($response) && ! Vite::isRunningHot()) {
            $headers->set('Content-Security-Policy', self::policy($nonce, $request->isSecure()));
            if ($trustworthy) {
                $headers->set('Cross-Origin-Embedder-Policy', 'require-corp');
            }
        }
        // A signed-in user's pages hold their money and documents: never stored by the browser or
        // anything in between (downloads already say no-store).
        if ($request->user() !== null && ! str_contains((string) $headers->get('Cache-Control'), 'no-store')) {
            $headers->set('Cache-Control', 'no-store, private');
        }

        // PHP adds X-Powered-By (its version) itself, outside the response object.
        $headers->remove('X-Powered-By');
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        return $response;
    }

    /** The Content-Security-Policy for an HTML page with this nonce. */
    public static function policy(string $nonce, bool $secure = false): string
    {
        return implode('; ', array_filter([
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}'",
            "style-src 'self' 'nonce-{$nonce}'",
            "img-src 'self' data: blob:",
            "font-src 'self' data:",
            "connect-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
            $secure ? 'upgrade-insecure-requests' : null,
        ]));
    }

    /**
     * localhost, a *.localhost name or an IP address: never given HSTS. A browser remembers HSTS
     * per host, whatever the port, so the HTTPS demo on localhost:8443 would otherwise break the
     * plain-HTTP app on localhost:8000; browsers ignore it from an IP address anyway.
     */
    public static function isLocalHost(string $host): bool
    {
        $host = strtolower(trim($host, '[]'));

        return $host === 'localhost' || str_ends_with($host, '.localhost') || filter_var($host, FILTER_VALIDATE_IP) !== false;
    }

    private static function isHtml(Response $response): bool
    {
        return str_contains((string) $response->headers->get('Content-Type'), 'text/html');
    }
}
