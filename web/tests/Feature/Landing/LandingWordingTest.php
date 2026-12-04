<?php

namespace Tests\Feature\Landing;

use App\Http\Controllers\LandingController;
use App\Support\RiskWording;
use Tests\TestCase;

/**
 * PB-64: the landing page's copy (resources/js/landing/copy.json, which the React page reads) is
 * checked with the same rule the rest of the app uses, RiskWording::bannedWordsIn. A value that
 * differs by mode is {"conventional": ..., "shariah": ...}, resolved here exactly as copy.js does.
 */
class LandingWordingTest extends TestCase
{
    public function test_tc_64_w01_no_shariah_mode_string_says_interest_or_guaranteed(): void
    {
        $found = [];
        foreach (self::strings(self::resolve(LandingController::copy(), 'shariah')) as $text) {
            if ($words = RiskWording::bannedWordsIn($text, RiskWording::SHARIAH_BANNED)) {
                $found[] = $text.' → '.implode(', ', $words);
            }
        }

        $this->assertSame([], $found);
    }

    public function test_tc_64_w02_no_mudarabah_string_says_owed_instalment_late_or_repay_in_either_mode(): void
    {
        $found = [];
        foreach (['conventional', 'shariah'] as $mode) {
            $mudarabah = self::resolve(LandingController::copy(), $mode)['contracts']['mudarabah'];
            foreach (self::strings($mudarabah) as $text) {
                if ($words = RiskWording::bannedWordsIn($text, RiskWording::MUDARABAH_BANNED)) {
                    $found[] = $text.' → '.implode(', ', $words);
                }
            }
        }

        $this->assertSame([], $found);
        $this->assertContains('owed', RiskWording::MUDARABAH_BANNED);
        $this->assertContains('repay', RiskWording::MUDARABAH_BANNED);
    }

    public function test_tc_64_w03_the_shariah_step_4_text_is_checked_as_mudarabah_copy_too(): void
    {
        $step = self::resolve(LandingController::copy(), 'shariah')['how']['steps'][3]['body'];

        $this->assertStringContainsString('Mudarabah profit', $step);
        $this->assertSame([], RiskWording::bannedWordsIn($step, RiskWording::MUDARABAH_BANNED));
    }

    public function test_tc_64_w04_the_check_would_catch_a_banned_word(): void
    {
        // The same check on a bad string (invalid input) finds the words, so a pass above means something.
        $this->assertSame(['interest', 'guarantee'], RiskWording::bannedWordsIn('Guaranteed interest', RiskWording::SHARIAH_BANNED));
        $this->assertSame(['late', 'repay'], RiskWording::bannedWordsIn('Late repayment', RiskWording::MUDARABAH_BANNED));
    }

    public function test_tc_64_w05_the_conventional_copy_still_names_interest(): void
    {
        $text = implode(' ', self::strings(self::resolve(LandingController::copy(), 'conventional')));

        $this->assertStringContainsString('interest', $text);
    }

    public function test_tc_64_w06_the_murabahah_copy_never_says_the_platform_buys_or_owns_the_asset(): void
    {
        foreach (['conventional', 'shariah'] as $mode) {
            $copy = self::resolve(LandingController::copy(), $mode);
            $text = mb_strtolower(implode(' ', self::strings($copy)));

            $this->assertDoesNotMatchRegularExpression('/\b(amanah|platform) (buys|owns|bought)\b/', $text);
            $this->assertStringNotContainsString('owned, then sold', $text);
            $this->assertSame(
                'Financing for a named asset, priced at its cost plus a markup disclosed up front, paid in equal monthly amounts. The markup is fixed once funded.',
                $copy['contracts']['murabahah']['body'],
            );
            $this->assertSame(['Asset', 'named in the request, at its cost'], $copy['contracts']['murabahah']['diagram']['nodes']['asset']);
        }
    }

    public function test_tc_64_w07_the_corrected_claims_match_the_app(): void
    {
        $copy = self::resolve(LandingController::copy(), 'shariah');
        $mudarabah = implode(' ', $copy['contracts']['mudarabah']['points']);

        $this->assertStringContainsString('A planned capital-return schedule is set up front.', $mudarabah);
        $this->assertStringContainsString('An administrator approves each period’s business report', $mudarabah);
        $this->assertStringContainsString('Profit first makes up any earlier loss of capital.', $mudarabah);
        $this->assertStringContainsString('negligence or misconduct', $mudarabah);
        $this->assertSame('An administrator reviews every financing request and every Mudarabah period report.', $copy['trust']['review']['body']);
        $this->assertStringStartsWith('Individuals and SMEs can apply.', $copy['faq']['items'][4]['answer']);
        // ACCOUNTS-2: the account types, as on the registration cards.
        $this->assertStringContainsString('An Individual account can borrow and invest; an SME account borrows only.', $copy['faq']['items'][4]['answer']);
        $this->assertStringNotContainsString('payout request', mb_strtolower(implode(' ', self::strings($copy))));
    }

    public function test_tc_64_w09_the_sample_factors_are_the_models_own_with_its_wording(): void
    {
        $phrases = file_get_contents(base_path('../risk-service/ml/phrases.py'));
        $factors = LandingController::copy()['risk']['factors'];

        $this->assertSame(['dti', 'delinq_2yrs', 'loan_to_income', 'term_months'], array_column($factors, 'feature'));
        $this->assertSame(['lowers', 'lowers', 'raises', 'raises'], array_column($factors, 'direction'));
        foreach ($factors as $factor) {
            // The feature, its label and the sentence for this direction, exactly as the model words them.
            $this->assertMatchesRegularExpression(
                '/"'.$factor['feature'].'": Phrase\(\s*label="'.preg_quote($factor['label'], '/').'",.*?'.$factor['direction'].'="'.preg_quote($factor['phrase'], '/').'"/s',
                $phrases,
                $factor['label'],
            );
        }
        $text = implode(' ', array_column($factors, 'label'));
        foreach (['Trading history', 'Owner commitment', 'Customer concentration', 'Seasonality'] as $invented) {
            $this->assertStringNotContainsString($invented, $text);
        }
    }

    public function test_tc_64_w10_no_sample_data_caption_is_left_in_the_copy(): void
    {
        foreach (['conventional', 'shariah'] as $mode) {
            $this->assertStringNotContainsString('Sample data', implode(' ', self::strings(self::resolve(LandingController::copy(), $mode))));
        }
    }

    public function test_tc_64_w08_the_footer_keeps_the_risk_warning_and_the_prototype_notice(): void
    {
        $footer = LandingController::copy()['footer'];

        $this->assertSame('Academic prototype, not a licensed investment platform', $footer['prototype']);
        $this->assertSame('Risk warning', $footer['warningTitle']);
        $this->assertStringContainsString('You could lose some or all of the money you invest', $footer['warning']);
    }

    /**
     * Replace every {"conventional", "shariah"} pair with its $mode branch (copy.js resolveMode).
     */
    private static function resolve(mixed $value, string $mode): mixed
    {
        if (is_array($value) && ! array_is_list($value)) {
            $keys = array_keys($value);
            sort($keys);
            if ($keys === ['conventional', 'shariah']) {
                return self::resolve($value[$mode], $mode);
            }
        }

        return is_array($value) ? array_map(fn ($item) => self::resolve($item, $mode), $value) : $value;
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $value): array
    {
        if (is_string($value)) {
            return [$value];
        }

        return is_array($value) ? array_merge([], ...array_values(array_map(fn ($item) => self::strings($item), $value))) : [];
    }
}
