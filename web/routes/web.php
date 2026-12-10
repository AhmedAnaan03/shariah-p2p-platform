<?php

use App\Http\Controllers\Account\DataExportController;
use App\Http\Controllers\Account\DateOfBirthController;
use App\Http\Controllers\Account\NotificationController;
use App\Http\Controllers\Account\OtherDevicesController;
use App\Http\Controllers\Account\SettingsController;
use App\Http\Controllers\Account\ShariahModeController;
use App\Http\Controllers\Account\ThemePreferenceController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BusinessReportController as AdminBusinessReportController;
use App\Http\Controllers\Admin\CampaignController as AdminCampaignController;
use App\Http\Controllers\Admin\CreditReportCheckController;
use App\Http\Controllers\Admin\KycUpdateController;
use App\Http\Controllers\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Admin\RiskNoteController;
use App\Http\Controllers\Admin\ShariahRuleController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Admin\VerificationController;
use App\Http\Controllers\Auth\ChangePasswordController;
use App\Http\Controllers\Auth\ConfirmPasswordController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\Borrower\BusinessReportController as BorrowerBusinessReportController;
use App\Http\Controllers\Borrower\CampaignController as BorrowerCampaignController;
use App\Http\Controllers\Borrower\RepaymentController;
use App\Http\Controllers\CashFlowController;
use App\Http\Controllers\Individual\HistoryController;
use App\Http\Controllers\Individual\SideController;
use App\Http\Controllers\Investor\CampaignController as InvestorCampaignController;
use App\Http\Controllers\Investor\InvestmentController;
use App\Http\Controllers\Investor\PledgeController;
use App\Http\Controllers\KycController;
use App\Http\Controllers\KycDocumentController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\Legal\AcceptUpdatesController;
use App\Http\Controllers\Legal\LegalDocumentController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\StagedUploadController;
use App\Http\Controllers\Wallet\WalletController;
use App\Support\AccountType;
use App\Support\OnboardingSteps;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// The public landing page (PB-64): guests and signed-in users alike.
Route::get('/', LandingController::class)->name('home');

// PB-65: the legal documents, public, the version in force.
Route::get('/terms', [LegalDocumentController::class, 'terms'])->name('legal.terms');
Route::get('/privacy', [LegalDocumentController::class, 'privacy'])->name('legal.privacy');
Route::get('/risk-disclosure', [LegalDocumentController::class, 'risk'])->name('legal.risk');

