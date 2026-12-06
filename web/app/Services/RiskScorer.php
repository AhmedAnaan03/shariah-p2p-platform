<?php

namespace App\Services;

use App\Exceptions\RiskServiceRejected;
use App\Exceptions\RiskServiceUnavailable;
use App\Jobs\ScoreCampaign;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\RiskScore;
use App\Support\RiskFeatures;
use Illuminate\Support\Facades\DB;

/**
 * Scores financing requests automatically (PB-25).
 *
 * The rule that makes submission safe: **a request is never made to wait for Flask**. On
 * submission a `pending` row is written in the same transaction as the request, holding the
 * exact features to send, and a queued job (ScoreCampaign) does the call once the transaction
 * has committed. If Flask is down the job tries again later, up to MAX_ATTEMPTS times, and
 * `php artisan risk:rescore` picks up anything still pending or failed.
 *
 * The grade is advisory. Nothing here, or anywhere else, rejects a request because of it: an
 * administrator decides every request (CampaignReviewService), and the only thing the score
 * gates is that the administrator has one to look at before approving.
 */
class RiskScorer
{
    /**
     * Tries before a score is marked failed, and the wait before each retry (seconds): 30 s,
     * 2 min, 10 min, 30 min - about three quarters of an hour in all, long enough to ride out a
     * restart, short enough that an administrator isn't left waiting all day.
     */
    public const MAX_ATTEMPTS = 5;

    public const BACKOFF_SECONDS = [30, 120, 600, 1800];

    public function __construct(private readonly RiskServiceClient $client) {}

    /**
     * Start a new score for the request's current features and queue it. Any earlier attempt
     * still pending is closed, so only the newest figures are ever scored.
     */
    public function start(Campaign $campaign, string $reason = 'submitted', bool $queue = true): RiskScore
    {
        $campaign->loadMissing('financials');

        $score = DB::transaction(function () use ($campaign, $reason) {
            $campaign->riskScores()->where('status', RiskScore::STATUS_PENDING)->update([
                'status' => RiskScore::STATUS_FAILED,
                'error_message' => 'Replaced by a newer score: the request changed before this one finished.',
            ]);

            // PB-67: the model family is decided here, with the features, and kept on the row, so
            // the call goes to the right model and the page words the grade for it.
            $family = RiskFeatures::familyFor($campaign);
            $score = new RiskScore([
                'input_features' => $family === RiskScore::FAMILY_SME ? RiskFeatures::forSme($campaign) : RiskFeatures::forIndividual($campaign),
                'model_family' => $family,
            ]);
            $score->campaign()->associate($campaign);
            $score->save();

            AuditLog::record('campaign.scoring_started', $campaign, ['risk_score_id' => $score->id, 'reason' => $reason, 'model_family' => $family]);

            return $score;
        });

        // ShouldQueueAfterCommit: if this runs inside the submission's transaction, the job is
        // only pushed once it commits, so it never looks for a row that isn't there yet.
        if ($queue) {
            ScoreCampaign::dispatch($score);
        }

        return $score;
    }

    /**
     * Start again if the request's features no longer match its latest score (PB-25: a request
     * edited before review is rescored). Only while it is waiting for review: after a decision
     * the score that was looked at is the one that counts.
     *
     * PB-67: a request whose model family has changed (an SME request scored by the LendingClub
     * model before PB-67, once its snapshot has the business-loan model's answers) has
     * different feature names, so it counts as changed and is scored by its new family.
     */
    public function refreshIfChanged(Campaign $campaign): ?RiskScore
    {
        if ($campaign->status !== Campaign::STATUS_SUBMITTED || $campaign->financials === null) {
            return null;
        }

        $latest = $campaign->riskScores()->latest('id')->first();
        $features = RiskFeatures::for($campaign);
        if ($latest !== null && self::sameFeatures($latest->input_features, $features)) {
            return null;
        }

        return $this->start($campaign, $latest === null ? 'first score' : 'request changed');
    }

    /**
     * One call to the service for a pending score. Returns the row as it now stands: scored,
     * still pending (try again later) or failed.
     */
    public function attempt(RiskScore $score): RiskScore
    {
        $score = RiskScore::whereKey($score->id)->firstOrFail();
        if ($score->status !== RiskScore::STATUS_PENDING) {
            return $score;
        }

        $score->attempts++;

        try {
            $result = $this->client->score($score->input_features, $score->model_family);
        } catch (RiskServiceRejected $e) {
            $score->status = RiskScore::STATUS_FAILED;
            $score->error_message = mb_strimwidth($e->getMessage(), 0, 255);
            $score->save();

            return $score;
        } catch (RiskServiceUnavailable $e) {
            $score->error_message = mb_strimwidth($e->getMessage(), 0, 255);
            if ($score->attempts >= self::MAX_ATTEMPTS) {
                $score->status = RiskScore::STATUS_FAILED;
            }
            $score->save();

            return $score;
        }

        $score->fill([...$result, 'error_message' => null, 'scored_at' => now()]);
        $score->status = RiskScore::STATUS_SCORED;
        $score->save();

        AuditLog::record('campaign.scored', $score->campaign, [
            'risk_score_id' => $score->id,
            'grade' => $score->grade,
            'model_version' => $score->model_version,
            'model_family' => $score->model_family,
        ]);

        return $score;
    }

    /**
     * Put a failed score back in the queue with a fresh set of tries ("Score again", and
     * risk:rescore). The features are worked out again, in case they were the problem.
     */
    public function retry(Campaign $campaign, bool $queue = true): RiskScore
    {
        return $this->start($campaign, 'retry', $queue);
    }

    public static function backoffFor(int $attempts): int
    {
        return self::BACKOFF_SECONDS[min(max($attempts, 1), count(self::BACKOFF_SECONDS)) - 1];
    }

    /**
     * Features compared by name and as numbers, so 15 and 15.0 count as the same. By name, not
     * by position: MySQL's JSON column stores an object's keys in its own order (shortest
     * first), so input_features comes back reordered even though nothing changed.
     *
     * @param  array<string, mixed>  $stored
     * @param  array<string, mixed>  $current
     */
    public static function sameFeatures(array $stored, array $current): bool
    {
        $names = array_keys($current);
        sort($names);
        $storedNames = array_keys($stored);
        sort($storedNames);
        if ($names !== $storedNames) {
            return false;
        }
        foreach ($current as $name => $value) {
            $old = $stored[$name];
            $same = is_string($value) ? $old === $value : (is_numeric($old) && abs((float) $old - (float) $value) < 1e-9);
            if (! $same) {
                return false;
            }
        }

        return true;
    }
}
