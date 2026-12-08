<?php

namespace Database\Seeders\Demo;

use App\Models\RiskScore;
use App\Services\RiskServiceClient;
use Database\Factories\RiskScoreFactory;

/**
 * A stand-in for the risk service where none runs (PB-46): the screenshot and accessibility
 * database (ScreenshotSeeder) and the seed test, which CI runs without Flask. It answers in the
 * shape POST /score returns, with a grade from a simple, fixed rule on the same features, so
 * the pages have grades of every kind to show. PB-67: an SME's features get an answer shaped
 * like POST /score/sme's instead. It is a sample, not the model: the real demo
 * (`php artisan demo:reset`) refuses to seed without the real service.
 */
class SampleRiskClient extends RiskServiceClient
{
    /** The model's grade cut-offs (risk-service/models/v1.0.0/metadata.json). */
    private const CUTOFFS = ['A' => 0.10, 'B' => 0.135, 'C' => 0.17, 'D' => 0.24];

    /** PB-67: the business-loan model's pooled sectors (risk-service ml/sme/dataset.py). */
    private const POOLED = ['agriculture', 'fisheries', 'gambling_adult_entertainment'];

    public function health(): ?array
    {
        return ['status' => 'ok', 'model_version' => '1.0.0'];
    }

    public function score(array $features, string $family = RiskScore::FAMILY_INDIVIDUAL): array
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
        if (array_key_exists('amount_usd', $features)) {
            return self::smeResponseFor($features);
        }
        $probability = 0.03
            + 0.45 * (float) $features['repayment_burden']
            + 0.003 * (float) $features['dti']
            + ['business' => 0.08, 'education' => 0.08, 'personal' => 0.0][$features['purpose_group']]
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

    /**
     * PB-67: what the sample answers for an SME's request, in the shape POST /score/sme returns,
     * with the indicative reasons the real service would give.
     *
     * @param  array<string, mixed>  $features
     * @return array<string, mixed>
     */
    public static function smeResponseFor(array $features): array
    {
        $pooled = in_array($features['sector'], self::POOLED, true);
        $probability = round(0.05
            + 0.06 * (int) $features['new_business']
            + ((float) $features['amount_usd'] >= 25_000 ? 0.05 : 0.0)
            + ((int) $features['employees'] < 3 ? 0.05 : 0.0)
            + ((int) $features['employees'] >= 10 ? 0.03 : 0.0)
            + ($pooled ? 0.04 : 0.0)
            - 0.02 * (int) $features['franchise'], 4);

        $grade = 'E';
        foreach (self::CUTOFFS as $candidate => $below) {
            if ($probability < $below) {
                $grade = $candidate;
                break;
            }
        }
        $indicative = [];
        if ((float) $features['amount_usd'] < 8000) {
            $indicative[] = ['code' => RiskScore::BELOW_TRAINING_RANGE, 'min_amount_mvr' => 123_360];
        }
        if ($pooled) {
            $indicative[] = ['code' => RiskScore::SECTOR_NOT_ASSESSED];
        }

        return [
            'probability_of_default' => $probability,
            'grade' => $grade,
            'flagged' => $probability >= 0.1663,
            'model_version' => '1.0.0',
            'model_family' => RiskScore::FAMILY_SME,
            'top_factors' => RiskScoreFactory::smeFactors($pooled),
            'out_of_range' => [],
            'indicative' => $indicative,
        ];
    }
}
