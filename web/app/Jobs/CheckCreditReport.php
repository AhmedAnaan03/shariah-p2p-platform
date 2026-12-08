<?php

namespace App\Jobs;

use App\Models\CreditReportCheck;
use App\Services\CreditReportChecks;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * PB-69: checks one uploaded credit report in the background, like ScoreCampaign (PB-25).
 *
 * The tries are counted on the row (credit_report_checks.attempts), so the same rule applies on
 * the queue worker and on the sync queue in tests: still "Checking" after a try means "release
 * and try again after the backoff".
 */
class CheckCreditReport implements ShouldQueueAfterCommit
{
    use Queueable;

    /** The queue's own limit, set to the row's so the worker never gives up first. */
    public int $tries = CreditReportChecks::MAX_ATTEMPTS;

    /** PB-69: a report removed before it was sent takes its check with it; nothing to do. */
    public $deleteWhenMissingModels = true;

    public function __construct(public readonly CreditReportCheck $check) {}

    public function handle(CreditReportChecks $checks): void
    {
        $check = $checks->attempt($this->check);

        if ($check->status === CreditReportCheck::STATUS_CHECKING) {
            $this->release(CreditReportChecks::backoffFor($check->attempts));
        }
    }

    /**
     * Something unexpected (a missing file, say): never leave the row on "Checking" for ever.
     */
    public function failed(?Throwable $exception): void
    {
        $check = CreditReportCheck::find($this->check->id);
        if ($check?->status === CreditReportCheck::STATUS_CHECKING) {
            app(CreditReportChecks::class)->giveUp($check);
        }
    }
}
