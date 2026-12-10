<?php

namespace App\Providers;

use App\Http\Controllers\SearchController;
use App\Models\Campaign;
use App\Models\User;
use App\Policies\CampaignPolicy;
use App\Support\DestructiveCommandGuard;
use App\Support\ErrorPages;
use App\Support\KycReview;
use Illuminate\Auth\Access\Response;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Inertia\ExceptionResponse;
use Inertia\Inertia;

class AppServiceProvider extends ServiceProvider
{
    /** Pledge gate refusals for a particular campaign (PB-31). */
    public const PLEDGE_CLOSED = 'This campaign is not open for pledges.';

    public const PLEDGE_SHARIAH_ONLY = 'Shariah mode is on, so you can only pledge to Murabahah and Mudarabah campaigns.';

    /** ACCOUNTS-1: an Individual can't invest in their own financing request. */
    public const PLEDGE_OWN_REQUEST = 'This is your own financing request, so you can’t invest in it.';

    /** ACCOUNTS-1: overdue payments on your own financing block new pledges, never repayments. */
    public const PLEDGE_OVERDUE = 'You have an overdue payment on your own financing, so you can’t make a new investment until it is paid. Paying it is never blocked.';

    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * PB-44: serve the built assets (`npm run build`), with the CSP on, even while the Vite dev
     * server runs (USE_BUILT_ASSETS=true with `composer run dev`, for UAT and the viva demo).
     * Laravel decides "dev server or built assets" by whether its hot file exists; this points it
     * at one that never does, so the dev server's public/hot is ignored.
     */
    public static function useBuiltAssets(): void
    {
        Vite::useHotFile(storage_path('framework/vite-dev-server-not-used'));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The error pages (403, 404, 419, 500, 503) in the design system (ErrorPages).
        Inertia::handleExceptionsUsing(fn (ExceptionResponse $error) => ErrorPages::respond($error));

        // PB-65 (the 5 Dec 2026 incident): never wipe or reseed a database that isn't a testing
        // database by mistake (DestructiveCommandGuard).
        if ($this->app->runningInConsole()) {
            $connection = config('database.default');
            DestructiveCommandGuard::apply($this->app->environment(), config("database.connections.{$connection}.database"), $_SERVER['argv'] ?? []);
        }

        // PB-44: served over HTTPS (APP_URL https://…), every link and redirect the app writes is
        // https too, even behind a proxy that speaks plain HTTP to PHP.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        if (config('app.use_built_assets')) {
            self::useBuiltAssets();
        }

        // PB-65: Download my data, at most 3 an hour per user: the file holds the user's whole
        // record, decrypted ID number included.
        RateLimiter::for('data-export', fn (Request $request) => Limit::perHour(3)->by('data-export:'.$request->user()?->id));
        // PB-69: files from the upload slots, sent the moment they are chosen. Room for a few
        // retries in every slot of the longest form, not for filling the disk.
        RateLimiter::for('uploads', fn (Request $request) => Limit::perMinute(30)->by('uploads:'.$request->user()?->id));
        // PB-71: the global search, typed a letter at a time. 60 a minute is far above normal
        // typing (the palette waits 200 ms between letters and cancels what it no longer needs);
        // past it the palette and the search page say "Slow down" quietly, not with an error page.
        RateLimiter::for('search', fn (Request $request) => Limit::perMinute(60)->by('search:'.$request->user()?->id)
            ->response(SearchController::throttled(...)));

        // One password policy for registration, reset and change password. Each form uses
        // Password::defaults(), so the rule can never drift between them.
        // uncompromised() is left out on purpose: it calls the external Have I Been Pwned API,
        // which would make validation (and CI) depend on a third-party service being up.
        Password::defaults(fn () => Password::min(8)
            ->mixedCase()
            ->numbers()
            ->symbols());

        $this->definePledgeGate();

        // PB-18: only a verified account can move simulated money (top up, withdraw, pledge).
        Gate::define('move-money', fn (User $user): Response => $user->status === 'verified'
            ? Response::allow()
            : Response::deny('Your account must be verified before you can top up, withdraw or pledge.'));

        // `composer dev` (php artisan dev) also runs the scheduler, so funding deadlines are
        // settled automatically while the app runs locally (PB-20).
        // PB-24: and the Flask risk service, so submitted requests are scored without a second
        // terminal. Its script explains what to do if the Python environment isn't set up.
        if ($this->app->runningInConsole() && $this->app->environment('local')) {
            DevCommands::artisan('schedule:work', 'scheduler');
            DevCommands::register(base_path('../risk-service/bin/serve'), 'risk');
        }
    }

    /**
     * Who may pledge to a campaign (PB-10). The pledge route itself is PB-19, which attaches
     * this with ->can('pledge', 'campaign'); the marketplace and campaign page already use it to
     * show whether pledging is unlocked. Each refusal says what is missing.
     *
     * Without a campaign it answers "may this investor pledge at all?". With one it also checks
     * that campaign (PB-31): it must be open, and a Shariah mode investor can only pledge to a
     * Murabahah or Mudarabah, so hiding a card is never the only protection.
     */
    private function definePledgeGate(): void
    {
        Gate::define('pledge', function (User $user, ?Campaign $campaign = null): Response {
            // ACCOUNTS-1: a capability, not a role. The investing routes check it too.
            if (! $user->canInvest()) {
                return Response::deny('Switch investing on with Start investing before you pledge.');
            }

            if ($user->investorProfile?->risk_acknowledged_at === null) {
                return Response::deny('Accept the risk acknowledgement before you pledge.');
            }

            if ($user->status !== 'verified') {
                return Response::deny('Your account must be verified before you can pledge.');
            }

            // PB-69: an older account adds its date of birth first; under 18 can't pledge at all.
            if ($user->isAgeRestricted()) {
                return Response::deny(CampaignPolicy::AGE_RESTRICTED);
            }
            if ($user->needsDateOfBirth()) {
                return Response::deny('Add your date of birth before you pledge. We now ask every account for it.', CampaignPolicy::NEEDS_DATE_OF_BIRTH);
            }

            // PB-62: an overdue KYC review blocks new investments only. Existing pledges, payouts
            // and the wallet are untouched (the move-money gate doesn't look at the review).
            if (KycReview::blocksNewExposure($user)) {
                return Response::deny(KycReview::OVERDUE_MESSAGE_PLEDGE, CampaignPolicy::NEEDS_KYC);
            }

            // ACCOUNTS-1: an account that also borrows can't take on new investments while any
            // instalment of its own financing is overdue. Repayments never go through this gate,
            // so they are never blocked.
            if ($user->hasOverdueInstalments()) {
                return Response::deny(self::PLEDGE_OVERDUE);
            }

            // ACCOUNTS-1: never into your own financing request. The marketplace already leaves
            // it out (Campaign::visibleTo); this refuses a pledge sent some other way.
            if ($campaign !== null && $campaign->borrower_id === $user->id) {
                return Response::deny(self::PLEDGE_OWN_REQUEST);
            }

            if ($campaign !== null && ! $campaign->isListed()) {
                return Response::deny(self::PLEDGE_CLOSED);
            }

            if ($campaign !== null && $user->shariahMode() && ! $campaign->isShariah()) {
                return Response::deny(self::PLEDGE_SHARIAH_ONLY);
            }

            return Response::allow();
        });
    }
}
