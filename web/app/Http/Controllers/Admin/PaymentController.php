<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\RepaymentSchedule;
use App\Support\CampaignPresenter;
use App\Support\Csv;
use App\Support\ListFilters;
use App\Support\Money;
use App\Support\PaymentsOversight;
use App\Support\TableQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * PB-40: payments oversight. The schedule rows that need attention (PaymentsOversight): late
 * conventional and Murabahah instalments, and Mudarabah periods whose report is waiting for review
 * or not yet submitted. Thin rows with each row's reference (INS-…), the shared search-and-filter
 * bar, and a CSV export of exactly what the filters show. Read-only: each row links to the
 * campaign, the report or the borrower's account, where the action is.
 */
class PaymentController extends Controller
{
    public function index(Request $request): Response
    {
        [$filters, $query] = self::filtered($request);
        $table = TableQuery::from($request, [
            'date' => 'due_date',
            'ref' => 'ref',
            'campaign' => fn ($q, $dir) => $q->orderBy(Campaign::select('title')->whereColumn('campaigns.id', 'repayment_schedules.campaign_id'), $dir),
            'amount' => fn ($q, $dir) => $q->orderByRaw('capital_due + COALESCE(return_due, 0) '.$dir),
        ], 'date', 'asc');

        return Inertia::render('Admin/Payments/Index', [
            'payments' => $table->paginate($query, fn (RepaymentSchedule $row) => self::row($row)),
            'table' => $table->toArray(),
            'hasAny' => PaymentsOversight::query()->exists(),
            'filters' => $filters->toArray(),
            'filterOptions' => [
                'kind' => ListFilters::options(PaymentsOversight::KINDS),
                'contract' => ListFilters::options(CampaignPresenter::CONTRACT_LABELS),
            ],
            'exportUrl' => route('admin.payments.export', $request->only(['kind', 'contract', 'search']), false),
        ]);
    }

    /** The filtered list, every row, oldest date first, as a CSV file. */
    public function export(Request $request): StreamedResponse
    {
        [, $query] = self::filtered($request);
        $rows = $query->orderBy('due_date')->orderBy('id')->lazy(200)->map(function (RepaymentSchedule $row) {
            $r = self::row($row);

            return [$r['ref'], $r['kind_label'], $r['campaign']['ref'], $r['campaign']['title'], $r['campaign']['contract_label'],
                $r['borrower']['name'], $r['borrower']['ref'], $r['number'], $row->due_date->toDateString(), $r['amount'], $r['days']];
        });

        return Csv::download('payments-needing-attention-'.Campaign::today().'.csv', [
            'Reference', 'What', 'Campaign reference', 'Campaign', 'Contract', 'Borrower', 'Borrower reference',
            'Instalment or period', 'Date', 'Amount (MVR)', 'Days since the date',
        ], $rows);
    }

    /**
     * @return array{0: ListFilters, 1: Builder<RepaymentSchedule>}
     */
    private static function filtered(Request $request): array
    {
        $filters = ListFilters::from($request, [
            'kind' => array_keys(PaymentsOversight::KINDS),
            'contract' => array_keys(CampaignPresenter::CONTRACT_LABELS),
        ]);
        $query = PaymentsOversight::query($filters->get('kind'))
            ->with(['campaign.borrower:id,ref,name', 'businessReports:id,ref,repayment_schedule_id,status,submitted_at'])
            ->when($filters->get('contract'), fn ($q, $contract) => $q->whereHas('campaign', fn ($c) => $c->where('contract_type', $contract)));
        $filters->applySearch($query, ['ref', 'campaign.ref', 'campaign.title', 'campaign.borrower.name', 'campaign.borrower.ref', 'businessReports.ref']);

        return [$filters, $query];
    }

    /**
     * @return array<string, mixed>
     */
    private static function row(RepaymentSchedule $row): array
    {
        $campaign = $row->campaign;
        $kind = PaymentsOversight::kindOf($row);
        $report = $kind === PaymentsOversight::AWAITING_REVIEW ? PaymentsOversight::submittedReport($row) : null;

        return [
            'id' => $row->id,
            'ref' => $row->ref,
            'kind' => $kind,
            'kind_label' => PaymentsOversight::KINDS[$kind],
            'number' => $row->instalment_no,
            'date' => $row->due_date->toDateString(),
            'days' => PaymentsOversight::daysSince($row),
            'amount' => Money::fromCents(Money::fromDatabase($row->capital_due) + Money::fromDatabase($row->return_due)),
            'campaign' => [
                'ref' => $campaign->ref,
                'title' => $campaign->title,
                'contract_type' => $campaign->contract_type,
                'contract_label' => CampaignPresenter::CONTRACT_LABELS[$campaign->contract_type],
                'url' => route('admin.campaigns.show', $campaign, false),
            ],
            'borrower' => [
                'name' => $campaign->borrower->name,
                'ref' => $campaign->borrower->ref,
                'url' => route('admin.users.show', $campaign->borrower, false),
            ],
            'report' => $report ? ['ref' => $report->ref, 'submitted_at' => $report->submitted_at?->toIso8601String()] : null,
            'url' => $report ? route('admin.reports.show', $report, false) : route('admin.campaigns.show', $campaign, false),
        ];
    }
}
