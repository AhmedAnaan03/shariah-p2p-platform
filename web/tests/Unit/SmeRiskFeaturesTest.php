<?php

namespace Tests\Unit;

use App\Support\RiskFeatures;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * PB-67: the web app builds the business-loan model's features exactly as the risk service's
 * own mapping does. Both sides read one shared fixture,
 * risk-service/tests/fixtures/sme_feature_parity.json (as PB-25 did for the LendingClub
 * model), and the MVR rate comes from one file, risk-service/ml/sme/platform.json.
 *
 * Extends the Laravel TestCase only for config(); no database.
 */
class SmeRiskFeaturesTest extends TestCase
{
    private const FIXTURE = __DIR__.'/../../../risk-service/tests/fixtures/sme_feature_parity.json';

    private const PLATFORM = __DIR__.'/../../../risk-service/ml/sme/platform.json';

    /**
     * @return array<string, mixed>
     */
    private static function fixture(): array
    {
        return json_decode((string) file_get_contents(self::FIXTURE), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, mixed>}>
     */
    public static function requests(): array
    {
        $cases = [];
        foreach (self::fixture()['requests'] as $case) {
            $cases["TC-67-P01 {$case['name']}"] = [$case['request'], $case['expected_features']];
        }

        return $cases;
    }

    #[DataProvider('requests')]
    public function test_the_features_are_the_shared_fixtures(array $request, array $expected): void
    {
        $actual = RiskFeatures::smeFromValues($request);

        $this->assertSame(array_keys($expected), array_keys($actual), 'Same names, in the model’s order.');
        $this->assertSame($expected['sector'], $actual['sector']);
        $this->assertSame($expected['new_business'], $actual['new_business']);
        $this->assertSame($expected['employees'], $actual['employees']);
        $this->assertSame($expected['franchise'], $actual['franchise']);
        // The same IEEE division on both sides, so the dollars agree to the last bit.
        $this->assertSame((float) $expected['amount_usd'], $actual['amount_usd']);
    }

    public function test_tc_67_p02_the_rate_comes_from_the_file_the_service_reads(): void
    {
        $platform = json_decode((string) file_get_contents(self::PLATFORM), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame(15.42, config('risk.sme.mvr_per_usd'));
        $this->assertSame((float) $platform['mvr_per_usd'], config('risk.sme.mvr_per_usd'));
        $this->assertSame(self::fixture()['mvr_per_usd'], config('risk.sme.mvr_per_usd'));
    }

    /**
     * @return array<string, array{int, int}>
     */
    public static function yearsTrading(): array
    {
        return [
            'TC-67-P03 0 years is new' => [0, 1],
            'TC-67-P04 2 years is new' => [2, 1],
            'TC-67-P05 3 years is established' => [3, 0],
        ];
    }

    #[DataProvider('yearsTrading')]
    public function test_a_business_trading_two_years_or_less_is_new(int $years, int $new): void
    {
        $features = RiskFeatures::smeFromValues(['sector' => 'retail', 'years_operating' => $years, 'amount_requested' => '50000.00', 'employees' => 3, 'is_franchise' => false]);

        $this->assertSame($new, $features['new_business']);
    }

    public function test_tc_67_p06_mal_or_atoll_is_never_sent(): void
    {
        $this->assertSame(['sector', 'new_business', 'amount_usd', 'employees', 'franchise'], RiskFeatures::SME_NAMES);
        $this->assertNotContains('urban', RiskFeatures::SME_NAMES);
    }

    public function test_tc_67_p07_the_names_match_the_services_validation(): void
    {
        // risk-service/app/sme_validation.py lists the features it accepts, in this order.
        $python = (string) file_get_contents(__DIR__.'/../../../risk-service/app/sme_validation.py');
        preg_match_all('/^    "([a-z_]+)": \("/m', $python, $matches);

        $this->assertSame(RiskFeatures::SME_NAMES, $matches[1]);
    }
}
