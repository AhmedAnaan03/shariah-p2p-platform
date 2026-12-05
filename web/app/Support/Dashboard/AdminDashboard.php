<?php

namespace App\Support\Dashboard;

use App\Http\Controllers\Admin\CampaignController;
use App\Models\BusinessReport;
use App\Models\Campaign;
use App\Models\KycUpdate;
use App\Models\Pledge;
use App\Models\RepaymentSchedule;
use App\Models\User;
use App\Support\AccountType;
use App\Support\CampaignPresenter;
use App\Support\LedgerReconciler;
use App\Support\Money;
use App\Support\PaymentsOversight;
use App\Support\VerificationChecklist;
use Illuminate\Support\Facades\DB;

/**
 * PB-40: the administrator's overview of the platform, worked out from the records each time:
 *
 *  - the work waiting: accounts ready for verification, requests, KYC updates and Mudarabah
 *    reports to review;
 *  - platform totals: customer accounts, campaigns, amount funded (pledges paid out to
 *    borrowers), returned to investors (every payout: capital, restored losses and returns),
 *    late instalments, and losses borne by Mudarabah investors. The platform has no "default"
 *    status: a payment that isn't made stays late, with no fee (PB-35), so late is the figure;
 *  - two charts: campaigns by status, and amount funded by contract;
 *  - the payments needing attention (PaymentsOversight);
 *  - the ledger's health (LedgerReconciler, PB-18), loaded after the page as a deferred prop.
 *
 * Amounts are decimal strings ("1250.00"), like every other page.
 */
final class AdminDashboard
{
    /** How many reconciliation problems the card lists; the count says if there are more. */
    public const LEDGER_PROBLEMS_SHOWN = 5;

    /**
     * @return array<string, mixed>
     */
    public static function figures(): array
    {
        return [
            'queues' => self::queues(),
            'totals' => self::totals(),
            'campaignsByStatus' => self::campaignsByStatus(),
            'fundedByContract' => self::fundedByContract(),
            'payments' => collect(PaymentsOversight::counts())->map(fn (int $count, string $kind) => [
                'kind' => $kind,
                'label' => PaymentsOversight::KINDS[$kind],
                'count' => $count,
                'href' => route('admin.payments.index', ['kind' => $kind], false),
            ])->values()->all(),
        ];
    }

    /**
     * @return array{ok: bool, count: int, problems: list<string>, transfers: int, checkedAt: string}
     */
    public static function ledger(): array
    {
        $problems = LedgerReconciler::problems();

        return [
            'ok' => $problems === [],
            'count' => count($problems),
            'problems' => array_slice($problems, 0, self::LEDGER_PROBLEMS_SHOWN),
            'transfers' => (int) DB::table('wallet_transactions')->distinct()->count('transfer_ref'),
            'checkedAt' => now()->toIso8601String(),
        ];
    }

    /**
     * @return list<array{key: string, label: string, count: int, href: string, icon: string}>
     */
    private static function queues(): array
    {
        $ready = User::awaitingVerification()->get()->filter(fn (User $user) => VerificationChecklist::for($user)->isReadyForReview())->count();

        return [
            ['key' => 'verifications', 'label' => 'Ready for verification', 'count' => $ready, 'href' => '/admin/verifications', 'icon' => 'user-list'],
            ['key' => 'campaigns', 'label' => 'Requests to review', 'count' => Campaign::where('status', Campaign::STATUS_SUBMITTED)->count(), 'href' => '/admin/campaigns', 'icon' => 'clipboard-text'],
            ['key' => 'kyc', 'label' => 'KYC updates to review', 'count' => KycUpdate::where('status', KycUpdate::STATUS_PENDING)->count(), 'href' => '/admin/kyc-updates', 'icon' => 'identification-card'],
            ['key' => 'reports', 'label' => 'Reports to review', 'count' => BusinessReport::where('status', BusinessReport::STATUS_SUBMITTED)->count(), 'href' => '/admin/reports?status=submitted', 'icon' => 'file-text'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function totals(): array
    {
        $customers = User::customers();
        $payouts = DB::table('investor_payouts')
            ->selectRaw('COALESCE(SUM(capital_amount + loss_restored_amount + return_amount), 0) as returned, COALESCE(SUM(loss_amount), 0) as lost')
            ->first();
        $late = PaymentsOversight::query(PaymentsOversight::LATE)
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(capital_due + COALESCE(return_due, 0)), 0) as amount')
            ->toBase()->first();

        return [
            'customers' => (clone $customers)->count(),
            'verified' => (clone $customers)->where('status', 'verified')->count(),
            'byType' => [
                ['label' => AccountType::label(AccountType::INDIVIDUAL), 'count' => User::where('account_type', AccountType::INDIVIDUAL)->count()],
                ['label' => AccountType::label(AccountType::SME), 'count' => User::where('account_type', AccountType::SME)->count()],
            ],
            'campaigns' => Campaign::count(),
            'live' => Campaign::where('status', Campaign::STATUS_LIVE)->count(),
            'funded' => Money::fromCents(Money::fromDatabase(Pledge::where('status', 'settled')->sum('amount'))),
            'fundedCampaigns' => Campaign::whereNotNull('disbursed_at')->count(),
            'raising' => Money::fromCents(Money::fromDatabase(Pledge::where('status', 'held')->sum('amount'))),
            'returned' => Money::fromCents(Money::fromDatabase($payouts->returned)),
            'lateCount' => (int) $late->n,
            'lateAmount' => Money::fromCents(Money::fromDatabase($late->amount)),
            'lossesBorne' => Money::fromCents(Money::fromDatabase($payouts->lost)),
            'paidInstalments' => RepaymentSchedule::where('status', 'paid')->count(),
        ];
    }

    /**
     * Every status with its count, in the campaign list's tab order, each linking to its tab.
     *
     * @return list<array{status: string, label: string, count: int, href: string}>
     */
    private static function campaignsByStatus(): array
    {
        $counts = Campaign::query()->toBase()->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');

        return collect(CampaignController::TABS)->map(fn (array $tab, string $key) => [
            'status' => $tab['status'],
            'label' => $tab['label'],
            'count' => (int) ($counts[$tab['status']] ?? 0),
            'href' => route('admin.campaigns.index', ['tab' => $key], false),
        ])->values()->all();
    }

    /**
     * The pledges paid out to borrowers, by contract.
     *
     * @return list<array{contract: string, label: string, amount: string}>
     */
    private static function fundedByContract(): array
    {
        $sums = Pledge::where('pledges.status', 'settled')
            ->join('campaigns', 'campaigns.id', '=', 'pledges.campaign_id')
            ->groupBy('campaigns.contract_type')
            ->selectRaw('campaigns.contract_type as contract, SUM(pledges.amount) as total')
            ->toBase()->pluck('total', 'contract');

        return collect(CampaignPresenter::CONTRACT_LABELS)->map(fn (string $label, string $contract) => [
            'contract' => $contract,
            'label' => $label,
            'amount' => Money::fromCents(Money::fromDatabase($sums[$contract] ?? null)),
        ])->values()->all();
    }
}
