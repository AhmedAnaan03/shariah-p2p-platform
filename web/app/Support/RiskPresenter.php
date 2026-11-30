<?php

namespace App\Support;

use App\Models\Campaign;
use App\Models\RiskScore;

/**
 * What each role is shown about a request's risk (PB-26, PB-61). Every rule about who sees
 * what lives here, so the pages only lay it out and the tests check one place.
 *
 * - **Borrower** (their own request): the grade and the top factors as sentences. Housing and
 *   repayment burden are listed with their neutral description only, never as raising or
 *   lowering the risk: the borrower is never told their housing counted against them
 *   (PB-21-23 report notes, Limitations).
 * - **Admin**: everything - probability, grade, every factor with its sentence and the
 *   applicant's answer (`value`), the model
 *   version, whether the probability is above the model's review threshold, and any feature
 *   outside the training range - with the statement that the grade is advisory.
 * - **Investor**: the grade and the factors as four general groups (the request, financial
 *   capacity, credit history, stability), each raising or lowering the risk. No sentences, no
 *   values, no percentages (`shares` false) and no probability, so nothing reveals the borrower's personal credit details
 *   (data minimisation, docs/decisions.md 29 Nov 2026).
 *
 * A business-purpose request carries the caveat that the model is less reliable for business
 * financing, for every role. An SME request's model line reads "Owner risk (model)", and it is
 * shown next to "Business health (rules)" as two separate things.
 */
final class RiskPresenter
{
    /**
     * Shown under a business-purpose request's grade (PB-22: business-loan AUC 0.58).
     */
    public const BUSINESS_CAVEAT = 'Indicative only — the model is less reliable for business financing; this application also passed platform review';

    /**
     * The first half, for the borrower and the administrator before the review has happened.
     */
    public const BUSINESS_CAVEAT_BEFORE_REVIEW = 'Indicative only — the model is less reliable for business financing.';

    public const ADVISORY = 'Advisory only. The grade never rejects a request on its own: the decision is yours, and a request can be approved or rejected whatever its grade.';

    /**
     * At the saved decision threshold the model's precision is 0.21 and recall 0.52 (PB-22), so
     * being above it means "look closer", never "likely to default".
     */
    public const ABOVE_THRESHOLD = 'Above the model’s review threshold — look closer';

    public const BELOW_THRESHOLD = 'Below the model’s review threshold';

    /**
     * Factors a borrower is only ever shown with their neutral description.
     */
    public const NEUTRAL_FOR_BORROWER = ['home_ownership', 'repayment_burden'];

    /**
     * The four feature groups (risk-service/ml/dataset.py, FEATURES[...].group), copied on
     * purpose: RiskPresenterTest fails if a feature is missing.
     */
    public const GROUPS = [
        'term_months' => 'application',
        'purpose_group' => 'application',
        'loan_to_income' => 'repayment capacity',
        'repayment_burden' => 'repayment capacity',
        'dti' => 'repayment capacity',
        'emp_length_years' => 'stability',
        'home_ownership' => 'stability',
        'open_acc' => 'credit history',
        'delinq_2yrs' => 'credit history',
        'pub_rec' => 'credit history',
    ];

    /**
     * What investors see for each group: general, with no detail of the borrower's answers.
     */
    public const GROUP_LABELS = [
        'application' => 'The request: amount, period and purpose',
        'repayment capacity' => 'Financial capacity',
        'credit history' => 'Credit history',
        'stability' => 'Stability',
    ];

    /**
     * Plain labels for features named in an out-of-range flag (the v1.0.0 phrase map's labels).
     */
    private const LABELS = [
        'term_months' => 'Repayment period',
        'purpose_group' => 'Purpose of financing',
        'loan_to_income' => 'Amount against yearly income',
        'repayment_burden' => 'Repayment against monthly income',
        'dti' => 'Existing repayments',
        'emp_length_years' => 'Years in the job or business',
        'home_ownership' => 'Housing',
        'open_acc' => 'Open credit facilities',
        'delinq_2yrs' => 'Late payments, past 2 years',
        'pub_rec' => 'Judgments and written-off debts',
    ];

    private const MEANINGS = [
        'A' => 'Lowest risk',
        'B' => 'Low risk',
        'C' => 'Moderate risk',
        'D' => 'High risk',
        'E' => 'Highest risk',
    ];

