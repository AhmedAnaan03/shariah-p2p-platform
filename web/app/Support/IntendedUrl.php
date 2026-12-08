<?php

namespace App\Support;

use App\Models\User;
use App\Services\KycDocumentStore;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\BackedEnumCaseNotFoundException;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Where to send a user who has just signed in or registered: the page they were trying to open
 * (Laravel's "intended" URL), but only if it is theirs to open, otherwise their portal home.
 *
 * The intended URL is stored by the 'auth' middleware when a signed-out browser asks for a
 * protected page. It belongs to the browser, not to a person: after a session expires, the next
 * click stores the page that was open, and whoever signs in next in that browser would be sent
 * there, to someone else's request (404) or another portal's page (403). Inertia then shows that
 * error in a dialog over the sign-in page. So the URL is checked here, for this user:
 *
 * 1. it is a page of this app that needs signing in (not a guest page or another site);
 * 2. every `account:` middleware on its route matches the user's account type, and every
 *    `capability:` one names a side the account type can have (ACCOUNTS-1);
 * 3. its route parameters resolve (the campaign, document or user exists);
 * 4. a route with a parameter passes the same check its controller makes (CHECKS below). A
 *    parameterised route with no entry is never returned to, so a new one can't slip through
 *    (IntendedUrlTest checks every such route has an entry).
 *
 * The URL is always removed from the session, used or not, so it can't apply to a later sign-in.
 */
final class IntendedUrl
{
    /** Routes that answer with a file rather than an Inertia page: a full page load, not an Inertia visit. */
    private const FILES = ['documents.show', 'uploads.show'];

    /**
     * Where to go after signing in or registering, as a response.
     */
    public static function redirect(Request $request, User $user): Response
    {
        $url = self::pullFor($request, $user);

        if ($url === null) {
            return redirect()->route($user->portalRoute());
        }

        return self::isFile($url) ? Inertia::location($url) : redirect()->to($url);
    }

    /**
     * The intended URL if $user may open it, else null. Removes it from the session either way.
     */
    public static function pullFor(Request $request, User $user): ?string
    {
        $url = $request->session()->pull('url.intended');

        return is_string($url) && self::allows($user, $url) ? $url : null;
    }

    public static function allows(User $user, string $url): bool
    {
        $route = self::route($url);
        if ($route === null) {
            return false;
        }

        $middleware = $route->gatherMiddleware();
        if (! in_array('auth', $middleware, true)) {
            return false; // a guest page (sign-in itself) or a public one: the portal is the place
        }
        // ACCOUNTS-1: another portal's page would only redirect or refuse, so the user's own portal
        // is the place. A side that isn't switched on is fine: it shows its "Start ..." screen.
        foreach ($middleware as $name) {
            if (is_string($name) && str_starts_with($name, 'account:') && ! in_array($user->account_type, explode(',', substr($name, 8)), true)) {
                return false;
            }
            if (is_string($name) && str_starts_with($name, 'capability:') && ! AccountType::allows($user->account_type, substr($name, 11))) {
                return false;
            }
        }

        if ($route->parameterNames() === [] && ! self::hasCanMiddleware($middleware)) {
            return true; // the account type decides who may open it
        }

        $check = self::checks()[$route->getName()] ?? null;

        return $check !== null && $check($user, $route);
    }

    /**
     * The route of $url with its parameters bound (models loaded), or null if it isn't a GET page
     * of this app or a parameter doesn't resolve.
     */
    private static function route(string $url): ?Route
    {
        $request = Request::create($url, 'GET');
        if ($request->getSchemeAndHttpHost() !== request()->getSchemeAndHttpHost()) {
            return null;
        }

        /** @var Router $router */
        $router = app('router');
        try {
            $route = $router->getRoutes()->match($request);
            $route->bind($request);
            $router->substituteBindings($route);
            $router->substituteImplicitBindings($route);
        } catch (HttpException|ModelNotFoundException|BackedEnumCaseNotFoundException) {
            return null; // no such page, wrong method, or the model doesn't exist
        }

        return $route;
    }

    /**
     * For each route with a parameter: whether $user would get the page rather than a 404 or 403.
     * These mirror the checks in the controllers and policies.
     *
     * @return array<string, Closure(User, Route): bool>
     */
    public static function checks(): array
    {
        return [
            // CampaignPolicy::browse: open campaigns, and any campaign the investor pledged to.
            // A conventional one hidden by Shariah mode is refused too (it redirects away).
            'investor.campaigns.show' => fn (User $user, Route $route) => Gate::forUser($user)->inspect('browse', $route->parameter('campaign'))->allowed(),
            // CampaignPolicy::view: a borrower's own requests only.
            'borrower.campaigns.show' => fn (User $user, Route $route) => Gate::forUser($user)->allows('view', $route->parameter('campaign')),
            // PB-29: the business's own Mudarabah (the form redirects if no period can be reported).
            'borrower.campaigns.reports.create' => fn (User $user, Route $route) => Gate::forUser($user)->allows('view', $route->parameter('campaign')),
            // account:admin is all it needs.
            'admin.campaigns.show' => fn () => true,
            'admin.reports.show' => fn () => true,
            // VerificationController::show: administrators are never in the queue.
            'admin.verifications.show' => fn (User $user, Route $route) => ! $route->parameter('user')->isAdmin(),
            // OnboardingController::show: a step of this user's wizard (a later one redirects).
            'borrower.onboarding.show' => fn (User $user, Route $route) => OnboardingSteps::for($user)->has($route->parameter('step')),
            'individual.onboarding.show' => fn (User $user, Route $route) => OnboardingSteps::for($user)->has($route->parameter('step')),
            // PB-62, KycController::edit: a section this user has (finances only once borrowing is on).
            'borrower.kyc.edit' => fn (User $user, Route $route) => self::kycSection($user, $route->parameter('section')),
            'individual.kyc.edit' => fn (User $user, Route $route) => self::kycSection($user, $route->parameter('section')),
            // account:admin is all it needs.
            'admin.kyc-updates.show' => fn () => true,
            // PB-43 and PB-41: account:admin is all they need (an admin's own account page is shown too).
            'admin.users.show' => fn () => true,
            'admin.audit-log.show' => fn () => true,
            // ACCOUNTS-1: the investor portal's old addresses only redirect; the portal is the place.
            'legacy.investor.onboarding.show' => fn () => false,
            'legacy.investor.kyc.edit' => fn () => false,
            // KycDocumentPolicy::view (the owner or an administrator), and the file is still there.
            // PB-65: a notification from the bell: only the user's own.
            'notifications.open' => fn (User $user, Route $route) => $user->notifications()->whereKey($route->parameter('id'))->exists(),
            'documents.show' => fn (User $user, Route $route) => Gate::forUser($user)->allows('view', $route->parameter('document'))
                && app(KycDocumentStore::class)->exists($route->parameter('document')),
            // PB-69: an upload not yet sent with its form: only its owner's.
            'uploads.show' => fn (User $user, Route $route) => $route->parameter('upload')->user_id === $user->id,
        ];
    }

    private static function kycSection(User $user, string $section): bool
    {
        return $section === 'documents' || array_key_exists($section, KycFields::sections($user));
    }

    private static function isFile(string $url): bool
    {
        return in_array(self::route($url)?->getName(), self::FILES, true);
    }

    /**
     * @param  array<int, mixed>  $middleware
     */
    private static function hasCanMiddleware(array $middleware): bool
    {
        foreach ($middleware as $name) {
            if (is_string($name) && str_starts_with($name, 'can:')) {
                return true;
            }
        }

        return false;
    }
}
