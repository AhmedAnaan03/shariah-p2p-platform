<?php

namespace App\Support\Dashboard;

use App\Http\Controllers\Admin\CampaignController;
use App\Models\BusinessReport;
use App\Models\Campaign;
use App\Models\KycUpdate;
use App\Models\Pledge;
use App\Models\RepaymentSchedule;
use App\Models\User;
use App\Models\WalletAccount;
use App\Support\AccountType;
use App\Support\CampaignPresenter;
use App\Support\LedgerReconciler;
use App\Support\Money;
use App\Support\PaymentsOversight;
use App\Support\RepaymentHistory;
use App\Support\VerificationChecklist;
use Illuminate\Support\Facades\DB;

/**
 * PB-40: the administrator's overview, worked out from the ledger and the schedules each time, so
 * every figure matches the other admin pages:
 *
 *  - the work waiting: accounts ready for verification, requests, KYC updates and Mudarabah
 *    reports to review;
 *  - platform totals: customer accounts; amount funded (pledges paid out to borrowers);
 *    outstanding (every unpaid schedule row of a campaign being paid back: capital plus the
 *    agreed return; a Mudarabah's planned capital still invested); and held in escrow (the escrow
 *    accounts' balance in the ledger, which LedgerReconciler proves equals the held pledges);
 *  - charts: campaigns by status (without Funded: a campaign is paid out the moment its funding
 *    completes, so it is only ever there for an instant), amount funded by contract and by risk
 *    grade;
 *  - repayment performance: instalments paid on time, paid late and late now (RepaymentHistory,
 *    the same rule as the campaign page), completed campaigns and what was returned to investors;
 *  - the payments needing attention (PaymentsOversight) and Mudarabah losses borne;
 *  - the ledger's health (LedgerReconciler, PB-18), loaded after the page as a deferred prop.
 *
 * The platform has no "default" status: a payment that isn't made stays late, with no fee
 * (PB-35). Amounts are decimal strings ("1250.00"), like every other page.
 */
final class AdminDashboard
{
    /** How many reconciliation problems the strip lists; the count says if there are more. */
    public const LEDGER_PROBLEMS_SHOWN = 5;

    public const GRADES = ['A', 'B', 'C', 'D', 'E'];

    /**
     * @return array<string, mixed>
     */
    public static function figures(): array
    {
        $payouts = DB::table('investor_payouts')
            ->selectRaw('COALESCE(SUM(capital_amount + loss_restored_amount + return_amount), 0) as returned, COALESCE(SUM(loss_amount), 0) as lost')
            ->first();
        $returned = Money::fromCents(Money::fromDatabase($payouts->returned));
        $lost = Money::fromCents(Money::fromDatabase($payouts->lost));
        $completed = Campaign::where('status', Campaign::STATUS_COMPLETED)->count();

        return [
            'queues' => self::queues(),
            'totals' => self::totals(),
            'campaignsByStatus' => self::campaignsByStatus(),
            'fundedByContract' => self::fundedByContract(),
            'gradeMix' => self::gradeMix(),
            'repayment' => [...RepaymentHistory::platform(), 'completedCampaigns' => $completed, 'returned' => $returned],
            'payments' => self::payments($lost),
        ];
    }

    /** Every unpaid schedule row of a campaign being paid back, capital plus agreed return, in cents. */
    public static function outstandingCents(): int
    {
        return Money::fromDatabase(RepaymentSchedule::query()
            ->where('status', '!=', 'paid')
            ->whereHas('campaign', fn ($q) => $q->where('status', Campaign::STATUS_REPAYING))
            ->sum(DB::raw('capital_due + COALESCE(return_due, 0)')));
    }

