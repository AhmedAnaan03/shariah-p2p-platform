<?php

namespace Tests\Unit;

use App\Services\BusinessHealthCheck;
use App\Support\RiskWording;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * PB-61: every threshold of the business health check, at, just above and just below each
 * boundary, with the real thresholds from config/business_health.php. The check is pure, so
 * no database or framework is needed.
 */
class BusinessHealthCheckTest extends TestCase
{
    private static function check(): BusinessHealthCheck
    {
        return new BusinessHealthCheck(require __DIR__.'/../../config/business_health.php');
    }

    /**
     * A healthy business: profit 20,000 against 4,000 + 2,000 of payments (cover 3.33).
     *
     * @return array<string, mixed>
     */
    private static function input(array $overrides = []): array
    {
        return array_merge([
            'mudarabah' => false,
            'monthly_payment' => 4_000.0,
            'monthly_profit' => 20_000.0,
            'monthly_commitments' => 2_000.0,
            'years_trading' => 5,
            'revenue_latest' => 900_000.0,
            'revenue_previous' => 800_000.0,
            'sector' => 'retail',
            'documents' => ['business_registration' => true, 'financial_statement' => true, 'bank_statement' => true],
        ], $overrides);
    }

    // ---- Repayment cover: profit ÷ (payment + commitments); >= 1.25 pass, >= 1.0 warning ----

    /**
     * Payment 800 + commitments 200 = 1,000 a month, so the profit is the cover ratio × 1,000.
     *
     * @return array<string, array{float, string}>
     */
    public static function covers(): array
    {
        return [
            'TC-61-01 well above 1.25' => [3000.0, 'pass'],
            'TC-61-02 exactly 1.25' => [1250.0, 'pass'],
            'TC-61-03 just below 1.25' => [1249.99, 'warning'],
            'TC-61-04 exactly 1.0' => [1000.0, 'warning'],
            'TC-61-05 just below 1.0' => [999.99, 'flag'],
            'TC-61-06 small profit' => [100.0, 'flag'],
            'TC-61-07 zero profit' => [0.0, 'flag'],
            'TC-61-08 a loss' => [-5000.0, 'flag'],
        ];
    }

    #[DataProvider('covers')]
    public function test_repayment_cover_boundaries(float $profit, string $expected): void
    {
        $result = self::check()->cover(self::input(['monthly_profit' => $profit, 'monthly_payment' => 800.0, 'monthly_commitments' => 200.0]));

        $this->assertSame('cover', $result['key']);
        $this->assertSame('Repayment cover', $result['label']);
        $this->assertSame($expected, $result['result']);
    }

    public function test_the_cover_sentence_gives_the_ratio_and_never_an_amount(): void
    {
        $result = self::check()->cover(self::input(['monthly_profit' => 1600.0, 'monthly_payment' => 800.0, 'monthly_commitments' => 200.0]));

        $this->assertSame('Monthly profit covers the new monthly payment and existing commitments 1.60 times (at least 1.25 times passes).', $result['sentence']);
        $this->assertSame(1.6, $result['value']);
        $this->assertStringNotContainsString('MVR', $result['sentence']);
    }

    public function test_a_mudarabah_has_capacity_cover_on_the_planned_capital_return(): void
    {
        $result = self::check()->cover(self::input(['mudarabah' => true, 'monthly_profit' => 1250.0, 'monthly_payment' => 800.0, 'monthly_commitments' => 200.0]));

        $this->assertSame('Capacity cover', $result['label']);
        $this->assertSame('pass', $result['result']);
        $this->assertStringContainsString('the planned monthly capital return', $result['sentence']);
        $this->assertSame([], RiskWording::bannedWordsIn($result['sentence'], RiskWording::MUDARABAH_BANNED));
    }

    // ---- Years trading: >= 2 pass, >= 1 warning, < 1 flag -----------------------------------

    /**
     * @return array<string, array{int, string}>
     */
    public static function years(): array
    {
        return [
            'TC-61-09 ten years' => [10, 'pass'],
            'TC-61-10 exactly 2' => [2, 'pass'],
            'TC-61-11 exactly 1' => [1, 'warning'],
            'TC-61-12 under a year (0)' => [0, 'flag'],
        ];
    }

    #[DataProvider('years')]
    public function test_years_trading_boundaries(int $years, string $expected): void
    {
        $this->assertSame($expected, self::check()->yearsTrading($years)['result']);
    }

