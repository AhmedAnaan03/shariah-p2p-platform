<?php

namespace Tests\Unit;

use App\Support\RiskPresenter;
use App\Support\RiskWording;
use App\Support\SmeRiskWording;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * PB-26: the risk wording for each contract, checked against the real phrase map saved inside
 * the committed model (risk-service/models/v1.0.0/metadata.json), so a new model version with
 * new wording can't slip a debt word onto a Mudarabah page unnoticed.
 */
class RiskWordingTest extends TestCase
{
    private const METADATA = __DIR__.'/../../../risk-service/models/v1.0.0/metadata.json';

    private const SME_METADATA = __DIR__.'/../../../risk-service/models/sme/v1.0.0/metadata.json';

    /**
     * Every label and sentence the model can put in a factor, for the ten features it uses.
     *
     * @return array<string, array{string}>
     */
    public static function modelStrings(): array
    {
        $metadata = json_decode(file_get_contents(self::METADATA), true, flags: JSON_THROW_ON_ERROR);
        $strings = [];
        foreach ($metadata['features'] as $feature) {
            foreach (['label', 'phrase', 'raises', 'lowers'] as $part) {
                $strings["{$feature}.{$part}"] = [$metadata['phrases'][$feature][$part]];
            }
        }

        return $strings;
    }

    #[DataProvider('modelStrings')]
    public function test_no_mudarabah_wording_speaks_of_a_debt(string $text): void
    {
        $this->assertSame([], RiskWording::bannedWordsIn(RiskWording::forMudarabah($text), RiskWording::MUDARABAH_BANNED), RiskWording::forMudarabah($text));
    }

    #[DataProvider('modelStrings')]
    public function test_no_wording_says_interest_or_guaranteed(string $text): void
    {
        $this->assertSame([], RiskWording::bannedWordsIn($text, RiskWording::SHARIAH_BANNED));
    }

    #[DataProvider('modelStrings')]
    public function test_a_mudarabah_speaks_of_the_owner_not_a_borrower(string $text): void
    {
        $this->assertStringNotContainsStringIgnoringCase('borrower', RiskWording::forMudarabah($text));
    }

    public function test_late_payments_become_payment_history(): void
    {
        // TC-26-W01: the example the brief asked for.
        $this->assertSame('Payment history', RiskWording::forMudarabah('Late payments, past 2 years'));
        $this->assertSame('Financing period', RiskWording::forMudarabah('Repayment period'));
    }

    public function test_conventional_and_murabahah_wording_is_left_as_the_model_shipped_it(): void
    {
        $this->assertSame('Late payments, past 2 years', RiskWording::for('Late payments, past 2 years', mudarabah: false));
    }

    public function test_the_fixed_risk_text_obeys_the_same_rules(): void
    {
        foreach ([RiskPresenter::BUSINESS_CAVEAT, RiskPresenter::BUSINESS_CAVEAT_BEFORE_REVIEW, RiskPresenter::ADVISORY, RiskPresenter::ABOVE_THRESHOLD, RiskPresenter::BELOW_THRESHOLD, ...RiskPresenter::GROUP_LABELS] as $text) {
            $this->assertSame([], RiskWording::bannedWordsIn($text, RiskWording::MUDARABAH_BANNED), $text);
        }
    }

    public function test_the_threshold_label_never_says_likely_to_default(): void
    {
        $this->assertSame('Above the model’s review threshold — look closer', RiskPresenter::ABOVE_THRESHOLD);
        $this->assertStringNotContainsStringIgnoringCase('likely', RiskPresenter::ABOVE_THRESHOLD);
    }

