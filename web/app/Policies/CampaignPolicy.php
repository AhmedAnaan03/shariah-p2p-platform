<?php

namespace App\Policies;

use App\Models\Campaign;
use App\Models\User;
use App\Support\CreditReports;
use App\Support\KycReview;
use Illuminate\Auth\Access\Response;

/**
 * Who may create and see financing requests (PB-13). The financing routes are already behind
 * capability:borrow (ACCOUNTS-1); these rules add "verified" and "only your own".
 */
class CampaignPolicy
{
    public const NO_FINANCIAL_PROFILE = 'Complete your financial profile in account setup before you submit a financing request.';

    public const NOT_VERIFIED = 'Your account must be verified before you can submit a financing request.';

    public const NO_BUSINESS_FIGURES = 'Add your business’s figures, its number of employees and whether it is part of a franchise in Update KYC before you submit a financing request. An administrator checks them first.';

    /** PB-62: the response code for a refusal Update KYC can fix, so the page links there. */
    public const NEEDS_KYC = 'needs_kyc';

    /** PB-69: the response code for a missing date of birth, so the page links to the form. */
    public const NEEDS_DATE_OF_BIRTH = 'needs_date_of_birth';

    /** PB-69: the response code for a missing, waiting or stale credit report. */
    public const NEEDS_CREDIT_REPORT = 'needs_credit_report';

    public const ADD_DATE_OF_BIRTH = 'Add your date of birth before you submit a financing request. We now ask every account for it.';

    public const AGE_RESTRICTED = 'Your account is restricted because the date of birth on it is under 18. An administrator will contact you.';

    /** The response code browse() uses for a campaign hidden by Shariah mode (PB-31). */
    public const HIDDEN_BY_SHARIAH_ONLY = 'hidden_by_shariah_only';

    public const SHARIAH_ONLY_HIDDEN = 'That campaign uses a conventional contract, so it is hidden while Shariah mode is on. Turn Shariah mode off at the top of the page to see it.';

    public const SHARIAH_ONLY_PLEDGED = 'This campaign uses a conventional contract. You can still see it because you pledged to it, but it stays hidden from the marketplace while Shariah mode is on, and you can’t pledge to it again.';

    /**
     * Only a verified account with borrowing on may submit a request (PB-13 acceptance
     * criterion; a capability since ACCOUNTS-1).
     */
    public function create(User $user): Response
    {
        if (! $user->canBorrow()) {
            return Response::deny('Apply for financing first: borrowing isn’t switched on for your account.');
        }

        if ($user->status !== 'verified') {
            return Response::deny(self::NOT_VERIFIED);
        }

        // PB-69: an account from before date of birth was asked at registration adds it first;
        // one whose date shows them as under 18 can't submit at all.
        if ($user->isAgeRestricted()) {
            return Response::deny(self::AGE_RESTRICTED);
        }
        if ($user->needsDateOfBirth()) {
            return Response::deny(self::ADD_DATE_OF_BIRTH, self::NEEDS_DATE_OF_BIRTH);
        }

        // PB-58: every request carries a snapshot of the financial profile, so a borrower verified
        // before the profile existed must complete it first (which sends it for checking).
        if (! $user->borrowerProfile?->hasFinancialProfile()) {
            return Response::deny(self::NO_FINANCIAL_PROFILE, self::NEEDS_KYC);
        }

        // PB-62: an overdue periodic review blocks new financing only, never what exists.
        if (KycReview::blocksNewExposure($user)) {
            return Response::deny(KycReview::OVERDUE_MESSAGE_REQUEST, self::NEEDS_KYC);
        }

        // PB-62: an SME's health check runs on its verified business figures. PB-67: so does its
        // business risk grade, with the number of employees and the franchise answer, which an
        // SME registered before PB-67 hasn't given yet.
        if (! $user->borrowerProfile->hasBusinessFigures()) {
            return Response::deny(self::NO_BUSINESS_FIGURES, self::NEEDS_KYC);
        }

        // PB-69: a request uses the credit report on the profile, if it was generated within
        // 90 days of submission.
        $report = CreditReports::forRequest($user);

        return match ($report['state']) {
            CreditReports::MISSING => Response::deny(CreditReports::UPLOAD_REQUIRED, self::NEEDS_CREDIT_REPORT),
            CreditReports::WAITING => Response::deny(CreditReports::WAITING_MESSAGE),
            CreditReports::STALE => Response::deny(CreditReports::staleMessage($report['generated_on']), self::NEEDS_CREDIT_REPORT),
            default => Response::allow(),
        };
    }

    /**
     * A borrower sees only their own requests. Someone else's answers 404, not 403, so request
     * ids can't be probed (the same rule as for documents, PB-09).
     */
    public function view(User $user, Campaign $campaign): Response
    {
        return $user->id === $campaign->borrower_id ? Response::allow() : Response::denyAsNotFound();
    }

    /**
     * Whether an investor may open a campaign's page (PB-17, PB-31, PB-19).
     *
     * - Their own request (ACCOUNTS-1): 404 here. The controller sends the Individual to the
     *   request's page in their financing pages instead, so their own request is never shown
     *   through the investor view.
     * - Their own investment: an investor who has pledged to a campaign can always open it,
     *   whatever its status (live, funded, failed, repaying, completed, defaulted) and even if
     *   Shariah mode now hides it. The page then says where the campaign stands.
     * - Anyone else, not open (draft, waiting, rejected, suspended, funded, failed, past its
     *   deadline): 404, as if it didn't exist, so unpublished requests can't be found by trying
     *   ids.
     * - Conventional while Shariah mode is on: refused with its own code, so the controller
     *   can send the investor back to the marketplace with an explanation instead of an error.
     *
     * The marketplace itself still lists open campaigns only (Campaign::visibleTo()).
     */
    public function browse(User $user, Campaign $campaign): Response
    {
        if (! $user->canInvest() || $campaign->borrower_id === $user->id) {
            return Response::denyAsNotFound();
        }

        if (self::hasPledged($user, $campaign)) {
            return Response::allow();
        }

        if (! $campaign->isListed()) {
            return Response::denyAsNotFound();
        }

        if ($user->shariahMode() && ! $campaign->isShariah()) {
            return Response::deny(self::SHARIAH_ONLY_HIDDEN, self::HIDDEN_BY_SHARIAH_ONLY);
        }

        return Response::allow();
    }

    /**
     * Whether $user has ever pledged to $campaign, including pledges since refunded.
     */
    public static function hasPledged(User $user, Campaign $campaign): bool
    {
        return $campaign->pledges()->where('investor_id', $user->id)->exists();
    }
}
