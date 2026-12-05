<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\User;
use App\Support\AccountType;
use App\Support\Csv;
use App\Support\Dashboard\AdminDashboard;
use App\Support\Dashboard\BorrowerDashboard;
use App\Support\Dashboard\IndividualDashboard;
use App\Support\OnboardingSteps;
use App\Support\SideStart;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
            // ACCOUNTS-2: the full dashboard once the account is verified.
            'dashboard' => $verified ? IndividualDashboard::for($user) : null,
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

    /**
     * PB-40: the administrator's overview (AdminDashboard). The ledger check reads every entry,
     * so it is a deferred prop: the page shows at once and the ledger card fills in after.
     */
    public function admin(): Response
    {
        return Inertia::render('Admin/Portal', [
            'overview' => AdminDashboard::figures(),
            'ledger' => Inertia::defer(fn () => AdminDashboard::ledger()),
            'exportUrl' => route('admin.overview.export', [], false),
        ]);
    }

    /** PB-40: the overview's figures as a CSV file, one figure a row. */
    public function adminExport(): StreamedResponse
    {
        $overview = AdminDashboard::figures();
        $totals = $overview['totals'];
        $repayment = $overview['repayment'];
        $rows = [
            ['Accounts', 'Customer accounts', $totals['customers']],
            ['Accounts', 'Verified customer accounts', $totals['verified']],
            ...array_map(fn (array $type) => ['Accounts', "{$type['label']} accounts", $type['count']], $totals['byType']),
            ...array_map(fn (array $queue) => ['Waiting', $queue['label'], $queue['count']], $overview['queues']),
            ['Campaigns', 'All campaigns', $totals['campaigns']],
            ...array_map(fn (array $status) => ['Campaigns', $status['label'], $status['count']], $overview['campaignsByStatus']),
            ['Money (MVR)', 'Funded: pledges paid out to borrowers', $totals['funded']],
            ...array_map(fn (array $contract) => ['Money (MVR)', "Funded: {$contract['label']}", $contract['amount']], $overview['fundedByContract']),
            ...array_map(fn (array $grade) => ['Money (MVR)', "Funded: {$grade['label']}", $grade['amount']], $overview['gradeMix']),
            ['Money (MVR)', 'Outstanding: still to be paid by borrowers', $totals['outstanding']],
            ['Money (MVR)', 'Held in escrow', $totals['escrow']],
            ['Money (MVR)', 'Returned to investors: capital and returns', $repayment['returned']],
            ['Repayments', 'Instalments paid on time', $repayment['paidOnTime']],
            ['Repayments', 'Instalments paid late', $repayment['paidLate']],
            ['Repayments', 'Instalments late, not yet paid', $repayment['overdue']],
            ['Repayments', 'Completed campaigns', $repayment['completedCampaigns']],
            ...array_map(fn (array $item) => $item['count'] === null
                ? ['Money (MVR)', $item['label'], $item['amount']]
                : ['Payments', $item['label'], $item['count']], $overview['payments']),
            ['Money (MVR)', 'Late instalments: amount', $overview['payments'][0]['amount']],
        ];

        return Csv::download('platform-summary-'.Campaign::today().'.csv', ['Area', 'Figure', 'Value'], $rows);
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