    public function test_years_sentences(): void
    {
        $this->assertSame('The business has been trading for 1 year, a short track record (at least 2 years passes).', self::check()->yearsTrading(1)['sentence']);
        $this->assertSame('The business has been trading for less than a year, so it has little track record to judge.', self::check()->yearsTrading(0)['sentence']);
    }

    // ---- Revenue trend: within ±5% is flat (pass), growing passes, falling > 5% is a warning --

    /**
     * Previous year 100,000.
     *
     * @return array<string, array{float, string, string}>
     */
    public static function trends(): array
    {
        return [
            'TC-61-13 grew 20%' => [120_000.0, 'pass', 'Revenue grew by 20% over the last year.'],
            'TC-61-14 grew 5.01%' => [105_010.0, 'pass', 'Revenue grew by 5% over the last year.'],
            'TC-61-15 grew exactly 5% (flat)' => [105_000.0, 'pass', 'Revenue was steady over the last year (within 5%).'],
            'TC-61-16 unchanged' => [100_000.0, 'pass', 'Revenue was steady over the last year (within 5%).'],
            'TC-61-17 fell exactly 5% (flat)' => [95_000.0, 'pass', 'Revenue was steady over the last year (within 5%).'],
            'TC-61-18 fell 5.01%' => [94_990.0, 'warning', 'Revenue fell by 5% over the last year.'],
            'TC-61-19 fell 40%' => [60_000.0, 'warning', 'Revenue fell by 40% over the last year.'],
        ];
    }

    #[DataProvider('trends')]
    public function test_revenue_trend_boundaries(float $latest, string $expected, string $sentence): void
    {
        $result = self::check()->revenueTrend($latest, 100_000.0);

        $this->assertSame($expected, $result['result']);
        $this->assertSame($sentence, $result['sentence']);
    }

    public function test_a_falling_revenue_is_never_a_flag(): void
    {
        $this->assertSame('warning', self::check()->revenueTrend(1.0, 100_000.0)['result']);
    }

    public function test_revenue_with_no_previous_year(): void
    {
        $this->assertSame('pass', self::check()->revenueTrend(50_000.0, 0.0)['result']);
        $this->assertSame('warning', self::check()->revenueTrend(0.0, 0.0)['result']);
    }

    // ---- Existing commitments ÷ profit: <= 30% pass, <= 50% warning, > 50% flag -------------

    /**
     * Profit 10,000.
     *
     * @return array<string, array{float, string}>
     */
    public static function commitments(): array
    {
        return [
            'TC-61-20 none' => [0.0, 'pass'],
            'TC-61-21 20%' => [2_000.0, 'pass'],
            'TC-61-22 exactly 30%' => [3_000.0, 'pass'],
            'TC-61-23 just over 30%' => [3_001.0, 'warning'],
            'TC-61-24 exactly 50%' => [5_000.0, 'warning'],
            'TC-61-25 just over 50%' => [5_001.0, 'flag'],
            'TC-61-26 more than the profit' => [15_000.0, 'flag'],
        ];
    }

    #[DataProvider('commitments')]
    public function test_commitments_boundaries(float $commitments, string $expected): void
    {
        $this->assertSame($expected, self::check()->commitments($commitments, 10_000.0)['result']);
    }

    public function test_commitments_without_profit_are_a_flag_and_none_are_a_pass(): void
    {
        $this->assertSame('flag', self::check()->commitments(500.0, 0.0)['result']);
        $this->assertSame('pass', self::check()->commitments(0.0, -2_000.0)['result']);
    }

    // ---- Documents: all three pass, any missing is a flag -----------------------------------

    public function test_all_documents_pass(): void
    {
        $this->assertSame('pass', self::check()->documents(['business_registration' => true, 'financial_statement' => true, 'bank_statement' => true])['result']);
    }

    /**
     * @return array<string, array{array<string, bool>, string}>
     */
    public static function missingDocuments(): array
    {
        return [
            'TC-61-27 no bank statements' => [['business_registration' => true, 'financial_statement' => true, 'bank_statement' => false], 'Missing: Bank statements for the last 3 months.'],
            'TC-61-28 two missing' => [['business_registration' => false, 'financial_statement' => true, 'bank_statement' => false], 'Missing: Business registration and bank statements for the last 3 months.'],
            'TC-61-29 nothing on file' => [[], 'Missing: Business registration, financial statements and bank statements for the last 3 months.'],
        ];
    }

    #[DataProvider('missingDocuments')]
    public function test_a_missing_document_is_a_flag(array $documents, string $sentence): void
    {
        $result = self::check()->documents($documents);

        $this->assertSame('flag', $result['result']);
        $this->assertSame($sentence, $result['sentence']);
    }

