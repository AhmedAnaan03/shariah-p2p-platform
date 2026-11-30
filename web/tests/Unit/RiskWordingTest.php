<?php

namespace Tests\Unit;

use App\Support\RiskPresenter;
use App\Support\RiskWording;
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
}
