<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\User;
use App\Support\Dashboard\BorrowerDashboard;
use App\Support\Dashboard\InvestorDashboard;
use App\Support\OnboardingSteps;
use App\Support\VerificationChecklist;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The home page of each role's portal: the onboarding steps until the account is verified
 * (PB-09 to PB-11, PB-53), then the dashboard (PB-37 investor, PB-38 borrower). The dashboard
 * data is only worked out for a verified account; the page shows the steps otherwise.
 */
class PortalController extends Controller
{
    public function borrower(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Borrower/Portal', [
            'onboarding' => self::onboarding($user),
            'dashboard' => $user->status === 'verified' ? BorrowerDashboard::for($user) : null,
        ]);
    }

    public function investor(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Investor/Portal', [
            'onboarding' => self::onboarding($user),
            'dashboard' => $user->status === 'verified' ? InvestorDashboard::for($user) : null,
        ]);
    }

    public function admin(): Response
    {
        $readyForReview = User::awaitingVerification()
            ->get()
            ->filter(fn (User $user) => VerificationChecklist::for($user)->isReadyForReview())
            ->count();

        return Inertia::render('Admin/Portal', [
            'readyForReview' => $readyForReview,
            'campaignsToReview' => Campaign::where('status', Campaign::STATUS_SUBMITTED)->count(),
        ]);
    }

    /**
     * The wizard's steps for the portal's stepper and the "continue" link (PB-53).
     *
     * @return array{steps: list<array<string, mixed>>, continueUrl: string}
     */
    private static function onboarding(User $user): array
    {
        $steps = OnboardingSteps::for($user);

        return ['steps' => $steps->toArray(), 'continueUrl' => $steps->url($steps->current())];
    }
}