    // ---- Sector: lower and medium pass, higher is a warning, never a flag -------------------

    /**
     * @return array<string, array{string, string}>
     */
    public static function sectors(): array
    {
        return [
            'TC-61-30 health (lower)' => ['health', 'pass'],
            'TC-61-31 retail (medium)' => ['retail', 'pass'],
            'TC-61-32 tourism (higher)' => ['tourism', 'warning'],
            'TC-61-33 fisheries (higher)' => ['fisheries', 'warning'],
            'TC-61-34 an unknown sector counts as medium' => ['space_mining', 'pass'],
            // PB-32: the three sectors added for the Shariah rules are all in the higher band.
            'TC-32-U01 alcohol and tobacco (higher)' => ['alcohol_tobacco', 'warning'],
            'TC-32-U02 conventional banking and insurance (higher)' => ['conventional_finance', 'warning'],
            'TC-32-U03 gambling and adult entertainment (higher)' => ['gambling_adult_entertainment', 'warning'],
        ];
    }

    #[DataProvider('sectors')]
    public function test_sector_bands(string $sector, string $expected): void
    {
        $this->assertSame($expected, self::check()->sector($sector)['result']);
    }

    public function test_no_sector_ever_flags(): void
    {
        $config = require __DIR__.'/../../config/business_health.php';
        foreach (array_keys($config['sector_bands']) as $sector) {
            $this->assertNotSame('flag', self::check()->sector($sector)['result'], $sector);
        }
    }

    // ---- The whole check ---------------------------------------------------------------------

    public function test_a_healthy_business_passes_all_six(): void
    {
        $result = self::check()->run(self::input());

        $this->assertSame(6, $result['total']);
        $this->assertSame(6, $result['passed']);
        $this->assertSame(['cover', 'years_trading', 'revenue_trend', 'commitments', 'documents', 'sector'], array_column($result['checks'], 'key'));
    }

    public function test_only_passes_are_counted(): void
    {
        // Tourism (warning), falling revenue (warning), no bank statements (flag): 3 of 6.
        $result = self::check()->run(self::input([
            'sector' => 'tourism',
            'revenue_latest' => 600_000.0,
            'documents' => ['business_registration' => true, 'financial_statement' => true, 'bank_statement' => false],
        ]));

        $this->assertSame(3, $result['passed']);
        $this->assertSame(['pass', 'pass', 'warning', 'pass', 'flag', 'warning'], array_column($result['checks'], 'result'));
    }

    public function test_thresholds_come_from_the_config_passed_in(): void
    {
        $config = require __DIR__.'/../../config/business_health.php';
        $config['repayment_cover'] = ['pass' => 2.0, 'warning' => 1.5];

        $result = (new BusinessHealthCheck($config))->cover(self::input(['monthly_profit' => 1600.0, 'monthly_payment' => 800.0, 'monthly_commitments' => 200.0]));
        $this->assertSame('warning', $result['result']);
    }

    public function test_no_sentence_uses_a_word_shariah_mode_forbids(): void
    {
        $check = self::check();
        $sentences = [];
        foreach ([true, false] as $mudarabah) {
            foreach ([3000.0, 1100.0, 500.0, -1.0] as $profit) {
                $sentences[] = $check->cover(self::input(['mudarabah' => $mudarabah, 'monthly_profit' => $profit, 'monthly_payment' => 800.0, 'monthly_commitments' => 200.0]))['sentence'];
            }
        }
        foreach ([0, 1, 5] as $years) {
            $sentences[] = $check->yearsTrading($years)['sentence'];
        }
        foreach ([120_000.0, 100_000.0, 50_000.0] as $latest) {
            $sentences[] = $check->revenueTrend($latest, 100_000.0)['sentence'];
        }
        foreach ([0.0, 2_000.0, 4_000.0, 9_000.0] as $commitments) {
            $sentences[] = $check->commitments($commitments, 10_000.0)['sentence'];
        }
        $sentences[] = $check->documents([])['sentence'];
        foreach (['health', 'retail', 'tourism'] as $sector) {
            $sentences[] = $check->sector($sector)['sentence'];
        }

        foreach ($sentences as $sentence) {
            $this->assertSame([], RiskWording::bannedWordsIn($sentence, RiskWording::SHARIAH_BANNED), $sentence);
            $this->assertStringNotContainsString('MVR', $sentence);
        }
    }
}
