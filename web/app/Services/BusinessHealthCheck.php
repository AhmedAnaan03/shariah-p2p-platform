<?php

namespace App\Services;

/**
 * The business health check on an SME financing request (PB-61): six plain rules about the
 * business, each giving pass, warning or flag and one sentence.
 *
 * Why it exists: the risk model assesses the borrower, not the business. It was trained on
 * personal loans with no turnover, trading history or sector, and within business loans its
 * AUC is only 0.58 (PB-22). So the business is assessed separately, by rules anyone can read,
 * and shown next to the model's grade as a second, independent opinion - never blended into it.
 *
 * Pure: no database, no clock, no config lookups. The thresholds come in through the
 * constructor (config/business_health.php in the app, literal arrays in the unit tests) and the
 * figures through run() (BusinessHealthInput builds them from a stored request). That is what
 * lets every threshold boundary be tested in isolation.
 *
 * The sentences quote ratios, never MVR amounts, so the same sentences can be shown to
 * investors without disclosing the business's figures. They never say "interest" or
 * "guaranteed", and for a Mudarabah never "owed", "instalment", "late" or "repayment".
 */
final class BusinessHealthCheck
{
    public const PASS = 'pass';

    public const WARNING = 'warning';

    public const FLAG = 'flag';

    /** Floating-point slack for "exactly on the threshold", which must pass. */
    private const EPSILON = 1e-9;

    private const DOCUMENT_NAMES = [
        'business_registration' => 'business registration',
        'financial_statement' => 'financial statements',
        'bank_statement' => 'bank statements for the last 3 months',
    ];

    /**
     * @param  array<string, mixed>  $config  config('business_health')
     */
    public function __construct(private readonly array $config) {}

    /**
     * @param array{
     *     mudarabah: bool,
     *     monthly_payment: float,
     *     monthly_profit: float,
     *     monthly_commitments: float,
     *     years_trading: int,
     *     revenue_latest: float,
     *     revenue_previous: float,
     *     sector: string,
     *     documents: array<string, bool>,
     * } $input
     * @return array{passed: int, total: int, checks: list<array{key: string, label: string, result: string, sentence: string}>}
     */
    public function run(array $input): array
    {
        $checks = [
            $this->cover($input),
            $this->yearsTrading($input['years_trading']),
            $this->revenueTrend($input['revenue_latest'], $input['revenue_previous']),
            $this->commitments($input['monthly_commitments'], $input['monthly_profit']),
            $this->documents($input['documents']),
            $this->sector($input['sector']),
        ];

        return [
            'passed' => count(array_filter($checks, fn (array $check) => $check['result'] === self::PASS)),
            'total' => count($checks),
            'checks' => $checks,
        ];
    }

    /**
     * Repayment cover (capacity cover for a Mudarabah): profit ÷ (new payment + commitments).
     *
     * @param  array<string, mixed>  $input
     */
    public function cover(array $input): array
    {
        $mudarabah = $input['mudarabah'];
        $label = $mudarabah ? 'Capacity cover' : 'Repayment cover';
        $payment = $mudarabah ? 'the planned monthly capital return' : 'the new monthly payment';
        $profit = (float) $input['monthly_profit'];
        $outgoings = (float) $input['monthly_payment'] + (float) $input['monthly_commitments'];
        ['pass' => $pass, 'warning' => $warning] = $this->config['repayment_cover'];

        if ($profit <= 0) {
            return self::check('cover', $label, self::FLAG, "The business reports no monthly profit, so nothing is left to cover {$payment} and existing commitments.");
        }

        $ratio = $profit / $outgoings;
        $times = self::times($ratio);
        $result = self::atLeast($ratio, $pass) ? self::PASS : (self::atLeast($ratio, $warning) ? self::WARNING : self::FLAG);
        $sentence = match ($result) {
            self::PASS => "Monthly profit covers {$payment} and existing commitments {$times} (at least ".self::times($pass).' passes).',
            self::WARNING => "Monthly profit covers {$payment} and existing commitments only {$times}, leaving little to spare (".self::times($pass).' or more passes).',
            self::FLAG => "Monthly profit covers only {$times} {$payment} and existing commitments: less than the full amount each month.",
        };

        return self::check('cover', $label, $result, $sentence, round($ratio, 2));
    }

    public function yearsTrading(int $years): array
    {
        ['pass' => $pass, 'warning' => $warning] = $this->config['years_trading'];
        $trading = $years === 1 ? '1 year' : "{$years} years";

        return match (true) {
            $years >= $pass => self::check('years_trading', 'Years trading', self::PASS, "The business has been trading for {$trading}."),
            $years >= $warning => self::check('years_trading', 'Years trading', self::WARNING, "The business has been trading for {$trading}, a short track record (at least {$pass} years passes)."),
            default => self::check('years_trading', 'Years trading', self::FLAG, 'The business has been trading for less than a year, so it has little track record to judge.'),
        };
    }

