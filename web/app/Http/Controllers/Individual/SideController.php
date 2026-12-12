<?php

namespace App\Http\Controllers\Individual;

use App\Http\Controllers\Controller;
use App\Http\Requests\Individual\FinancingApplicationRequest;
use App\Http\Requests\Individual\StartInvestingRequest;
use App\Http\Requests\Kyc\StoreKycDocumentRequest;
use App\Models\AuditLog;
use App\Models\CampaignFinancials;
use App\Models\KycDocument;
use App\Models\LegalAcceptance;
use App\Models\User;
use App\Services\KycUpdateService;
use App\Support\AccountType;
use App\Support\DocumentSlots;
use App\Support\InvestorDisclosure;
use App\Support\Legal\LegalAcceptances;
use App\Support\Legal\LegalDocuments;
use App\Support\RiskAcknowledgement;
use App\Support\SideStart;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * ACCOUNTS-1: an Individual switching a side of their account on, after their identity is
 * verified.
 *
 * - Start investing: the risk acknowledgement (PB-10) and the Shariah mode choice (PB-31).
 *   Investing switches on at once: it is self-declared suitability, and nobody else's money is
 *   at stake.
 * - Apply for financing: the financial profile (PB-58) and salary slips, sent to an administrator
 *   as a financing application (KycUpdateService::applyForFinancing). Borrowing switches on when
 *   it is approved, because the finances feed the risk score and the credit decision.
 *
 * Both pages show the "Finish account setup first" screen until the account is verified, and go
 * straight to the side's pages once it is on.
 */
class SideController extends Controller
{
    public function startInvesting(Request $request): Response|RedirectResponse
    {
        $user = self::user($request);
        if ($user->canInvest()) {
            return to_route('investor.campaigns.index');
        }
        if (SideStart::notice($user, AccountType::INVEST) !== null) {
            return Inertia::render('Individual/SideLocked', SideStart::props($user, AccountType::INVEST, screen: true));
        }

        return Inertia::render('Individual/StartInvesting', [
            'acknowledgement' => RiskAcknowledgement::toArray(),
            // PB-65: the account's own mode, for the line saying what the marketplace will show.
            'shariahMode' => $user->shariahMode(),
            'submitUrl' => route('individual.start-investing.store'),
            'riskDisclosure' => LegalDocuments::meta(LegalDocuments::RISK),
        ]);
    }

    public function storeInvesting(StartInvestingRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request) {
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            if ($user->canInvest()) {
                return; // a second submit: investing is on already
            }

            $profile = $user->investorProfile()->firstOrNew();
            // Not mass-assignable: set in code, never from the request. Accepting again keeps
            // the first date, when the Individual first agreed.
            $profile->risk_acknowledged_at ??= now();
            $profile->save();

            $user->enableInvesting();
            $user->save();

            AuditLog::record('investor.risk_acknowledged', $profile, ['text_version' => RiskAcknowledgement::VERSION]);
            AuditLog::record('account.investing_enabled', $user, ['shariah_mode' => $user->shariah_mode]);
            // PB-65: the Risk Disclosure version accepted with the acknowledgement.
            LegalAcceptances::record($user, [LegalDocuments::RISK], LegalAcceptance::SOURCE_START_INVESTING, $request->ip());
        });

        return to_route('investor.campaigns.index')->with('status', 'Investing is switched on. You can invest in any open campaign from your wallet.');
    }

    public function applyForFinancing(Request $request): Response|RedirectResponse
    {
        $user = self::user($request);
        if ($user->canBorrow()) {
            return to_route('borrower.campaigns.index');
        }
        if (SideStart::notice($user, AccountType::BORROW) !== null) {
            return Inertia::render('Individual/SideLocked', SideStart::props($user, AccountType::BORROW, screen: true));
        }
        $profile = $user->borrowerProfile;

        return Inertia::render('Individual/ApplyForFinancing', [
            // Pre-filled from a profile kept from before account types, if any.
            'finances' => array_map(fn ($value) => $value === null ? '' : (string) $value, $profile->financialProfile()),
            'salarySlip' => DocumentSlots::slot(AccountType::INDIVIDUAL, KycDocument::TYPE_SALARY_SLIP),
            // PB-69: required with the application, checked automatically against it.
            'creditReport' => DocumentSlots::slot(AccountType::INDIVIDUAL, KycDocument::TYPE_CREDIT_REPORT),
            'housing' => array_map(fn ($value, $label) => ['value' => $value, 'label' => $label], array_keys(CampaignFinancials::HOUSING), CampaignFinancials::HOUSING),
            'employmentYears' => array_map(
                fn (int $years) => ['value' => (string) $years, 'label' => CampaignFinancials::employmentLabel($years)],
                range(0, CampaignFinancials::MAX_EMPLOYMENT_YEARS),
            ),
            'maxCount' => CampaignFinancials::MAX_COUNT,
            // PB-17: what investors will see on the campaign page, and what they never see.
            'investorDisclosure' => InvestorDisclosure::forBorrower(false),
            'submitUrl' => route('individual.apply-for-financing.store'),
            'maxBytes' => KycDocument::MAX_KILOBYTES * 1024,
            'tooLargeMessage' => StoreKycDocumentRequest::TOO_LARGE,
        ]);
    }

    public function storeFinancing(FinancingApplicationRequest $request, KycUpdateService $kyc): RedirectResponse
    {
        // PB-69: only the files in the slots when the form was sent count; the credit report's
        // checks start now, on that file.
        $kyc->applyForFinancing(
            self::user($request),
            $request->financialData(),
            $request->stagedFile('salary_slip', KycDocument::TYPE_SALARY_SLIP),
            $request->stagedFile('credit_report', KycDocument::TYPE_CREDIT_REPORT),
        );

        return to_route('individual.portal')->with('status', 'Thank you. Your financing application has been sent to an administrator, who usually checks it within two working days. We will let you know when borrowing is switched on.');
    }

    /**
     * The signed-in user with no relations cached (the shared props may have loaded them).
     */
    private static function user(Request $request): User
    {
        return $request->user()->unsetRelations();
    }
}
