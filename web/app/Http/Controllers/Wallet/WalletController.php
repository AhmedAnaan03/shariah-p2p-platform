<?php

namespace App\Http\Controllers\Wallet;

use App\Exceptions\InsufficientFunds;
use App\Http\Controllers\Controller;
use App\Http\Requests\Wallet\TopUpRequest;
use App\Http\Requests\Wallet\WithdrawRequest;
use App\Models\Pledge;
use App\Models\WalletAccount;
use App\Models\WalletTransaction;
use App\Services\WalletLedger;
use App\Support\ListFilters;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The simulated wallet page, one per user whatever sides they use (PB-18; ACCOUNTS-1): the balance, the money held in
 * pledges, simulated top-ups and withdrawals, and the transaction history. Registered inside each
 * portal's route group, so it always shows the signed-in user's own wallet (no id in the URL).
 */
class WalletController extends Controller
{
    public const PER_PAGE = 15;

    public function show(Request $request, WalletLedger $ledger): Response
    {
        $user = $request->user();
        $portal = $user->portalPrefix();
        $account = WalletAccount::where('user_id', $user->id)->first();
        $movement = Gate::inspect('move-money');

        $filters = ListFilters::from($request, ['type' => array_keys(WalletTransaction::LABELS)]);
        $query = WalletTransaction::where('wallet_account_id', $account?->id ?? 0)
            ->when($filters->get('type'), fn ($q, $type) => $q->where('type', $type));
        $filters->applySearch($query, ['transfer_ref', 'description']);
        $page = $query->with('pledge:id,campaign_id')->orderByDesc('id')->paginate(self::PER_PAGE)->withQueryString();
        $investor = $user->canInvest();
        $borrower = $user->canBorrow();
        // ACCOUNTS-1: money held in the user's own pledges. Shown when investing is on or
        // something is still held (investing switched off later can't happen, but a figure that
        // is there is never hidden); an SME or an Individual who only borrows has no such line.
        $heldCents = Money::fromDatabase(Pledge::where('investor_id', $user->id)->where('status', 'held')->sum('amount'));
        // PB-34: a disbursement has no pledge; its campaign is the escrow on the other leg.
        $paidOutFrom = WalletTransaction::whereIn('transfer_ref', $page->getCollection()->where('type', WalletTransaction::DISBURSEMENT)->pluck('transfer_ref'))
            ->where('direction', WalletTransaction::DEBIT)->join('wallet_accounts', 'wallet_accounts.id', '=', 'wallet_transactions.wallet_account_id')
            ->pluck('wallet_accounts.campaign_id', 'wallet_transactions.transfer_ref');

        return Inertia::render('Wallet/Show', [
            'available' => Money::fromCents($ledger->balanceFor($user)),
            'held' => $investor || $heldCents > 0 ? Money::fromCents($heldCents) : null,
            'transactions' => [
                'data' => $page->getCollection()->map(fn (WalletTransaction $entry) => [
                    'id' => $entry->id,
                    // PB-68: the transfer's reference, the same on both of its legs.
                    'ref' => $entry->transfer_ref,
                    'type' => $entry->type,
                    'type_label' => WalletTransaction::LABELS[$entry->type] ?? $entry->type,
                    'description' => $entry->description,
                    // A pledge or its refund links to the campaign, which stays open to the
                    // investor who pledged to it whatever its status (CampaignPolicy::browse).
                    // A disbursement links the borrower to the request it paid out.
                    'campaign_url' => match (true) {
                        $investor && $entry->pledge !== null => route('investor.campaigns.show', $entry->pledge->campaign_id),
                        $borrower && isset($paidOutFrom[$entry->transfer_ref]) => route('borrower.campaigns.show', $paidOutFrom[$entry->transfer_ref]),
                        default => null,
                    },
                    // Money into the wallet is positive, out of it negative.
                    'amount' => ($entry->direction === WalletTransaction::DEBIT ? '-' : '').$entry->amount,
                    'balance_after' => (string) $entry->balance_after,
                    'created_at' => $entry->created_at?->toIso8601String(),
                ])->values(),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
                'prev_url' => $page->previousPageUrl(),
                'next_url' => $page->nextPageUrl(),
                'pages' => collect($page->onEachSide(1)->linkCollection())->slice(1, -1)
                    ->map(fn (array $link) => ['label' => $link['label'], 'url' => $link['url'], 'active' => $link['active']])->values(),
            ],
            'hasAny' => $account !== null && WalletTransaction::where('wallet_account_id', $account->id)->exists(),
            'filters' => $filters->toArray(),
            'filterOptions' => ['type' => ListFilters::options(WalletTransaction::LABELS)],
            'canMoveMoney' => $movement->allowed(),
            'blockedReason' => $movement->message(),
            'limits' => [
                'minTopUp' => Money::fromCents(TopUpRequest::MIN_CENTS),
                'maxTopUp' => Money::fromCents(WalletLedger::MAX_TOP_UP_CENTS),
                'minWithdrawal' => Money::fromCents(WithdrawRequest::MIN_CENTS),
            ],
            'urls' => [
                'topUp' => route("{$portal}.wallet.top-up"),
                'withdraw' => route("{$portal}.wallet.withdraw"),
            ],
        ]);
    }

    public function topUp(TopUpRequest $request, WalletLedger $ledger): RedirectResponse
    {
        $ledger->topUp($request->user(), $request->cents());

        return back()->with('status', 'Added '.Money::format($request->cents()).' to your simulated wallet.');
    }

    public function withdraw(WithdrawRequest $request, WalletLedger $ledger): RedirectResponse
    {
        try {
            $ledger->withdraw($request->user(), $request->cents());
        } catch (InsufficientFunds) {
            // The balance changed between the check and the transfer (a pledge in another tab).
            throw ValidationException::withMessages(['amount' => 'Your balance changed. Check it and try again.']);
        }

        return back()->with('status', 'Withdrew '.Money::format($request->cents()).' from your simulated wallet.');
    }
}