    public function test_every_model_feature_has_an_investor_group(): void
    {
        $metadata = json_decode(file_get_contents(self::METADATA), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame($metadata['features'], array_keys(RiskPresenter::GROUPS));
        foreach (RiskPresenter::GROUPS as $group) {
            $this->assertArrayHasKey($group, RiskPresenter::GROUP_LABELS);
        }
    }

    // ---- PB-67: the business-loan model's wording (SmeRiskWording) ----------------------------

    /**
     * @return array<string, array{string}>
     */
    public static function smeStrings(): array
    {
        $strings = [];
        foreach (SmeRiskWording::allText() as $i => $text) {
            $strings["TC-67-W{$i}"] = [$text];
        }

        return $strings;
    }

    #[DataProvider('smeStrings')]
    public function test_sme_wording_passes_the_shariah_and_mudarabah_lint_as_written(string $text): void
    {
        // As written, not only after forMudarabah: the same sentence shows on every contract.
        $this->assertSame([], RiskWording::bannedWordsIn($text, RiskWording::SHARIAH_BANNED), $text);
        $this->assertSame([], RiskWording::bannedWordsIn($text, RiskWording::MUDARABAH_BANNED), $text);
        $this->assertSame([], RiskWording::bannedWordsIn(RiskWording::forMudarabah($text), RiskWording::MUDARABAH_BANNED), $text);
        $this->assertStringNotContainsStringIgnoringCase('borrower', $text);
    }

    public function test_tc_67_w20_every_sme_feature_has_a_label_a_phrase_and_an_investor_group(): void
    {
        $metadata = json_decode(file_get_contents(self::SME_METADATA), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame($metadata['features'], array_keys(SmeRiskWording::LABELS));
        $this->assertEqualsCanonicalizing($metadata['features'], array_keys(SmeRiskWording::PHRASES));
        $this->assertEqualsCanonicalizing($metadata['features'], array_keys(RiskPresenter::SME_GROUPS));
        foreach (RiskPresenter::SME_GROUPS as $group) {
            $this->assertArrayHasKey($group, RiskPresenter::GROUP_LABELS);
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function amountDirections(): array
    {
        return [
            'TC-67-W21 amount raises' => ['amount_usd', 'raises'],
            'TC-67-W22 amount lowers' => ['amount_usd', 'lowers'],
            'TC-67-W23 employees raises' => ['employees', 'raises'],
            'TC-67-W24 employees lowers' => ['employees', 'lowers'],
        ];
    }

    #[DataProvider('amountDirections')]
    public function test_amount_and_employees_make_no_claim_about_size(string $feature, string $direction): void
    {
        // No monotone constraint, so the direction on one request says nothing about bigger or
        // smaller values (the old "the amount requested is large…" did).
        $phrase = SmeRiskWording::phrase($feature, $direction, 32_425.42);

        $this->assertStringContainsString("{$direction} the estimated risk", $phrase);
        foreach (['large', 'small', 'big', 'few', 'many', 'more', 'less'] as $word) {
            $this->assertStringNotContainsStringIgnoringCase($word, $phrase, "{$feature} {$direction}");
        }
    }

    /**
     * @return array<string, array{string, float, string, string}>
     */
    public static function answers(): array
    {
        return [
            'TC-67-W25 new, raises' => ['new_business', 1.0, 'raises', 'The business is new'],
            'TC-67-W26 new, lowers' => ['new_business', 1.0, 'lowers', 'The business is new'],
            'TC-67-W27 established, raises' => ['new_business', 0.0, 'raises', 'The business is established'],
            'TC-67-W28 franchise, lowers' => ['franchise', 1.0, 'lowers', 'The business is part of a franchise'],
            'TC-67-W29 not a franchise, lowers' => ['franchise', 0.0, 'lowers', 'The business is not part of a franchise'],
        ];
    }

    #[DataProvider('answers')]
    public function test_a_yes_no_factor_states_the_answer_then_the_direction(string $feature, float $value, string $direction, string $start): void
    {
        $phrase = SmeRiskWording::phrase($feature, $direction, $value);

        $this->assertStringStartsWith($start, $phrase);
        $this->assertStringEndsWith("{$direction} the estimated risk.", $phrase);
    }

    public function test_tc_67_w30_a_sector_not_assessed_never_raises_or_lowers(): void
    {
        $phrase = SmeRiskWording::phrase('sector', SmeRiskWording::NOT_ASSESSED, 'fisheries');

        $this->assertSame('Sector not assessed: too few comparable loans in the training data.', $phrase);
        $this->assertStringNotContainsString('raises', $phrase);
        $this->assertStringNotContainsString('lowers', $phrase);
    }
}
