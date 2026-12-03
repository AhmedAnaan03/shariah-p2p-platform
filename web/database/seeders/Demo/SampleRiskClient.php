<?php

namespace Database\Seeders\Demo;

use App\Services\RiskServiceClient;
use Database\Factories\RiskScoreFactory;

/**
 * A stand-in for the risk service where none runs (PB-46): the screenshot and accessibility
 * database (ScreenshotSeeder) and the seed test, which CI runs without Flask. It answers in the
 * shape POST /score returns, with a grade from a simple, fixed rule on the same features, so
 * the pages have grades of every kind to show. It is a sample, not the model: the real demo
 * (`php artisan demo:reset`) refuses to seed without the real service.
 */
class SampleRiskClient extends RiskServiceClient
{
    /** The model's grade cut-offs (risk-service/models/v1.0.0/metadata.json). */
    private const CUTOFFS = ['A' => 0.10, 'B' => 0.135, 'C' => 0.17, 'D' => 0.24];

    public function health(): ?array
    {
        return ['status' => 'ok', 'model_version' => '1.0.0'];
    }

    public function score(array $features): array
    {
        return self::responseFor($features);
    }

    /**
     * What the sample answers for a set of features, also used to fake POST /score in tests.
     *
     * @param  array<string, mixed>  $features
     * @return array<string, mixed>
     */
    public static function responseFor(array $features): array
    {
        $probability = 0.03
            + 0.45 * (float) $features['repayment_burden']
            + 0.002 * (float) $features['dti']
            + ['business' => 0.08, 'education' => 0.05, 'personal' => 0.0][$features['purpose_group']]
            + ((int) $features['term_months'] >= 60 ? 0.08 : 0.0)
            + 0.03 * (int) $features['delinq_2yrs']
            + ($features['home_ownership'] === 'RENT' ? 0.02 : 0.0);
        $probability = round(min(0.95, $probability), 4);

        $grade = 'E';
        foreach (self::CUTOFFS as $candidate => $below) {
            if ($probability < $below) {
                $grade = $candidate;
                break;
            }
        }

        return [
            'probability_of_default' => $probability,
            'grade' => $grade,
            'flagged' => $probability >= 0.2,
            'model_version' => '1.0.0',
            'top_factors' => RiskScoreFactory::factors(),
            'out_of_range' => null,
        ];
    }
}
