<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\LegalAcceptance;
use App\Models\User;
use App\Support\AccountType;
use App\Support\Age;
use App\Support\IntendedUrl;
use App\Support\LandingMode;
use App\Support\Legal\LegalAcceptances;
use App\Support\Legal\LegalDocuments;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class RegisterController extends Controller
{
    /**
     * What each account type can do, on the form's cards.
     */
    private const DESCRIPTIONS = [
        AccountType::INDIVIDUAL => 'For a person. Invest in campaigns, apply for personal financing, or both.',
        AccountType::SME => 'For a registered business. Raise financing for the business. SMEs can only borrow.',
    ];

    private const ICONS = [AccountType::INDIVIDUAL => 'user', AccountType::SME => 'storefront'];

    /**
     * Show the registration form (ACCOUNTS-1: Individual or SME). The landing page links here
     * (PB-64): "Start investing" with `?type=individual`, which pre-selects Individual;
     * "Apply for financing" with `?intent=financing`, which pre-selects nothing and explains the
     * choice. Links from before account types still work: `?role=investor` pre-selects
     * Individual. `admin` can never be chosen. The mode the visitor picked on the landing page is
     * copied into the session here, so the account starts in it (PB-65).
     */
    public function create(Request $request): Response
    {
        LandingMode::carry($request);

        $type = $request->query('type') ?? ($request->query('role') === 'investor' ? AccountType::INDIVIDUAL : null);
        $intent = $request->query('intent') === User::INTENT_FINANCING ? User::INTENT_FINANCING : null;

        return Inertia::render('Auth/Register', [
            'accountTypes' => array_map(fn (string $type) => [
                'value' => $type,
                'label' => AccountType::label($type),
                'description' => self::DESCRIPTIONS[$type],
                'icon' => self::ICONS[$type],
            ], AccountType::SELF_REGISTER),
            'initialType' => $intent === null && in_array($type, AccountType::SELF_REGISTER, true) ? $type : null,
            'intent' => $intent,
            // PB-65: the documents agreed to by ticking the consent box, linked beside it.
            // PB-69: the date picker's upper bound (18 years ago today, in Malé). The server checks
            // it again; this only stops the picker offering dates that would be refused.
            'latestBirthDate' => Age::latestAdultBirthDate(),
            'legal' => array_values(array_filter(LegalDocuments::links(), fn (array $link) => in_array($link['slug'], LegalDocuments::AT_REGISTRATION, true))),
        ]);
    }

    /**
     * Create the account, sign the user in and send them to their portal (or the page they were
     * trying to open, if it is theirs to open: IntendedUrl). By the time this
     * runs, RegisterRequest has already validated every field.
     */
    public function store(RegisterRequest $request): SymfonyResponse
    {
        // Only name, email and password are mass-assignable. The account type is set explicitly
        // from the validated choice, and status is left to its default ('pending_verification').
        $user = new User($request->safe()->only(['name', 'email', 'password']));
        $user->account_type = $request->validated('account_type');
        // PB-69: not mass-assignable; carried into KYC, so it is never asked twice.
        $user->date_of_birth = $request->validated('date_of_birth');
        if ($user->isSme()) {
            // An SME is a borrowing account from sign-up; verification gates submitting a request.
            $user->enableBorrowing();
        } elseif ($request->validated('intent') === User::INTENT_FINANCING) {
            $user->signup_intent = User::INTENT_FINANCING;
        }
        // PB-65: the account starts in the mode chosen on the landing page (the cookie, or the copy
        // made when this form opened). This is the only time anything but the toggle sets it.
        LandingMode::carry($request);
        $user->shariah_mode = LandingMode::prefersShariah($request);
        DB::transaction(function () use ($user, $request) {
            $user->save();
            // PB-65: the versions agreed to, when, and from which IP address (proof of consent).
            LegalAcceptances::record($user, LegalDocuments::AT_REGISTRATION, LegalAcceptance::SOURCE_REGISTRATION, $request->ip());
        });

        LandingMode::forget($request);

        event(new Registered($user));

        Auth::login($user);
        // A fresh session id on sign-in prevents session fixation.
        $request->session()->regenerate();

        // The page they were trying to open, if the new account may open it; else the portal.
        $request->session()->flash('status', 'Your account has been created.');

        return IntendedUrl::redirect($request, $user);
    }
}
