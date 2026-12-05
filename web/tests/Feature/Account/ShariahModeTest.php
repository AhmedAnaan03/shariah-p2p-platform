<?php

namespace Tests\Feature\Account;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * PB-65: the Shariah mode toggle (top bar and Settings) saves the user's own setting through
 * PATCH /account/shariah-mode. Every Individual and SME, never an administrator; owner only;
 * validated. (Replaces PB-51's investor-only PATCH /investor/preferences/shariah-only.)
 */
class ShariahModeTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/account/shariah-mode';

    /**
     * @return array<string, array{0: string}>
     */
    public static function accounts(): array
    {
        return [
            'TC-65-T01 an Individual who invests' => ['investor'],
            'TC-65-T02 an Individual who only borrows' => ['borrower'],
            'TC-65-T03 an Individual with nothing switched on yet, unverified' => ['individual'],
            'TC-65-T04 an SME' => ['sme'],
        ];
    }

    #[DataProvider('accounts')]
    public function test_every_individual_and_sme_can_turn_shariah_mode_on_and_off(string $state): void
    {
        $user = User::factory()->{$state}()->create();

        $this->actingAs($user)->from('/somewhere')->patch(self::URL, ['shariah_mode' => true])
            ->assertRedirect('/somewhere')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Shariah mode is on.');
        $this->assertTrue($user->fresh()->shariah_mode);

        $this->actingAs($user)->patch(self::URL, ['shariah_mode' => false])->assertSessionHas('status', 'Shariah mode is off.');
        $this->assertFalse($user->fresh()->shariah_mode);
    }

    public function test_tc_65_t05_it_only_changes_the_signed_in_users_own_setting(): void
    {
        $mine = User::factory()->investor()->create();
        $theirs = User::factory()->investor()->create();

        // Even with someone else's id in the body, the route has no way to address another user.
        $this->actingAs($mine)->patch(self::URL, ['shariah_mode' => true, 'user_id' => $theirs->id]);

        $this->assertTrue($mine->fresh()->shariah_mode);
        $this->assertFalse($theirs->fresh()->shariah_mode);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidInputs(): array
    {
        return [
            'TC-65-T06 missing' => [[], 'Choose whether Shariah mode is on or off.'],
            'TC-65-T07 blank' => [['shariah_mode' => ''], 'Choose whether Shariah mode is on or off.'],
            'TC-65-T08 a word' => [['shariah_mode' => 'yes'], 'Shariah mode can only be on or off.'],
            'TC-65-T09 a number other than 0 or 1' => [['shariah_mode' => 2], 'Shariah mode can only be on or off.'],
        ];
    }

    #[DataProvider('invalidInputs')]
    public function test_invalid_input_is_rejected_and_nothing_changes(array $input, string $message): void
    {
        $user = User::factory()->investor()->create();

        $this->actingAs($user)->patch(self::URL, $input)->assertSessionHasErrors(['shariah_mode' => $message]);

        $this->assertFalse($user->fresh()->shariah_mode);
    }

    public function test_tc_65_t10_a_guest_is_sent_to_sign_in(): void
    {
        $this->patch(self::URL, ['shariah_mode' => true])->assertRedirect('/login');
    }

    public function test_tc_65_t11_an_administrator_is_forbidden_and_stays_conventional(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->patch(self::URL, ['shariah_mode' => true])->assertForbidden();

        $this->assertFalse($admin->fresh()->shariah_mode);
    }

    public function test_tc_65_t12_the_old_investor_route_is_gone(): void
    {
        $this->actingAs(User::factory()->investor()->verified()->create())
            ->patch('/investor/preferences/shariah-only', ['shariah_only' => true])
            ->assertNotFound();
    }
}