    public function revenueTrend(float $latest, float $previous): array
    {
        $band = (float) $this->config['revenue_trend']['flat_band'];
        $label = 'Revenue trend';

        if ($previous <= 0) {
            return $latest > 0
                ? self::check('revenue_trend', $label, self::PASS, 'Revenue grew: the business had none the year before.')
                : self::check('revenue_trend', $label, self::WARNING, 'The business reports no revenue in either of the last two years.');
        }

        $change = ($latest - $previous) / $previous;
        $percent = self::percent(abs($change));

        return match (true) {
            $change > $band + self::EPSILON => self::check('revenue_trend', $label, self::PASS, "Revenue grew by {$percent} over the last year.", round($change, 4)),
            $change >= -$band - self::EPSILON => self::check('revenue_trend', $label, self::PASS, 'Revenue was steady over the last year (within '.self::percent($band).').', round($change, 4)),
            default => self::check('revenue_trend', $label, self::WARNING, "Revenue fell by {$percent} over the last year.", round($change, 4)),
        };
    }

    public function commitments(float $commitments, float $profit): array
    {
        $label = 'Existing commitments';
        ['pass' => $pass, 'warning' => $warning] = $this->config['commitments_to_profit'];

        if ($commitments <= 0) {
            return self::check('commitments', $label, self::PASS, 'The business has no existing financing commitments.', 0.0);
        }
        if ($profit <= 0) {
            return self::check('commitments', $label, self::FLAG, 'The business has existing financing commitments but reports no monthly profit to meet them from.');
        }

        $share = $commitments / $profit;
        $percent = self::percent($share);

        return match (true) {
            self::atMost($share, $pass) => self::check('commitments', $label, self::PASS, "Existing financing commitments take {$percent} of monthly profit (up to ".self::percent($pass).' passes).', round($share, 4)),
            self::atMost($share, $warning) => self::check('commitments', $label, self::WARNING, "Existing financing commitments already take {$percent} of monthly profit.", round($share, 4)),
            default => self::check('commitments', $label, self::FLAG, "Existing financing commitments already take {$percent} of monthly profit, more than ".self::percent($warning).'.', round($share, 4)),
        };
    }

    /**
     * @param  array<string, bool>  $documents  which of the required documents are present
     */
    public function documents(array $documents): array
    {
        $missing = array_values(array_filter(
            $this->config['documents'],
            fn (string $type) => ! ($documents[$type] ?? false),
        ));

        if ($missing === []) {
            return self::check('documents', 'Documents', self::PASS, 'Business registration, financial statements and the last 3 months of bank statements are on file.');
        }

        $names = array_map(fn (string $type) => self::DOCUMENT_NAMES[$type] ?? $type, $missing);

        return self::check('documents', 'Documents', self::FLAG, 'Missing: '.self::sentenceList($names).'.');
    }

    public function sector(string $sector): array
    {
        $band = $this->config['sector_bands'][$sector] ?? 'medium';
        $result = $this->config['sector_results'][$band];
        $sentence = match ($band) {
            'lower' => 'The business is in a sector with lower exposure to outside shocks.',
            'medium' => 'The business is in a sector with medium exposure to outside shocks.',
            'higher' => 'The business is in a sector more exposed to seasons, weather or visitor numbers; worth checking how it handles a slow season.',
        };

        return self::check('sector', 'Sector', $result, $sentence);
    }

    /**
     * @return array{key: string, label: string, result: string, sentence: string, value: float|null}
     */
    private static function check(string $key, string $label, string $result, string $sentence, ?float $value = null): array
    {
        return ['key' => $key, 'label' => $label, 'result' => $result, 'sentence' => $sentence, 'value' => $value];
    }

    private static function atLeast(float $value, float $threshold): bool
    {
        return $value >= $threshold - self::EPSILON;
    }

    private static function atMost(float $value, float $threshold): bool
    {
        return $value <= $threshold + self::EPSILON;
    }

    private static function times(float $ratio): string
    {
        return number_format($ratio, 2).' times';
    }

    private static function percent(float $share): string
    {
        return rtrim(rtrim(number_format($share * 100, 1), '0'), '.').'%';
    }

    /**
     * @param  list<string>  $items
     */
    private static function sentenceList(array $items): string
    {
        $text = count($items) > 1 ? implode(', ', array_slice($items, 0, -1)).' and '.end($items) : $items[0];

        return ucfirst($text);
    }
}
