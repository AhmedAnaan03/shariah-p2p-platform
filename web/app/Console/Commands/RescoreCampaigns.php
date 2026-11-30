<?php

namespace App\Console\Commands;

use App\Jobs\ScoreCampaign;
use App\Models\Campaign;
use App\Models\RiskScore;
use App\Services\RiskScorer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * PB-25: score every request that has no usable score: its latest score is pending or failed,
 * or it was never scored at all (the seeded demo requests, made before scoring existed).
 *
 *   php artisan risk:rescore                  queue them (the worker does the calls)
 *   php artisan risk:rescore --sync           call Flask now, one by one, without the queue
 *   php artisan risk:rescore --campaign=12    score this one again, even if it has a score
 *
 * --sync is for the demo: it works when no queue worker is running, and prints each result.
 * A request already scored is left alone unless named with --campaign.
 */
#[Signature('risk:rescore {--campaign= : Score this campaign again, whatever its current score} {--sync : Call the risk service now instead of queueing}')]
#[Description('Score requests whose risk score is missing, pending or failed')]
class RescoreCampaigns extends Command
{
    public function handle(RiskScorer $scorer): int
    {
        $sync = (bool) $this->option('sync');
        $campaigns = $this->campaigns();

        if ($campaigns->isEmpty()) {
            $this->info('Every request already has a score. Nothing to do.');

            return self::SUCCESS;
        }

        $rows = [];
        foreach ($campaigns as $campaign) {
            $latest = $campaign->latestRiskScore;
            $score = $latest?->status === RiskScore::STATUS_PENDING && ! $this->option('campaign')
                ? $latest
                : $scorer->start($campaign, $latest === null ? 'first score' : 'rescore', queue: false);

            if ($sync) {
                $score = $scorer->attempt($score);
            } else {
                ScoreCampaign::dispatch($score);
            }

            $rows[] = [$campaign->id, mb_strimwidth($campaign->title, 0, 40, '…'), $score->status, $score->grade ?? '—', $score->error_message ?? ''];
        }

        $this->table(['Campaign', 'Title', 'Score', 'Grade', 'Note'], $rows);
        $this->info($sync
            ? 'Done. Anything still pending will be tried again by the next risk:rescore.'
            : 'Queued. The queue worker (composer dev) scores them in the background.');

        return self::SUCCESS;
    }

    /**
     * @return Collection<int, Campaign>
     */
    private function campaigns()
    {
        $query = Campaign::query()->whereHas('financials')->with(['latestRiskScore', 'financials'])->orderBy('id');

        if ($id = $this->option('campaign')) {
            return $query->whereKey($id)->get();
        }

        return $query->where(fn (Builder $q) => $q
            ->whereDoesntHave('riskScores')
            ->orWhereHas('latestRiskScore', fn (Builder $s) => $s->whereIn('status', [RiskScore::STATUS_PENDING, RiskScore::STATUS_FAILED]))
        )->get();
    }
}
