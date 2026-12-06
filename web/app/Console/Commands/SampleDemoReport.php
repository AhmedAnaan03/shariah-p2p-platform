<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\DemoCommand;
use App\Exceptions\ReportRefused;
use App\Models\Campaign;
use App\Services\DemoReports;
use App\Support\Money;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * DEMO TOOL, local environment only (PB-29): submit a sample business report for a Mudarabah's
 * next period, a profit or (with --loss) a loss. If the period's planned date is still ahead it is
 * moved to today first; if the business's wallet can't pay, it is topped up with simulated money.
 * Decide the report on the admin "Business reports" page.
 *
 *   php artisan demo:sample-report                 list the Mudarabah campaigns being paid back
 *   php artisan demo:sample-report 12              a profit
 *   php artisan demo:sample-report CMP-7KQ2M9 --loss a loss
 */
#[Signature('demo:sample-report {campaign? : The campaign id or reference; leave out to list them} {--loss : A loss instead of a profit}')]
#[Description('DEMO TOOL (local only): submit a sample Mudarabah business report for the next period')]
class SampleDemoReport extends Command
{
    use DemoCommand;

    public function handle(DemoReports $demo): int
    {
        if (! $this->local()) {
            return self::FAILURE;
        }

        if ($this->argument('campaign') === null) {
            $this->table(['Id', 'Ref', 'Campaign', 'Periods reported'], Campaign::where('status', Campaign::STATUS_REPAYING)->where('contract_type', 'mudarabah')
                ->withCount(['repaymentSchedules as periods', 'repaymentSchedules as paid' => fn ($q) => $q->where('status', 'paid')])
                ->orderBy('disbursed_at')->get()
                ->map(fn (Campaign $campaign) => [$campaign->id, $campaign->ref, $campaign->title, "{$campaign->paid} of {$campaign->periods}"]));

            return self::SUCCESS;
        }

        $campaign = $this->findCampaign($this->argument('campaign'));
        if ($campaign === null) {
            $this->error('No campaign has that id or reference.');

            return self::FAILURE;
        }

        try {
            $result = $demo->submitSample($campaign, $this->option('loss') ? DemoReports::LOSS : DemoReports::PROFIT);
        } catch (InvalidArgumentException|ReportRefused $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $report = $result['report'];
        $this->warn('DEMO TOOL: sample business report submitted.');
        $this->info("\"{$campaign->title}\": period {$report->repaymentSchedule->instalment_no}, ".($report->isLoss() ? 'loss' : 'profit').' of '.Money::format(abs(Money::fromDatabase($report->profit)))
            .($result['moved'] ? ' (period moved to today)' : '').($result['toppedUp'] > 0 ? ' (wallet topped up '.Money::format($result['toppedUp']).')' : '').'.');
        $this->info('Review it at '.route('admin.reports.show', $report));

        return self::SUCCESS;
    }
}
