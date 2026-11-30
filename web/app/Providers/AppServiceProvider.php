<?php

namespace App\Providers;

use App\Models\Campaign;
use App\Models\Role;
use App\Models\User;
use App\Policies\CampaignPolicy;
use App\Support\KycReview;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\DevCommands;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /** Pledge gate refusals for a particular campaign (PB-31). */
    public const PLEDGE_CLOSED = 'This campaign is not open for pledges.';

    public const PLEDGE_SHARIAH_ONLY = 'Shariah-only mode is on, so you can only pledge to Murabahah and Mudarabah campaigns.';

    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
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
     * that campaign (PB-31): it must be open, and a Shariah-only investor can only pledge to a
     * Murabahah or Mudarabah, so hiding a card is never the only protection.
     */
    private function definePledgeGate(): void
    {
        Gate::define('pledge', function (User $user, ?Campaign $campaign = null): Response {
            if (! $user->hasRole(Role::INVESTOR)) {
                return Response::deny('Only investors can pledge.');
            }

            if ($user->investorProfile?->risk_acknowledged_at === null) {
                return Response::deny('Accept the risk acknowledgement before you pledge.');
            }

            if ($user->status !== 'verified') {
                return Response::deny('Your account must be verified before you can pledge.');
            }

            // PB-62: an overdue KYC review blocks new investments only. Existing pledges, payouts
            // and the wallet are untouched (the move-money gate doesn't look at the review).
            if (KycReview::blocksNewExposure($user)) {
                return Response::deny(KycReview::OVERDUE_MESSAGE_PLEDGE, CampaignPolicy::NEEDS_KYC);
            }

            if ($campaign !== null && ! $campaign->isListed()) {
                return Response::deny(self::PLEDGE_CLOSED);
            }

            if ($campaign !== null && $user->investorProfile->shariah_only && ! $campaign->isShariah()) {
                return Response::deny(self::PLEDGE_SHARIAH_ONLY);
            }

            return Response::allow();
        });
    }
}
