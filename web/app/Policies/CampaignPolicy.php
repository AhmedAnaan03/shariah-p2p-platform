<?php

namespace App\Policies;

use App\Models\Campaign;
use App\Models\User;
use App\Support\FinancingGate;
use Illuminate\Auth\Access\Response;

/**
 * Who may create and see financing requests (PB-13). The financing routes are already behind
 * capability:borrow (ACCOUNTS-1); these rules add "verified" and "only your own".
 */
class CampaignPolicy
{
    public const NO_BUSINESS_FIGURES = 'Add your business’s figures, its number of employees and whether it is part of a franchise in Update KYC before you submit a financing request. An administrator checks them first.';

    /** PB-62: the response code for a refusal Update KYC can fix, so the page links there. */
    public const NEEDS_KYC = 'needs_kyc';

    /** PB-69: the response code for a missing date of birth, so the page links to the form. */
    public const NEEDS_DATE_OF_BIRTH = 'needs_date_of_birth';

    public const AGE_RESTRICTED = 'Your account is restricted because the date of birth on it is under 18. An administrator will contact you.';

    /** The response code browse() uses for a campaign hidden by Shariah mode (PB-31). */
    public const HIDDEN_BY_SHARIAH_ONLY = 'hidden_by_shariah_only';

    public const SHARIAH_ONLY_HIDDEN = 'That campaign uses a conventional contract, so it is hidden while Shariah mode is on. Turn Shariah mode off at the top of the page to see it.';

    public const SHARIAH_ONLY_PLEDGED = 'This campaign uses a conventional contract. You can still see it because you pledged to it, but it stays hidden from the marketplace while Shariah mode is on, and you can’t pledge to it again.';

    /**
     * Only a verified account with borrowing on, with nothing else missing, may submit a request
     * (PB-13; a capability since ACCOUNTS-1). FinancingGate decides, in one place, so the pages
     * name the same missing step as this refusal; its state is the refusal's code.
     */
    public function create(User $user): Response
    {
        $block = FinancingGate::check($user);

        return $block === null ? Response::allow() : Response::deny($block['message'], $block['state']);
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
