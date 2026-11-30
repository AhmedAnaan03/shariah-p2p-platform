<?php

namespace Tests\Unit;

use App\Support\OutstandingWording;
use App\Support\PlatformMode;
use App\Support\RiskWording;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * PB-37/38 (carried over from the PR #82 review): the note under "Amount outstanding" for every
 * set of contracts being paid back, in both modes. A conventional contract in conventional mode
 * says plainly that the interest is included; Shariah mode, and the Shariah contracts, keep the
 * PB-62 wording.
 */
class OutstandingWordingTest extends TestCase
{
    private const C = PlatformMode::CONVENTIONAL;

    private const S = PlatformMode::SHARIAH;

    private const MARKUP = 'Includes the agreed markup still to pay, so it is higher than the amount financed.';

    private const INTEREST = 'Includes the interest still to pay, so it is higher than the amount financed.';

    private const PROFIT = 'Includes the agreed profit still to pay, so it is higher than the amount financed.';

    private const BOTH_CONVENTIONAL = 'Includes the agreed markup and the interest still to pay, so it is higher than the amount financed.';

    private const BOTH_SHARIAH = 'Includes the agreed markup or profit still to pay, so it is higher than the amount financed.';

    private const MUD = OutstandingWording::MUDARABAH;

    /**
     * @return array<string, array{list<string>, string, string}>
     */
    public static function cases(): array
    {
        return [
            'TC-3738-W01 nothing, conventional mode' => [[], self::C, OutstandingWording::NOTHING],
            'TC-3738-W02 nothing, Shariah mode' => [[], self::S, OutstandingWording::NOTHING],
            'TC-3738-W03 conventional, conventional mode' => [['conventional'], self::C, self::INTEREST],
            'TC-3738-W04 conventional, Shariah mode' => [['conventional'], self::S, self::PROFIT],
            'TC-3738-W05 Murabahah, conventional mode' => [['murabahah'], self::C, self::MARKUP],
            'TC-3738-W06 Murabahah, Shariah mode' => [['murabahah'], self::S, self::MARKUP],
            'TC-3738-W07 Mudarabah, conventional mode' => [['mudarabah'], self::C, self::MUD],
            'TC-3738-W08 Mudarabah, Shariah mode' => [['mudarabah'], self::S, self::MUD],
            'TC-3738-W09 conventional + Murabahah, conventional mode' => [['conventional', 'murabahah'], self::C, self::BOTH_CONVENTIONAL],
            'TC-3738-W10 conventional + Murabahah, Shariah mode' => [['conventional', 'murabahah'], self::S, self::BOTH_SHARIAH],
            'TC-3738-W11 conventional + Mudarabah, conventional mode' => [['conventional', 'mudarabah'], self::C, self::INTEREST.' '.self::MUD],
            'TC-3738-W12 conventional + Mudarabah, Shariah mode' => [['conventional', 'mudarabah'], self::S, self::PROFIT.' '.self::MUD],
            'TC-3738-W13 Murabahah + Mudarabah, conventional mode' => [['murabahah', 'mudarabah'], self::C, self::MARKUP.' '.self::MUD],
            'TC-3738-W14 Murabahah + Mudarabah, Shariah mode' => [['murabahah', 'mudarabah'], self::S, self::MARKUP.' '.self::MUD],
            'TC-3738-W15 all three, conventional mode' => [['conventional', 'murabahah', 'mudarabah'], self::C, self::BOTH_CONVENTIONAL.' '.self::MUD],
            'TC-3738-W16 all three, Shariah mode' => [['conventional', 'murabahah', 'mudarabah'], self::S, self::BOTH_SHARIAH.' '.self::MUD],
        ];
    }

    /**
     * @param  list<string>  $contracts
     */
    #[DataProvider('cases')]
    public function test_the_note_for_each_contract_set_and_mode(array $contracts, string $mode, string $expected): void
    {
        $note = OutstandingWording::note($contracts, $mode);

        $this->assertSame($expected, $note);
        // The order the contracts arrive in, and repeats, make no difference.
        $this->assertSame($note, OutstandingWording::note([...array_reverse($contracts), ...$contracts], $mode));

        if ($mode === PlatformMode::SHARIAH) {
            $this->assertSame([], RiskWording::bannedWordsIn($note, RiskWording::SHARIAH_BANNED), 'Shariah mode never says interest or guaranteed.');
        }
        if (in_array('mudarabah', $contracts, true)) {
            $this->assertSame([], RiskWording::bannedWordsIn(self::MUD, RiskWording::MUDARABAH_BANNED), 'The Mudarabah sentence never speaks of a debt.');
        }
        if (! in_array('conventional', $contracts, true)) {
            $this->assertSame([], RiskWording::bannedWordsIn($note, RiskWording::SHARIAH_BANNED), 'Only a conventional contract ever mentions interest.');
        }
    }

    public function test_tc_3738_w17_only_a_conventional_contract_in_conventional_mode_mentions_interest(): void
    {
        foreach (self::cases() as $name => [$contracts, $mode]) {
            $mentions = str_contains(OutstandingWording::note($contracts, $mode), 'interest');
            $this->assertSame($mode === self::C && in_array('conventional', $contracts, true), $mentions, $name);
        }
    }
}