/*
| Guest-only pages. 'guest' sends a signed-in user to their own portal instead.
*/
Route::middleware('guest')->group(function () {
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store']);

    Route::get('/login', [SessionController::class, 'create'])->name('login');
    // Rate limiting for sign-in lives in LoginRequest (per email + IP).
    Route::post('/login', [SessionController::class, 'store']);

    Route::get('/forgot-password', [ForgotPasswordController::class, 'create'])->name('password.request');
    // At most 6 reset requests a minute from one client, so the form can't be used to flood
    // inboxes. (The broker also allows only one email per account per minute.)
    Route::post('/forgot-password', [ForgotPasswordController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('password.email');

    // 'password.reset' is the name Laravel's ResetPassword email uses to build its link.
    Route::get('/reset-password/{token}', [ResetPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [ResetPasswordController::class, 'store'])->name('password.store');
});

/*
| Any signed-in user, whatever their account type.
*/
Route::middleware('auth')->group(function () {
    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');

    // PB-65: Change password lives in Settings, Security now; the old address opens it there.
    Route::get('/account/password', fn () => redirect(route(request()->user()->portalPrefix().'.settings').'#security'))->name('password.edit');
    Route::put('/account/password', [ChangePasswordController::class, 'update'])->name('password.update');

    // PB-65: the Settings page's saves. No user id in any URL: always the signed-in user's own.
    Route::patch('/account/phone', [SettingsController::class, 'phone'])->name('account.phone');
    // PB-69: an account made before date of birth was asked at registration adds it here, once.
    Route::get('/account/date-of-birth', [DateOfBirthController::class, 'show'])->name('account.date-of-birth');
    Route::post('/account/date-of-birth', [DateOfBirthController::class, 'store'])->name('account.date-of-birth.store');
    Route::patch('/account/appearance', [SettingsController::class, 'appearance'])->name('account.appearance');
    Route::patch('/account/notifications', [SettingsController::class, 'notifications'])->name('account.notifications');
    Route::delete('/account/other-devices', OtherDevicesController::class)->name('account.other-devices');
    // The Shariah mode toggle (top bar and Settings): the only way the mode changes after sign-up.
    Route::patch('/account/shariah-mode', ShariahModeController::class)->name('account.shariah-mode');
    // Download my data: the password first (within the last 5 minutes), and at most 3 an hour.
    Route::get('/account/data-export', DataExportController::class)
        ->middleware(['password.confirm:password.confirm,300', 'throttle:data-export'])
        ->name('account.data-export');

    // PB-65: "We've updated our documents", where RequireCurrentLegalAcceptance sends a user who
    // accepted an earlier version of a legal document than the one in force.
    Route::get('/legal/accept', [AcceptUpdatesController::class, 'show'])->name('legal.accept');
    Route::post('/legal/accept', [AcceptUpdatesController::class, 'store'])->name('legal.accept.store');

    // PB-65: the notifications bell: open one (marks it read) or mark all as read.
    Route::get('/notifications/{id}', [NotificationController::class, 'open'])->name('notifications.open');

    // PB-71: the global search, scoped to the signed-in user (SearchController). The palette's
    // suggestions are a POST so the text stays out of URLs and logs; both share one rate limit.
    Route::get('/search', [SearchController::class, 'show'])->middleware('throttle:search')->name('search');
    Route::post('/search/suggestions', [SearchController::class, 'suggestions'])->middleware('throttle:search')->name('search.suggestions');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');

    // Laravel's "confirm your password" step (password.confirm sends the user here).
    Route::get('/confirm-password', [ConfirmPasswordController::class, 'show'])->name('password.confirm');
    Route::post('/confirm-password', [ConfirmPasswordController::class, 'store'])->middleware('throttle:6,1');

    // The sidebar's light / dark / system toggle (PB-55). No user id in the URL: it always
    // changes the signed-in user's own setting.
    Route::patch('/account/theme', ThemePreferenceController::class)->name('account.theme');

    // Opens one KYC file. Shared by the owner and admins, so it sits outside the portal groups;
    // KycDocumentPolicy lets only those two through and answers 404 to everyone else.
    Route::get('/documents/{document}', [KycDocumentController::class, 'show'])->name('documents.show');

    // PB-69: every upload slot sends its file here the moment it is chosen (FileDropzone); it
    // waits until its form is sent. Only its owner can open or remove it (404 to anyone else).
    Route::post('/uploads', [StagedUploadController::class, 'store'])->middleware('throttle:uploads')->name('uploads.store');
    Route::get('/uploads/{upload}', [StagedUploadController::class, 'show'])->name('uploads.show');
    Route::delete('/uploads/{upload}', [StagedUploadController::class, 'destroy'])->name('uploads.destroy');
});

/*
| The onboarding wizard (PB-53), registered inside the Individual and the SME portal groups below
| so it inherits their account gate. One controller; the account type picks the steps. The old
| profile and documents pages now open the matching step, so earlier links still work.
*/
// A closure, not a named function: tests boot the app many times and would redeclare it.
$onboardingRoutes = function (string $accountType): void {
    $portal = AccountType::portal($accountType);
    Route::get('/onboarding', [OnboardingController::class, 'start'])->name('onboarding');
    Route::get('/onboarding/{step}', [OnboardingController::class, 'show'])
        ->whereIn('step', OnboardingSteps::stepsFor($accountType))
        ->name('onboarding.show');
    Route::put('/onboarding/profile', [OnboardingController::class, 'saveProfile'])->name('onboarding.profile');
    Route::put('/onboarding/address', [OnboardingController::class, 'saveAddress'])->name('onboarding.address');
    Route::post('/onboarding/documents', [OnboardingController::class, 'uploadDocument'])->name('onboarding.documents.upload');
    // PB-69: Remove on a document not yet sent for verification.
    Route::delete('/onboarding/documents/{document}', [OnboardingController::class, 'removeDocument'])->name('onboarding.documents.remove');
    Route::put('/onboarding/documents', [OnboardingController::class, 'saveDocuments'])->name('onboarding.documents.save');
    Route::post('/onboarding/submit', [OnboardingController::class, 'submit'])->name('onboarding.submit');

    Route::get('/profile', fn () => to_route("{$portal}.onboarding.show", OnboardingSteps::PROFILE))->name('profile.edit');
    Route::get('/documents', fn () => to_route("{$portal}.onboarding.show", OnboardingSteps::DOCUMENTS))->name('documents.index');
};

/*
| Update KYC (PB-62): what account setup becomes once the account is verified. Registered inside
| the Individual and SME groups, so it inherits their account gate; always the signed-in user's
| own details. A change waits for an administrator; the verified details stay in force until then.
*/
$kycRoutes = function (): void {
    Route::get('/kyc', [KycController::class, 'show'])->name('kyc.show');
    Route::post('/kyc/confirm', [KycController::class, 'confirm'])->name('kyc.confirm');
    Route::post('/kyc/documents', [KycController::class, 'uploadDocument'])->name('kyc.documents.upload');
    // PB-69: Remove on a new file waiting in the KYC update, before it is decided.
    Route::delete('/kyc/documents/{document}', [KycController::class, 'removeDocument'])->name('kyc.documents.remove');
    Route::get('/kyc/{section}', [KycController::class, 'edit'])->whereIn('section', KycController::SECTIONS)->name('kyc.edit');
    Route::put('/kyc/{section}', [KycController::class, 'update'])->whereIn('section', KycController::SECTIONS)->name('kyc.update');
};

/*
| The simulated wallet (PB-18), one per user, registered inside the Individual and SME groups. No
| user id in the URLs: it is always the signed-in user's own wallet.
*/
$walletRoutes = function (): void {
    Route::get('/wallet', [WalletController::class, 'show'])->name('wallet.show');
    Route::post('/wallet/top-up', [WalletController::class, 'topUp'])->name('wallet.top-up');
    Route::post('/wallet/withdraw', [WalletController::class, 'withdraw'])->name('wallet.withdraw');
};

/*
| ACCOUNTS-1: one portal per account type, and capabilities for what a user may do.
|
| - The account type ('account:' middleware) decides the portal: its shell, rail and dashboard.
|   /individual is an Individual's own pages; /borrower is the SME portal. Someone opening another
|   portal's home, wallet, cash flow, account setup or Update KYC is sent to the same page in their
|   own portal; anything else is 403.
| - Capabilities ('capability:' middleware) decide the rest: the financing pages need borrowing
|   switched on, the investing pages investing. An Individual without that side sees a "Start
|   investing" or "Apply for financing" screen instead; an SME or an administrator gets 403.
*/
Route::middleware(['auth', 'account:'.AccountType::INDIVIDUAL])->prefix('individual')->name('individual.')->group(function () use ($onboardingRoutes, $walletRoutes, $kycRoutes) {
    Route::get('/', [PortalController::class, 'individual'])->name('portal');
    Route::get('/settings', [SettingsController::class, 'show'])->name('settings');

    $walletRoutes();

    $onboardingRoutes(AccountType::INDIVIDUAL);

    $kycRoutes();

    // Both directions, the Individual's financing and their investments, in one calendar (PB-63).
    Route::get('/cash-flow', [CashFlowController::class, 'show'])->name('cash-flow');

    // ACCOUNTS-2: the Individual's own history across both sides, paginated, with ListFilters.
    Route::get('/history', [HistoryController::class, 'index'])->name('history');

    // Switching a side on. Investing takes effect at once; borrowing when an administrator
    // approves the financing application.
    Route::get('/start-investing', [SideController::class, 'startInvesting'])->name('start-investing');
    Route::post('/start-investing', [SideController::class, 'storeInvesting'])->name('start-investing.store');
    Route::get('/apply-for-financing', [SideController::class, 'applyForFinancing'])->name('apply-for-financing');
    Route::post('/apply-for-financing', [SideController::class, 'storeFinancing'])->name('apply-for-financing.store');
});

Route::middleware('auth')->prefix('borrower')->name('borrower.')->group(function () use ($onboardingRoutes, $walletRoutes, $kycRoutes) {
    // The SME portal: an SME's own pages.
    Route::middleware('account:'.AccountType::SME)->group(function () use ($onboardingRoutes, $walletRoutes, $kycRoutes) {
        Route::get('/', [PortalController::class, 'borrower'])->name('portal');
        Route::get('/settings', [SettingsController::class, 'show'])->name('settings');

        $walletRoutes();

        $onboardingRoutes(AccountType::SME);

        $kycRoutes();

        // The financial profile and business figures are the SME's own onboarding step (PB-58, PB-62).
        Route::put('/onboarding/finances', [OnboardingController::class, 'saveFinances'])->name('onboarding.finances');

        // PB-63: money in and out by day, actual from the ledger and expected from the schedules.
        Route::get('/cash-flow', [CashFlowController::class, 'show'])->name('cash-flow');
    });

    // The financing pages, for an SME and an Individual with borrowing on.
    Route::middleware(['account:'.AccountType::INDIVIDUAL.','.AccountType::SME, 'capability:'.AccountType::BORROW])->group(function () {
        // Financing requests (PB-13, PB-14). Only a verified account can submit (CampaignPolicy),
        // and each borrower sees only their own requests.
        Route::get('/campaigns', [BorrowerCampaignController::class, 'index'])->name('campaigns.index');
        Route::get('/campaigns/create', [BorrowerCampaignController::class, 'create'])->name('campaigns.create');
        Route::post('/campaigns', [BorrowerCampaignController::class, 'store'])->name('campaigns.store');
        Route::get('/campaigns/{campaign}', [BorrowerCampaignController::class, 'show'])->name('campaigns.show');

        // PB-35: pay the next instalment, or everything left at once, from the wallet. Never
        // blocked by anything about the investing side (ACCOUNTS-1).
        Route::post('/campaigns/{campaign}/repayments', [RepaymentController::class, 'store'])->name('campaigns.repayments.store');
        Route::post('/campaigns/{campaign}/payoff', [RepaymentController::class, 'payOff'])->name('campaigns.payoff');

        // PB-29: a Mudarabah business reports a period.
        Route::get('/campaigns/{campaign}/reports/create', [BorrowerBusinessReportController::class, 'create'])->name('campaigns.reports.create');
        Route::post('/campaigns/{campaign}/reports', [BorrowerBusinessReportController::class, 'store'])->name('campaigns.reports.store');
    });
});

// The investing pages, for an Individual with investing on.
Route::middleware(['auth', 'account:'.AccountType::INDIVIDUAL, 'capability:'.AccountType::INVEST])->prefix('investor')->name('investor.')->group(function () {
    // The marketplace (PB-15, PB-16) and a campaign's page (PB-17). Both list only what the
    // investor may see: open campaigns, never their own requests, and only Shariah ones while
    // Shariah mode is on (PB-31).
    Route::get('/campaigns', [InvestorCampaignController::class, 'index'])->name('campaigns.index');
    Route::get('/campaigns/{campaign}', [InvestorCampaignController::class, 'show'])->whereNumber('campaign')->name('campaigns.show');
    // PB-19: pledge from the wallet into the campaign's escrow.
    Route::post('/campaigns/{campaign}/pledges', [PledgeController::class, 'store'])->whereNumber('campaign')
        ->middleware('can:pledge,campaign')->name('campaigns.pledges.store');

    // PB-37: the investor's own investments, one row per campaign they pledged to.
    Route::get('/investments', [InvestmentController::class, 'index'])->name('investments.index');
});

/*
| The investor portal's own pages before account types, now an Individual's: old links, emails
| and bookmarks land on the same page under /individual.
*/
Route::middleware('auth')->prefix('investor')->group(function () {
    Route::redirect('/', '/individual');
    Route::redirect('/wallet', '/individual/wallet');
    Route::redirect('/cash-flow', '/individual/cash-flow');
    Route::redirect('/kyc', '/individual/kyc');
    Route::redirect('/onboarding', '/individual/onboarding');
    // The risk step moved out of the wizard into "Start investing".
    Route::redirect('/onboarding/risk', '/individual/start-investing');
    Route::redirect('/onboarding/{step}', '/individual/onboarding/{step}')->name('legacy.investor.onboarding.show');
    Route::redirect('/kyc/{section}', '/individual/kyc/{section}')->name('legacy.investor.kyc.edit');
    Route::redirect('/profile', '/individual/onboarding/profile');
    Route::redirect('/documents', '/individual/onboarding/documents');
    Route::redirect('/acknowledgement', '/individual/start-investing');
});

Route::middleware(['auth', 'account:'.AccountType::ADMIN])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [PortalController::class, 'admin'])->name('portal');
    // PB-68: the header's search, now everyone's at /search (PB-71); old links still work.
    Route::get('/search', fn (Request $request) => redirect()->route('search', array_filter(['q' => $request->query('q')])))->name('search');
    Route::get('/settings', [SettingsController::class, 'show'])->name('settings');

    Route::get('/verifications', [VerificationController::class, 'index'])->name('verifications.index');
    Route::get('/verifications/{user}', [VerificationController::class, 'show'])->name('verifications.show');
    Route::post('/verifications/{user}/decision', [VerificationController::class, 'decide'])->name('verifications.decide');

    // PB-62: verified users' KYC updates, approved or rejected.
    Route::get('/kyc-updates', [KycUpdateController::class, 'index'])->name('kyc-updates.index');
    Route::get('/kyc-updates/{kycUpdate}', [KycUpdateController::class, 'show'])->name('kyc-updates.show');
    Route::post('/kyc-updates/{kycUpdate}/decision', [KycUpdateController::class, 'decide'])->name('kyc-updates.decide');
    // PB-69: run a credit report's automatic checks again.
    Route::post('/credit-report-checks/{check}/recheck', [CreditReportCheckController::class, 'recheck'])
        ->middleware('throttle:10,1')->name('credit-report-checks.recheck');

    // Campaign review (PB-15): approve, reject or suspend.
    Route::get('/campaigns', [AdminCampaignController::class, 'index'])->name('campaigns.index');
    Route::get('/campaigns/{campaign}', [AdminCampaignController::class, 'show'])->name('campaigns.show');
    Route::post('/campaigns/{campaign}/decision', [AdminCampaignController::class, 'decide'])->name('campaigns.decide');
    // PB-25: start a failed or missing risk score again.
    Route::post('/campaigns/{campaign}/rescore', [AdminCampaignController::class, 'rescore'])->name('campaigns.rescore');
    // PB-27: notes on the risk assessment, append-only.
    Route::post('/campaigns/{campaign}/risk-notes', [RiskNoteController::class, 'store'])->name('campaigns.risk-notes.store');

    // PB-29: Mudarabah business reports, approved (with the loss's cause) or rejected.
    Route::get('/reports', [AdminBusinessReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/{report}', [AdminBusinessReportController::class, 'show'])->name('reports.show');
    Route::post('/reports/{report}/decision', [AdminBusinessReportController::class, 'decide'])->name('reports.decide');

    // PB-40: payments needing attention (read-only), and the overview's summary as CSV.
    Route::get('/payments', [AdminPaymentController::class, 'index'])->name('payments.index');
    Route::get('/payments/export', [AdminPaymentController::class, 'export'])->name('payments.export');
    Route::get('/overview/export', [PortalController::class, 'adminExport'])->name('overview.export');

    // PB-43: every account; suspend (with a reason), reinstate, or close at the user's request.
    Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
    Route::get('/users/{user}', [AdminUserController::class, 'show'])->name('users.show');
    Route::post('/users/{user}/suspend', [AdminUserController::class, 'suspend'])->name('users.suspend');
    Route::post('/users/{user}/reinstate', [AdminUserController::class, 'reinstate'])->name('users.reinstate');
    Route::post('/users/{user}/close', [AdminUserController::class, 'close'])->name('users.close');

    // PB-41: the audit log, read-only: GET routes only (AuditLogViewerTest).
    Route::get('/audit-log', [AuditLogController::class, 'index'])->name('audit-log.index');
    Route::get('/audit-log/{auditLog}', [AuditLogController::class, 'show'])->name('audit-log.show');

    // PB-32: the Shariah rules (prohibited sectors, allowed contracts), saved as versions.
    Route::get('/shariah-rules', [ShariahRuleController::class, 'index'])->name('shariah-rules.index');
    Route::post('/shariah-rules', [ShariahRuleController::class, 'update'])->name('shariah-rules.update');
});

/*
| Design preview (PB-51): every shared component in every state, in both modes, for checking
| the UI and taking report screenshots. Registered on a developer's machine only, never in
| production or in tests (APP_ENV=testing), so it can't leak into the live app.
*/
if (app()->environment('local')) {
    Route::get('/dev/design', fn () => Inertia::render('Dev/Design'))->name('dev.design');
    // The error pages that can't be reached on purpose (an expired form, a server error,
    // maintenance), for the accessibility check: the real error, so the real handler draws it.
    Route::get('/dev/errors/{status}', fn (int $status) => abort($status))->whereIn('status', ['419', '500', '503'])->name('dev.errors');
}

/*
| An address that matches no route: answered here, inside the web middleware, so the 404 page
| knows who is signed in and shows the portal layout to them (ErrorPages).
*/
Route::fallback(fn () => abort(404));
