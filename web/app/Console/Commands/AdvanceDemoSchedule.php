<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\DemoCommand;
use App\Models\Campaign;
use App\Services\DemoClock;
use App\Services\RepaymentReminders;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * DEMO TOOL, local environment only (PB-34): make a repaying campaign's next unpaid row due
 * today, or overdue, so repayments and late payments can be shown without waiting a month. The
 * payment reminder the moved row now calls for goes out at once (PB-39), not next morning.
 *
 *   php artisan demo:advance-schedule                    list the campaigns being paid back
 *   php artisan demo:advance-schedule 12                 campaign 12's next row due today
 *   php artisan demo:advance-schedule CMP-7KQ2M9 --overdue  its next row 7 days ago
 *   php artisan demo:advance-schedule 12 --overdue=3     3 days ago
 *
 * Refuses to run anywhere but APP_ENV=local, so it can't touch real schedules in production.
 */
#[Signature('demo:advance-schedule {campaign? : The campaign id or reference; leave out to list them} {--overdue= : Days overdue (no number: '.DemoClock::DEFAULT_OVERDUE_DAYS.'; left out: due today)}')]
#[Description('DEMO TOOL (local only): move a campaign\'s schedule so its next row is due today or overdue')]
class AdvanceDemoSchedule extends Command
{
    use DemoCommand;

    public function handle(DemoClock $clock, RepaymentReminders $reminders): int
    {
        if (! $this->local()) {
            return self::FAILURE;
        }

        $repaying = Campaign::where('status', Campaign::STATUS_REPAYING);
        if ($this->argument('campaign') === null) {
            $this->table(['Id', 'Ref', 'Campaign', 'Contract', 'Next unpaid row'], (clone $repaying)->with('repaymentSchedules')->orderBy('disbursed_at')->get()
                ->map(function (Campaign $campaign) {
                    $next = $campaign->repaymentSchedules->sortBy('instalment_no')->firstWhere('status', '!=', 'paid');

                    return [$campaign->id, $campaign->ref, $campaign->title, $campaign->contract_type, $next ? "{$next->instalment_no}: {$next->due_date->toDateString()} ({$next->status})" : 'all paid'];
                }));

            return self::SUCCESS;
        }

        $campaign = $this->findCampaign($this->argument('campaign'));
        if ($campaign === null) {
            $this->error('No campaign has that id or reference.');

            return self::FAILURE;
        }

        $overdue = $this->option('overdue');
        $days = match (true) {
            $overdue === null && ! $this->input->hasParameterOption('--overdue') => 0,
            $overdue === null => DemoClock::DEFAULT_OVERDUE_DAYS,
            default => (int) $overdue,
        };

        try {
            $moved = $clock->advance($campaign, $days);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $sent = array_sum($reminders->run($campaign));

        $this->warn('DEMO TOOL: schedule dates changed for demonstration.');
        $this->info("\"{$campaign->title}\": row {$moved['next_no']} is now dated {$moved['next_date']} (moved {$moved['days_moved']} days). Reminders sent: {$sent}.");

        return self::SUCCESS;
    }
}
