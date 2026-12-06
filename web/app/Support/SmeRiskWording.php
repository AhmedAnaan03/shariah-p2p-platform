<?php

namespace App\Support;

use App\Models\BorrowerProfile;
use App\Models\RiskScore;

/**
 * The wording around a business-loan model grade (PB-67): its factors, labels and the
 * "indicative only" notices, for every role and contract.
 *
 * Why not the model's own sentences? The business-loan model (PB-66) has no monotone
 * constraint, so a factor's direction on one request says nothing about bigger or smaller
 * values in general. The phrase map saved with the model words the amount by its direction
 * ("the amount requested is large, and larger business financing was repaid more often"),
 * which can be wrong for the request on the page. So, as RiskWording does for a Mudarabah,
 * the page words each factor here and the model's files stay as they shipped:
 *
 * - amount and employees say only which way they moved this estimate;
 * - new business and franchise state the request's own answer, then the direction, so the
 *   sentence can never contradict the answer;
 * - a pooled sector says it was not assessed, never that it raised or lowered anything.
 *
 * Every sentence is written for both contracts at once: no "repaid", "late", "default",
 * "interest" or "guarantee", so a Murabahah and a Mudarabah page show the same words.
 * RiskWordingTest runs all of them through RiskWording::bannedWordsIn for both lists.
 */
final class SmeRiskWording
{
    public const LABELS = [
        'sector' => 'Business sector',
        'new_business' => 'New business',
        'amount_usd' => 'Amount requested',
        'employees' => 'Number of employees',
        'franchise' => 'Franchise',
    ];

    public const NOT_ASSESSED = 'not_assessed';

    public const NOT_ASSESSED_PHRASE = 'Sector not assessed: too few comparable loans in the training data.';

    /**
     * Every sentence by feature and direction; the yes/no features also by the answer.
     */
    public const PHRASES = [
        'sector' => [
            'raises' => 'The business’s sector raises the estimated risk: businesses in it ran into difficulty more often in the training data.',
            'lowers' => 'The business’s sector lowers the estimated risk: businesses in it ran into difficulty less often in the training data.',
        ],
        'amount_usd' => [
            'raises' => 'The amount requested raises the estimated risk.',
            'lowers' => 'The amount requested lowers the estimated risk.',
        ],
        'employees' => [
            'raises' => 'The number of employees raises the estimated risk.',
            'lowers' => 'The number of employees lowers the estimated risk.',
        ],
        'new_business' => [
            'yes' => [
                'raises' => 'The business is new (trading for two years or less), and this raises the estimated risk.',
                'lowers' => 'The business is new (trading for two years or less), and this lowers the estimated risk.',
            ],
            'no' => [
                'raises' => 'The business is established (trading for more than two years), and this raises the estimated risk.',
                'lowers' => 'The business is established (trading for more than two years), and this lowers the estimated risk.',
            ],
        ],
        'franchise' => [
            'yes' => [
                'raises' => 'The business is part of a franchise, and this raises the estimated risk.',
                'lowers' => 'The business is part of a franchise, and this lowers the estimated risk.',
            ],
            'no' => [
                'raises' => 'The business is not part of a franchise, and this raises the estimated risk.',
                'lowers' => 'The business is not part of a franchise, and this lowers the estimated risk.',
            ],
        ],
    ];

    /**
     * The grade's label and what it is.
     */
    public const LABEL = 'Business risk (model)';

    public const DESCRIPTION = 'An AI-assisted estimate of the risk that the business runs into financial difficulty, from its sector, how long it has traded, its number of employees, whether it is a franchise and the amount requested. The model learned from US small-business loans.';

    public const NOTICE_TITLE = 'Indicative only';

    /**
     * A factor's sentence. `value` is the request's answer as the model saw it.
     */
    public static function phrase(string $feature, string $direction, mixed $value): string
    {
        if ($direction === self::NOT_ASSESSED) {
            return self::NOT_ASSESSED_PHRASE;
        }
        $phrases = self::PHRASES[$feature] ?? null;
        if ($phrases === null) {
            return '';
        }
        if (in_array($feature, ['new_business', 'franchise'], true)) {
            $phrases = $phrases[(float) $value >= 0.5 ? 'yes' : 'no'];
        }

        return $phrases[$direction] ?? '';
    }

    public static function label(string $feature): string
    {
        return self::LABELS[$feature] ?? $feature;
    }

    /**
     * The request's answer, for the administrator: "USD 32,425 (MVR 500,000)", "5 employees".
     */
    public static function value(string $feature, mixed $value): string
    {
        return match ($feature) {
            'sector' => BorrowerProfile::SECTORS[$value] ?? (string) $value,
            'amount_usd' => 'USD '.number_format((float) $value).' (MVR '.number_format((float) $value * (float) config('risk.sme.mvr_per_usd')).')',
            'employees' => KycFields::employeesLabel((int) $value),
            'new_business' => (float) $value >= 0.5 ? 'Yes, trading two years or less' : 'No, trading more than two years',
            'franchise' => (float) $value >= 0.5 ? 'Yes' : 'No',
            default => (string) $value,
        };
    }

    /**
     * Why the grade is only indicative, in words, one sentence per reason the service gave.
     * Every role sees them: they say nothing about the borrower that the page doesn't already.
     *
     * @param  list<array<string, mixed>>|null  $reasons
     * @return list<array{code: string, title: string, text: string}>
     */
    public static function notices(?array $reasons): array
    {
        $notices = [];
        foreach ($reasons ?? [] as $reason) {
            $text = match ($reason['code'] ?? null) {
                RiskScore::BELOW_TRAINING_RANGE => self::belowRange((int) ($reason['min_amount_mvr'] ?? 0)),
                RiskScore::SECTOR_NOT_ASSESSED => 'The sector was not assessed: the training data had too few comparable loans, so the grade is worked out as for a business like this one in an average sector.',
                default => null,
            };
            if ($text !== null) {
                $notices[] = ['code' => $reason['code'], 'title' => self::NOTICE_TITLE, 'text' => $text];
            }
        }

        return $notices;
    }

    public static function belowRange(int $minimumMvr): string
    {
        return 'The amount requested is below MVR '.number_format($minimumMvr).', the smallest financing the model learned from, so this grade is an estimate from larger loans.';
    }

    /**
     * Every sentence this class can show, for the wording tests.
     *
     * @return list<string>
     */
    public static function allText(): array
    {
        $text = [self::LABEL, self::DESCRIPTION, self::NOTICE_TITLE, self::NOT_ASSESSED_PHRASE, ...array_values(self::LABELS)];
        $phrases = self::PHRASES;
        array_walk_recursive($phrases, function (string $sentence) use (&$text) {
            $text[] = $sentence;
        });
        foreach (self::notices([['code' => RiskScore::BELOW_TRAINING_RANGE, 'min_amount_mvr' => 123_360], ['code' => RiskScore::SECTOR_NOT_ASSESSED]]) as $notice) {
            $text[] = $notice['text'];
        }

        return $text;
    }
}
