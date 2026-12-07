<?php

namespace Tests\Feature\Landing;

use App\Http\Controllers\LandingController;
use App\Models\Campaign;
use App\Support\RiskWording;
use App\Support\ScheduleGenerator;
use Tests\TestCase;

/**
 * PB-67 follow-up: the landing page's "Two modes" section. Its MVR 50,000 example must match what
 * the platform really works out and shows: the schedule (ScheduleGenerator) and the contract
 * page's terms (Campaign::termsForDisplay). Its wording passes the same lint as the rest of the
 * page (LandingWordingTest runs every Shariah-mode string; this checks the section on its own too).
 */
class LandingModesTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private static function modes(string $mode): array
    {
        return LandingWordingTest::resolve(LandingController::copy(), $mode)['modes'];
    }

    private static function mvr(int $cents): string
    {
        return 'MVR '.number_format($cents / 100, 2);
    }

    private static function campaign(array $terms): Campaign
    {
        return (new Campaign)->forceFill(['amount_requested' => '50000.00', 'tenure_months' => 12, ...$terms]);
    }

    public function test_tc_67_m01_the_conventional_example_is_the_real_amortised_schedule(): void
    {
        [$capital, $interest] = ScheduleGenerator::amortised(5_000_000, 8.0, 12);
        $first = self::mvr($capital[0] + $interest[0]);
        $last = self::mvr($capital[11] + $interest[11]);
        $total = self::mvr(array_sum($interest));

        $this->assertSame(['MVR 4,349.42', 'MVR 4,349.44', 'MVR 2,193.06'], [$first, $last, $total]);
        foreach (['conventional', 'shariah'] as $mode) {
            $example = self::modes($mode)['conventional']['example'];
            $this->assertStringContainsString("8.0% a year: 12 monthly instalments of {$first} (the last {$last})", $example);
            $this->assertStringContainsString($total, $example);
        }
        $terms = self::campaign(['contract_type' => Campaign::CONTRACT_CONVENTIONAL, 'interest_rate_percent' => '8.00'])->termsForDisplay();
        $this->assertSame('Interest rate '.$terms[0]['value'], self::modes('conventional')['marketplace']['rows']['conventional']);
    }

    public function test_tc_67_m02_the_murabahah_example_is_the_real_sale_price_split(): void
    {
        [$capital, $markup] = ScheduleGenerator::murabahah(5_000_000, 400_000, 12);
        $payment = self::mvr($capital[0] + $markup[0]);

        $this->assertSame([$payment], array_values(array_unique(array_map(fn ($c, $m) => self::mvr($c + $m), $capital, $markup))));
        $this->assertStringContainsString("a fixed markup of MVR 4,000.00 and 12 equal payments of {$payment}", self::modes('shariah')['shariah']['example']);

        $terms = collect(self::campaign(['contract_type' => Campaign::CONTRACT_MURABAHAH, 'markup_amount' => '4000.00', 'asset_description' => 'Ovens'])->termsForDisplay())->pluck('value', 'label');
        $this->assertSame("Fixed markup {$terms['Fixed markup']} · Total sale price {$terms['Total sale price']}", self::modes('shariah')['marketplace']['rows']['murabahah']);
    }

    public function test_tc_67_m03_the_mudarabah_example_matches_the_campaign_page_and_has_no_fixed_figure(): void
    {
        $terms = collect(self::campaign(['contract_type' => Campaign::CONTRACT_MUDARABAH, 'investor_profit_share_percent' => '60.00'])->termsForDisplay())->pluck('value', 'label');

        $this->assertSame("Investors’ profit share {$terms["Investors' profit share"]}", self::modes('shariah')['marketplace']['rows']['mudarabah']);
        $this->assertStringContainsString('investors receive 60.0% of the reported profit, with no fixed figure', self::modes('shariah')['shariah']['example']);
        $this->assertSame([], RiskWording::bannedWordsIn(self::modes('shariah')['marketplace']['rows']['mudarabah'], RiskWording::MUDARABAH_BANNED));
    }

    public function test_tc_67_m04_shariah_mode_lists_two_contracts_and_conventional_three_as_the_marketplace_does(): void
    {
        $this->assertSame(Campaign::SHARIAH_CONTRACTS, array_keys(array_filter(self::modes('shariah')['marketplace']['rows'])));
        $this->assertSame([Campaign::CONTRACT_CONVENTIONAL, ...Campaign::SHARIAH_CONTRACTS], array_keys(array_filter(self::modes('conventional')['marketplace']['rows'])));
    }

    public function test_tc_67_m05_the_section_passes_the_wording_lint_and_makes_no_certification_claim(): void
    {
        $shariah = LandingWordingTest::strings(self::modes('shariah'));
        foreach ($shariah as $text) {
            $this->assertSame([], RiskWording::bannedWordsIn($text, RiskWording::SHARIAH_BANNED), $text);
        }
        $all = mb_strtolower(implode(' ', [...$shariah, ...LandingWordingTest::strings(self::modes('conventional'))]));
        $this->assertStringContainsString('not a formal shariah certification', $all);
        $this->assertStringContainsString('academic prototype, not a licensed investment platform', $all);
        $this->assertStringContainsString('switching mode never changes a contract already signed', $all);
        $this->assertDoesNotMatchRegularExpression('/fatwa|certified|approved by a shariah board|(amanah|platform) (buys|owns|bought)/', $all);
        $this->assertStringContainsString('interest', implode(' ', LandingWordingTest::strings(self::modes('conventional'))));
    }
}
