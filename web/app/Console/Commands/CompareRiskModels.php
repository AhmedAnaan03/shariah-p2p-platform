<?php

namespace App\Console\Commands;

use App\Exceptions\RiskServiceRejected;
use App\Exceptions\RiskServiceUnavailable;
use App\Models\Campaign;
use App\Models\RiskScore;
use App\Services\RiskServiceClient;
use App\Support\RiskFeatures;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/**
 * PB-67 follow-up: put every SME request to both models and write the two answers side by side,
 * for the report. Read-only: it calls the risk service through RiskServiceClient and never
 * through RiskScorer, so no risk_scores row (or anything else) is written; the only output is the
 * CSV file and the table printed here.
 *
 *   php artisan risk:compare-models
 *   php artisan risk:compare-models --output=/tmp/comparison.csv
 *
 * The LendingClub model gets the request's own finances (RiskFeatures::forIndividual), exactly
 * what it was sent for SME requests before PB-67; the business-loan model gets the five
 * business features (RiskFeatures::forSme). A request submitted before PB-67 has no employees or
 * franchise answer, so it gets the LendingClub answer only.
 *
 * The demo requests are made up, so this shows how differently the two models behave on the
 * same requests, not which one is more accurate: accuracy is the holdout result in PB-66.
 */
#[Signature('risk:compare-models {--output= : Where to write the CSV (default docs/report-notes/evidence/PB-67-model-comparison.csv)}')]
#[Description('Score every SME request with both models and write the comparison to a CSV, without saving anything')]
class CompareRiskModels extends Command
{
    public const HEADER = [
        'reference', 'sector', 'amount_mvr',
        'lendingclub_probability', 'lendingclub_grade', 'sme_probability', 'sme_grade', 'grade_change',
        'lendingclub_out_of_range', 'sme_below_training_range', 'sme_sector_not_assessed', 'note',
    ];

    public const SAME = 'same';

    public const HIGHER = 'higher risk with the business model';

    public const LOWER = 'lower risk with the business model';

    public static function defaultOutput(): string
    {
        return dirname(base_path()).'/docs/report-notes/evidence/PB-67-model-comparison.csv';
    }

    public function handle(RiskServiceClient $client): int
    {
        $campaigns = Campaign::query()
            ->whereHas('borrower.borrowerProfile', fn ($q) => $q->where('borrower_type', 'sme'))
            ->whereHas('financials')
            ->with(['financials', 'businessDetails', 'borrower.borrowerProfile'])
            ->orderBy('id')->get();

        if ($campaigns->isEmpty()) {
            $this->info('There are no SME requests to compare.');

            return self::SUCCESS;
        }

        $rows = $campaigns->map(fn (Campaign $campaign) => $this->compare($client, $campaign));
        $path = $this->option('output') ?: self::defaultOutput();
        $this->write($path, $rows);

        $this->table(['Reference', 'LendingClub', 'Business model', 'Change', 'Note'], $rows->map(fn (array $row) => [
            $row['reference'], $row['lendingclub_grade'] ?: '—', $row['sme_grade'] ?: '—', $row['grade_change'], $row['note'],
        ])->all());
        foreach (self::summary($rows) as $line) {
            $this->line($line);
        }
        $this->info("Written to {$path}. Nothing was saved to the database.");

        return $rows->contains(fn (array $row) => str_starts_with($row['note'], 'Not scored')) ? self::FAILURE : self::SUCCESS;
    }

    /**
     * One CSV row: both models' answers for one request.
     *
     * @return array<string, string>
     */
    private function compare(RiskServiceClient $client, Campaign $campaign): array
    {
        $details = $campaign->businessDetails;
        $row = array_fill_keys(self::HEADER, '');
        $row['reference'] = $campaign->ref;
        $row['sector'] = (string) ($details?->sector ?? $campaign->borrower?->borrowerProfile?->sector);
        $row['amount_mvr'] = number_format((float) $campaign->amount_requested, 2, '.', '');

        $notes = [];
        $lendingClub = $this->score($client, RiskFeatures::forIndividual($campaign), RiskScore::FAMILY_INDIVIDUAL, $notes);
        if ($lendingClub !== null) {
            $row['lendingclub_probability'] = number_format($lendingClub['probability_of_default'], 4, '.', '');
            $row['lendingclub_grade'] = $lendingClub['grade'];
            $row['lendingclub_out_of_range'] = implode(';', array_column($lendingClub['out_of_range'] ?? [], 'feature'));
        }

        if (RiskFeatures::familyFor($campaign) === RiskScore::FAMILY_SME) {
            $sme = $this->score($client, RiskFeatures::forSme($campaign), RiskScore::FAMILY_SME, $notes);
            if ($sme !== null) {
                $codes = array_column($sme['indicative'] ?? [], 'code');
                $row['sme_probability'] = number_format($sme['probability_of_default'], 4, '.', '');
                $row['sme_grade'] = $sme['grade'];
                $row['sme_below_training_range'] = in_array(RiskScore::BELOW_TRAINING_RANGE, $codes, true) ? 'yes' : 'no';
                $row['sme_sector_not_assessed'] = in_array(RiskScore::SECTOR_NOT_ASSESSED, $codes, true) ? 'yes' : 'no';
            }
        } else {
            $notes[] = 'No employees or franchise answer (submitted before PB-67), so not put to the business model';
        }

        $row['grade_change'] = self::change($row['lendingclub_grade'], $row['sme_grade']);
        $row['note'] = implode('. ', $notes);

        return $row;
    }

    /**
     * @param  array<string, int|float|string>  $features
     * @param  list<string>  $notes
     * @return array<string, mixed>|null
     */
    private function score(RiskServiceClient $client, array $features, string $family, array &$notes): ?array
    {
        try {
            return $client->score($features, $family);
        } catch (RiskServiceUnavailable|RiskServiceRejected $e) {
            $notes[] = "Not scored by the {$family} model: ".$e->getMessage();

            return null;
        }
    }

    /**
     * Grades run from A (lowest estimated risk) to E, so a later letter is higher risk.
     */
    public static function change(string $lendingClub, string $sme): string
    {
        if ($lendingClub === '' || $sme === '') {
            return '';
        }
        $difference = array_search($sme, RiskScore::GRADES, true) - array_search($lendingClub, RiskScore::GRADES, true);

        return match (true) {
            $difference === 0 => self::SAME,
            $difference > 0 => self::HIGHER,
            default => self::LOWER,
        };
    }

    /**
     * @param  Collection<int, array<string, string>>  $rows
     * @return list<string>
     */
    public static function summary(Collection $rows): array
    {
        $compared = $rows->filter(fn (array $row) => $row['grade_change'] !== '');
        $count = fn (string $change) => $compared->where('grade_change', $change)->count();

        return [
            "Compared {$compared->count()} of {$rows->count()} SME requests.",
            'Same grade: '.$count(self::SAME).'; higher risk with the business model: '.$count(self::HIGHER).'; lower risk with the business model: '.$count(self::LOWER).'.',
        ];
    }

    /**
     * @param  Collection<int, array<string, string>>  $rows
     */
    private function write(string $path, Collection $rows): void
    {
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }
        $file = fopen($path, 'w');
        fputcsv($file, self::HEADER, escape: '');
        foreach ($rows as $row) {
            fputcsv($file, array_values($row), escape: '');
        }
        fclose($file);
    }
}
