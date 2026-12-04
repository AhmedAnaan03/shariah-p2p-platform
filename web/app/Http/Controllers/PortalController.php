<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\User;
use App\Support\AccountType;
use App\Support\CashFlow\CashFlowCalendar;
use App\Support\Dashboard\BorrowerDashboard;
use App\Support\Dashboard\InvestorDashboard;
use App\Support\OnboardingSteps;
use App\Support\SideStart;
use App\Support\VerificationChecklist;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The home page of each portal: the onboarding steps until the account is verified (PB-09 to
 * PB-11, PB-53), then the dashboard (PB-38 SME; ACCOUNTS-1 Individual). The dashboard data is
 * only worked out for a verified account; the page shows the steps otherwise.
 */
class PortalController extends Controller
{
    /**
     * ACCOUNTS-1: an Individual's home. Each side has its section once it is switched on (the
     * dashboards PB-37 and PB-38 built, which never check an account type); a side that is off
     * offers "Start investing" or "Apply for financing" instead. The upcoming cash flow covers
     * both directions.
     *
     * An Individual who signed up from the landing page's "Apply for financing" is taken to
     * that step the first time they come here after verification.
     */
    public function individual(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        $verified = $user->status === 'verified';

        if ($verified && $user->signup_intent === User::INTENT_FINANCING) {
            $user->signup_intent = null;
            $user->save();
            if (! $user->canBorrow() && SideStart::notice($user, AccountType::BORROW) === null) {
                return to_route('individual.apply-for-financing');
            }
        }

        return Inertia::render('Individual/Portal', [
            'onboarding' => self::onboarding($user),
            'investing' => $verified && $user->canInvest() ? InvestorDashboard::for($user) : null,
            'borrowing' => $verified && $user->canBorrow() ? BorrowerDashboard::for($user) : null,
            'start' => [
                AccountType::INVEST => $user->canInvest() ? null : SideStart::props($user, AccountType::INVEST),
                AccountType::BORROW => $user->canBorrow() ? null : SideStart::props($user, AccountType::BORROW),
            ],
            'cashFlow' => $verified ? CashFlowCalendar::upcoming($user) : [],
        ]);
    }

    public function borrower(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Borrower/Portal', [
            'onboarding' => self::onboarding($user),
            'dashboard' => $user->status === 'verified' ? BorrowerDashboard::for($user) : null,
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
