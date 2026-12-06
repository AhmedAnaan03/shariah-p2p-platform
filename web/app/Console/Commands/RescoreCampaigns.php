<?php

namespace App\Console\Commands;

use App\Jobs\ScoreCampaign;
use App\Models\Campaign;
use App\Models\RiskScore;
use App\Services\RiskScorer;
use App\Support\RiskFeatures;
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
 *   php artisan risk:rescore --refresh        PB-67: rescore every request awaiting review whose
 *                                             features no longer match its latest score
 *
 * --sync is for the demo: it works when no queue worker is running, and prints each result.
 * A request already scored is left alone unless named with --campaign.
 *
 * --refresh is how SME requests move to the business-loan model (PB-67). It applies the PB-25
 * rule (RiskScorer::refreshIfChanged) to each request still awaiting review: one whose model
 * family or features have changed is scored again. Approved, live and later requests are never
 * touched: the score an administrator decided on is the one that counts. An SME request
 * submitted before PB-67 has no employees or franchise answer in its snapshot, so it keeps its
 * LendingClub score; it is listed so the administrator knows why.
 */
#[Signature('risk:rescore {--campaign= : Score this campaign again, whatever its current score} {--sync : Call the risk service now instead of queueing} {--refresh : Rescore requests awaiting review whose model family or features changed}')]
#[Description('Score requests whose risk score is missing, pending or failed')]
class RescoreCampaigns extends Command
{
    public function handle(RiskScorer $scorer): int
    {
        if ($this->option('refresh')) {
            return $this->refresh($scorer, (bool) $this->option('sync'));
        }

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

    private function refresh(RiskScorer $scorer, bool $sync): int
    {
        $campaigns = Campaign::query()->where('status', Campaign::STATUS_SUBMITTED)->whereHas('financials')
            ->with(['financials', 'businessDetails', 'borrower.borrowerProfile', 'latestRiskScore'])->orderBy('id')->get();

        $rows = [];
        foreach ($campaigns as $campaign) {
            $family = RiskFeatures::familyFor($campaign);
            $before = $campaign->latestRiskScore;
            $score = $scorer->refreshIfChanged($campaign);
            if ($score !== null) {
                $score = $sync ? $scorer->attempt($score) : tap($score, fn (RiskScore $s) => ScoreCampaign::dispatch($s));
            }
            $note = match (true) {
                $score !== null => 'Rescored ('.($before?->model_family ?? 'none').' → '.$family.')',
                $campaign->borrower?->borrowerProfile?->isSme() && $family === RiskScore::FAMILY_INDIVIDUAL => 'Kept: submitted before PB-67, no employees or franchise answer',
                default => 'Unchanged',
            };
            $shown = $score ?? $before;
            $rows[] = [$campaign->id, mb_strimwidth($campaign->title, 0, 40, '…'), $family, $shown?->status ?? '—', $shown?->grade ?? '—', $note];
        }

        if ($rows === []) {
            $this->info('No request is awaiting review. Nothing to do.');

            return self::SUCCESS;
        }

        $this->table(['Campaign', 'Title', 'Family', 'Score', 'Grade', 'Note'], $rows);
        $this->info('Requests already approved, live or decided keep the score they were decided on.');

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
