<?php

namespace App\Jobs;

use App\Models\RiskScore;
use App\Services\RiskScorer;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Scores one pending risk_scores row in the background (PB-25).
 *
 * The retries are counted on the row (risk_scores.attempts), not by the queue, so the same
 * rule applies whether the job runs on the queue worker, with `risk:rescore --sync`, or on the
 * sync queue in tests: still pending after a try means "release and try again after the
 * backoff"; failed or scored means done.
 */
class ScoreCampaign implements ShouldQueueAfterCommit
{
    use Queueable;

    /**
     * The queue's own limit, set to the row's so the worker never gives up first (composer
     * dev runs the worker with --tries=1, which a job's own $tries overrides).
     */
    public int $tries = RiskScorer::MAX_ATTEMPTS;

    public function __construct(public readonly RiskScore $score) {}

    public function handle(RiskScorer $scorer): void
    {
        $score = $scorer->attempt($this->score);

        if ($score->status === RiskScore::STATUS_PENDING) {
            $this->release(RiskScorer::backoffFor($score->attempts));
        }
    }

    /**
     * Something unexpected (not the service being down, which attempt() handles): don't leave
     * the row pending for ever.
     */
    public function failed(?Throwable $exception): void
    {
        RiskScore::whereKey($this->score->id)->where('status', RiskScore::STATUS_PENDING)->update([
            'status' => RiskScore::STATUS_FAILED,
            'error_message' => mb_strimwidth('Scoring job failed: '.($exception?->getMessage() ?? 'unknown error'), 0, 255),
        ]);
    }
}