    /** The escrow accounts' balance in the ledger: every credit less every debit, in cents. */
    public static function escrowCents(): int
    {
        return Money::fromDatabase(DB::table('wallet_transactions as t')
            ->join('wallet_accounts as a', 'a.id', '=', 't.wallet_account_id')
            ->where('a.type', WalletAccount::TYPE_ESCROW)
            ->selectRaw("COALESCE(SUM(CASE WHEN t.direction = 'credit' THEN t.amount ELSE -t.amount END), 0) as balance")
            ->value('balance'));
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
            'outstanding' => Money::fromCents(self::outstandingCents()),
            'repaying' => Campaign::where('status', Campaign::STATUS_REPAYING)->count(),
            'escrow' => Money::fromCents(self::escrowCents()),
        ];
    }

    /**
     * Late instalments (count and amount), Mudarabah reports waiting and not yet submitted, and
     * the losses Mudarabah investors have borne; each opens its filtered list.
     *
     * @return list<array<string, mixed>>
     */
    private static function payments(string $lost): array
    {
        $counts = PaymentsOversight::counts();
        $late = PaymentsOversight::query(PaymentsOversight::LATE)->sum(DB::raw('capital_due + COALESCE(return_due, 0)'));
        $list = fn (string $kind) => route('admin.payments.index', ['kind' => $kind], false);

        return [
            ['key' => PaymentsOversight::LATE, 'label' => 'Late instalments', 'count' => $counts[PaymentsOversight::LATE], 'amount' => Money::fromCents(Money::fromDatabase($late)), 'href' => $list(PaymentsOversight::LATE)],
            ['key' => PaymentsOversight::AWAITING_REVIEW, 'label' => 'Reports waiting for review', 'count' => $counts[PaymentsOversight::AWAITING_REVIEW], 'amount' => null, 'href' => $list(PaymentsOversight::AWAITING_REVIEW)],
            ['key' => PaymentsOversight::REPORT_MISSING, 'label' => 'Reports not yet submitted', 'count' => $counts[PaymentsOversight::REPORT_MISSING], 'amount' => null, 'href' => $list(PaymentsOversight::REPORT_MISSING)],
            ['key' => 'losses', 'label' => 'Losses borne by Mudarabah investors', 'count' => null, 'amount' => $lost, 'href' => route('admin.reports.index', ['status' => BusinessReport::STATUS_APPROVED], false)],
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

        // Funded is left out: a campaign is paid out the moment its funding completes (PB-34).
        return collect(CampaignController::TABS)->except('funded')->map(fn (array $tab, string $key) => [
            'status' => $tab['status'],
            'label' => $tab['label'],
            'count' => (int) ($counts[$tab['status']] ?? 0),
            'href' => route('admin.campaigns.index', ['tab' => $key], false),
        ])->values()->all();
    }

    /**
     * The pledges paid out to borrowers, by contract, each with its share and a link to the
     * campaigns being paid back with that contract.
     *
     * @return list<array{contract: string, label: string, amount: string, percent: float, href: string}>
     */
    private static function fundedByContract(): array
    {
        $sums = Pledge::where('pledges.status', 'settled')
            ->join('campaigns', 'campaigns.id', '=', 'pledges.campaign_id')
            ->groupBy('campaigns.contract_type')
            ->selectRaw('campaigns.contract_type as contract, SUM(pledges.amount) as total')
            ->toBase()->pluck('total', 'contract')
            ->map(fn ($total) => Money::fromDatabase($total));
        $all = $sums->sum();

        return collect(CampaignPresenter::CONTRACT_LABELS)->map(fn (string $label, string $contract) => [
            'contract' => $contract,
            'label' => $label,
            'amount' => Money::fromCents($sums[$contract] ?? 0),
            'percent' => $all > 0 ? round(($sums[$contract] ?? 0) / $all * 100, 1) : 0.0,
            'href' => route('admin.campaigns.index', ['tab' => 'repaying', 'contract' => $contract], false),
        ])->values()->all();
    }

    /**
     * The pledges paid out to borrowers, by the campaign's risk grade (its latest score), A to E,
     * then "Not graded" if any was paid out without one.
     *
     * @return list<array{grade: string|null, label: string, amount: string}>
     */
    private static function gradeMix(): array
    {
        $byGrade = Campaign::whereNotNull('disbursed_at')
            ->with('currentRiskScore:id,campaign_id,grade,status')
            ->withSum(['pledges as paid_out' => fn ($q) => $q->where('status', 'settled')], 'amount')
            ->get(['id'])
            ->groupBy(fn (Campaign $campaign) => $campaign->currentRiskScore?->grade ?? 'none')
            ->map(fn ($campaigns) => $campaigns->sum(fn (Campaign $campaign) => Money::fromDatabase($campaign->paid_out)));

        $rows = array_map(fn (string $grade) => ['grade' => $grade, 'label' => "Grade {$grade}", 'amount' => Money::fromCents($byGrade[$grade] ?? 0)], self::GRADES);
        if (($byGrade['none'] ?? 0) > 0) {
            $rows[] = ['grade' => null, 'label' => 'Not graded', 'amount' => Money::fromCents($byGrade['none'])];
        }

        return $rows;
    }
}