    /**
     * @return array<string, mixed>
     */
    public static function forBorrower(Campaign $campaign): array
    {
        $risk = self::base($campaign, $campaign->latestRiskScore);
        $score = $campaign->latestRiskScore;
        if ($score?->isScored()) {
            $mudarabah = $campaign->isMudarabah();
            $factors = collect($score->top_factors ?? []);
            $risk['factors'] = $factors
                ->reject(fn (array $f) => in_array($f['feature'], self::NEUTRAL_FOR_BORROWER, true))
                ->map(fn (array $f) => self::factor($f, $mudarabah))->values()->all();
            $risk['considered'] = $factors
                ->filter(fn (array $f) => in_array($f['feature'], self::NEUTRAL_FOR_BORROWER, true))
                ->map(fn (array $f) => self::neutral($f, $mudarabah))->values()->all();
        }

        return [
            'risk' => $risk,
            'health' => self::health($campaign, figures: true),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function forAdmin(Campaign $campaign): array
    {
        $score = $campaign->latestRiskScore;
        $risk = self::base($campaign, $score);
        $risk['advisory'] = self::ADVISORY;
        $risk['attempts'] = $score?->attempts;
        $risk['error'] = $score?->status === RiskScore::STATUS_FAILED ? $score->error_message : null;

        if ($score?->isScored()) {
            $mudarabah = $campaign->isMudarabah();
            $risk['probability'] = round((float) $score->probability_of_default * 100, 1);
            $risk['probabilityLabel'] = $mudarabah
                ? 'Estimated chance the owner runs into financial difficulty'
                : 'Estimated chance of missed payments';
            $risk['threshold'] = $score->flagged ? self::ABOVE_THRESHOLD : self::BELOW_THRESHOLD;
            $risk['flagged'] = (bool) $score->flagged;
            // The admin also sees each factor's answer, next to its label (PB-26 plan).
            $risk['factors'] = collect($score->top_factors ?? [])->map(fn (array $f) => [
                ...self::factor($f, $mudarabah),
                'value' => array_key_exists('value', $f) ? self::plainValue($f['feature'], $f['value']) : null,
            ])->all();
            $risk['outOfRange'] = $score->out_of_range === null ? null : array_map(fn (array $flag) => [
                'label' => RiskWording::for(self::LABELS[$flag['feature']] ?? $flag['feature'], $mudarabah),
                'value' => self::plainValue($flag['feature'], $flag['value']),
                'reason' => $flag['reason'],
            ], $score->out_of_range);
            $risk['scoredAt'] = $score->scored_at?->toIso8601String();
        }

        return [
            'risk' => $risk,
            'health' => self::health($campaign, figures: true),
        ];
    }

    /**
     * Only for a listed (or once-listed) campaign, whose score is final: currentRiskScore.
     *
     * @return array<string, mixed>
     */
    public static function forInvestor(Campaign $campaign): array
    {
        $score = $campaign->currentRiskScore;
        $risk = self::base($campaign, $score);
        // An investor only sees campaigns that passed review, so the full caveat is true.
        $risk['caveat'] = $campaign->isBusinessPurpose() ? self::BUSINESS_CAVEAT : null;
        // The bars say only "raises" or "lowers": no percentages for investors.
        $risk['shares'] = false;

        if ($score?->isScored()) {
            $groups = [];
            foreach ($score->top_factors ?? [] as $factor) {
                $group = self::GROUPS[$factor['feature']] ?? null;
                if ($group !== null) {
                    $groups[$group] = ($groups[$group] ?? 0) + self::signedShare($factor);
                }
            }
            $risk['factors'] = collect($groups)
                ->sortByDesc(fn (float $effect) => abs($effect))
                ->map(fn (float $effect, string $group) => [
                    'label' => self::GROUP_LABELS[$group],
                    'effect' => round($effect, 1),
                    'direction' => $effect >= 0 ? 'raises' : 'lowers',
                ])->values()->all();
        }

        return [
            'risk' => $risk,
            'health' => self::health($campaign, figures: false),
        ];
    }

    /**
     * What every audience shares: the state, the grade, how it is framed, and the caveat.
     *
     * @return array<string, mixed>
     */
    private static function base(Campaign $campaign, ?RiskScore $score): array
    {
        $mudarabah = $campaign->isMudarabah();
        // The model assesses a person. For a business that person is the owner, so an SME's
        // grade is labelled as the owner's, next to the business's own health check.
        $owner = $mudarabah || (bool) $campaign->borrower?->borrowerProfile?->isSme();
        $reviewed = ! in_array($campaign->status, [Campaign::STATUS_SUBMITTED, Campaign::STATUS_REJECTED], true);
        $grade = $score?->isScored() ? $score->grade : null;

        return [
            'state' => match ($score?->status) {
                RiskScore::STATUS_SCORED => 'ready',
                RiskScore::STATUS_FAILED => 'failed',
                RiskScore::STATUS_PENDING => 'pending',
                default => 'pending',
            },
            // A score is on its way (a pending row with a job to work it out), so the page
            // checks back for it. A request never scored has no row and nothing to wait for.
            'queued' => $score?->status === RiskScore::STATUS_PENDING,
            'label' => $owner ? 'Owner risk (model)' : 'Risk grade (model)',
            'grade' => $grade,
            'meaning' => $grade ? self::meaning($grade, $mudarabah) : null,
            'description' => $mudarabah
                ? 'An AI-assisted estimate of the risk that the business owner runs into financial difficulty, from the owner’s own finances and credit history. It is not a forecast of the business’s profit.'
                : 'An AI-assisted estimate of the chance that the borrower misses payments, from their own finances and credit history.',
            'model' => $score?->isScored() ? $score->model_version : null,
            'caveat' => $campaign->isBusinessPurpose() ? ($reviewed ? self::BUSINESS_CAVEAT : self::BUSINESS_CAVEAT_BEFORE_REVIEW) : null,
            'factors' => [],
            'considered' => [],
            'shares' => true,
        ];
    }

    private static function meaning(string $grade, bool $mudarabah): string
    {
        $meaning = self::MEANINGS[$grade];

        return $mudarabah ? str_replace(' risk', ' owner risk', $meaning) : $meaning;
    }

    /**
     * A factor as the borrower and the admin see it: the label, the sentence and its effect as
     * a signed share of how far this application's score moved (positive raises the risk).
     *
     * @param  array<string, mixed>  $factor
     * @return array{label: string, phrase: string, effect: float, direction: string}
     */
    private static function factor(array $factor, bool $mudarabah): array
    {
        return [
            'label' => RiskWording::for($factor['label'], $mudarabah),
            'phrase' => RiskWording::for($factor['phrase'], $mudarabah),
            'effect' => round(self::signedShare($factor), 1),
            'direction' => $factor['direction'],
        ];
    }

    /**
     * @param  array<string, mixed>  $factor
     * @return array{label: string, phrase: string}
     */
    private static function neutral(array $factor, bool $mudarabah): array
    {
        // The neutral phrase, whatever sentence the score carried.
        $phrase = $factor['feature'] === 'home_ownership'
            ? 'Whether the borrower rents, owns, owns with a home loan, or lives in family housing.'
            : 'The monthly repayment compared with the borrower\'s monthly income.';

        return ['label' => RiskWording::for($factor['label'], $mudarabah), 'phrase' => RiskWording::for($phrase, $mudarabah)];
    }

    /**
     * The SHAP share in percent, positive when the factor raises the risk. Percentage points of
     * probability would be made up: SHAP works in log-odds and the probability is then
     * recalibrated, so the share of this application's movement is the honest measure.
     *
     * @param  array<string, mixed>  $factor
     */
    private static function signedShare(array $factor): float
    {
        $share = (float) ($factor['share'] ?? 0) * 100;

        return $factor['direction'] === 'lowers' ? -$share : $share;
    }

    private static function plainValue(string $feature, mixed $value): string
    {
        return match ($feature) {
            'term_months' => "{$value} months",
            'dti' => number_format((float) $value, 1).'% of income',
            'loan_to_income' => number_format((float) $value, 2).' × yearly income',
            'repayment_burden' => number_format((float) $value * 100, 1).'% of monthly income',
            'home_ownership' => ['OTHER' => 'Family home', 'RENT' => 'Rent', 'OWN' => 'Own', 'MORTGAGE' => 'Own with a home loan'][$value] ?? (string) $value,
            'purpose_group' => ucfirst((string) $value),
            'emp_length_years' => (int) $value >= 10 ? '10 or more years' : ((int) $value === 1 ? '1 year' : ((int) $value).' years'),
            'open_acc', 'delinq_2yrs', 'pub_rec' => (string) (int) $value,
            default => (string) $value,
        };
    }

    /**
     * The business health check, framed for display: "Business health (rules): 4 of 6 checks
     * passed" with a sentence per check. `figures` adds the ratio behind each check, which
     * investors don't get.
     *
     * @return array<string, mixed>|null
     */
    private static function health(Campaign $campaign, bool $figures): ?array
    {
        $result = BusinessHealthInput::resultFor($campaign);
        if ($result === null) {
            return null;
        }

        return [
            'label' => 'Business health (rules)',
            'summary' => "{$result['passed']} of {$result['total']} checks passed",
            'passed' => $result['passed'],
            'total' => $result['total'],
            'description' => 'Plain rules about the business itself (profit, trading history, revenue, commitments, documents and sector), separate from the model, which assesses the owner.',
            'checks' => array_map(fn (array $check) => [
                'key' => $check['key'],
                'label' => $check['label'],
                'result' => $check['result'],
                'sentence' => $check['sentence'],
                ...($figures ? ['value' => $check['value']] : []),
            ], $result['checks']),
        ];
    }
}
