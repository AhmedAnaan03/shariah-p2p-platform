<?php

namespace Tests\Feature\Account;

use App\Http\Controllers\Account\SettingsController;
use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\InvestorProfile;
use App\Models\User;
use App\Services\WalletLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * PB-65: the Settings page, one per portal, and its saves: phone, appearance (theme, Reduce
 * motion, the rail's default), notification emails, and whether the account can be closed.
 */
class SettingsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * [factory state, settings URL, has a phone, Shariah mode toggle, closure section]
     *
     * @return array<string, array{0: string, 1: string, 2: bool, 3: bool, 4: bool}>
     */
    public static function accounts(): array
    {
        return [
            'TC-65-S01 an Individual who invests' => ['investor', '/individual/settings', true, true, true],
            'TC-65-S02 an Individual who only borrows' => ['borrower', '/individual/settings', true, true, true],
            'TC-65-S03 an SME' => ['sme', '/borrower/settings', true, true, true],
            'TC-65-S04 an administrator' => ['admin', '/admin/settings', false, false, false],
        ];
    }

    #[DataProvider('accounts')]
    public function test_each_account_type_has_its_settings_page_with_the_sections_that_apply(string $state, string $url, bool $phone, bool $toggle, bool $closure): void
    {
        $user = User::factory()->{$state}()->verified()->create();
        if ($state !== 'admin') {
            // The SME factory profile keeps an SME an SME; an Individual's identity profile is individual.
            ($state === 'sme' ? BorrowerProfile::factory() : BorrowerProfile::factory()->individual())->for($user)->create(['phone' => '+960 7771234']);
        }
        if ($state === 'investor') {
            InvestorProfile::factory()->for($user)->create(['risk_acknowledged_at' => now()]);
        }

        $this->actingAs($user->fresh())->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Account/Settings')
            ->where('account.name', $user->name)
            ->where('account.email', $user->email)
            ->where('account.canEditPhone', $phone)
            // PB-65: the Shariah mode section uses the shared toggle, which every Individual and SME has.
            ->where('modeSwitch', fn ($switch) => ($switch !== null) === $toggle)
            ->missing('investing')
            ->where('privacy.closure', fn ($section) => ($section !== null) === $closure)
            ->has('emails.categories', 5)
            ->has('notifications.items')
            ->has('legal', 3)
            ->where('appearance', ['theme' => 'system', 'reduceMotion' => 'system', 'sidebar' => 'collapsed']));
    }

    public function test_tc_65_s05_another_portals_settings_address_sends_you_to_your_own(): void
    {
        $this->get('/individual/settings')->assertRedirect('/login');
        $this->actingAs(User::factory()->investor()->verified()->create())->get('/borrower/settings')->assertRedirect('/individual/settings');
        $this->actingAs(User::factory()->investor()->verified()->create())->get('/admin/settings')->assertForbidden();
    }

    public function test_tc_65_s06_the_phone_number_is_saved_at_once_in_the_stored_format(): void
    {
        $user = User::factory()->borrower()->verified()->create();
        BorrowerProfile::factory()->for($user)->individual()->create(['phone' => '+960 7771234']);

        $this->actingAs($user)->patch('/account/phone', ['phone' => '12345'])->assertSessionHasErrors(['phone' => 'Enter a 7-digit Maldivian phone number, like 7771234 or +960 7771234.']);
        $this->actingAs($user)->patch('/account/phone', ['phone' => '777-9999'])->assertSessionHasNoErrors()->assertSessionHas('status', 'Your phone number has been updated.');
        $this->assertSame('+960 7779999', $user->borrowerProfile->fresh()->phone);
    }

    public function test_tc_65_s07_appearance_choices_are_stored_and_painted_on_the_next_page(): void
    {
        $user = User::factory()->investor()->verified()->create();

        $this->actingAs($user)->patch('/account/appearance', ['theme' => 'dark', 'system' => 'light', 'reduce_motion' => 'on', 'sidebar' => 'expanded'])->assertSessionHasNoErrors();
        $user->refresh();
        $this->assertSame(['dark', 'light', 'on', 'expanded'], [$user->theme, $user->theme_system_at_choice, $user->reduce_motion, $user->sidebar]);

        // The first paint: <html> carries them before any script runs.
        $html = $this->actingAs($user)->get('/individual/settings')->getContent();
        $this->assertStringContainsString('data-motion="reduce"', $html);
        $this->assertStringContainsString('data-rail="expanded"', $html);
        $this->assertStringContainsString('data-theme-choice="dark"', $html);

        // "System" follows the device again; Reduce motion off forces motion.
        $this->actingAs($user)->patch('/account/appearance', ['theme' => 'system', 'system' => 'dark', 'reduce_motion' => 'off'])->assertSessionHasNoErrors();
        $this->assertNull($user->fresh()->theme);
        $this->assertStringContainsString('data-motion="full"', $this->actingAs($user->fresh())->get('/individual/settings')->getContent());
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function badAppearance(): array
    {
        return [
            'TC-65-S08 an unknown theme (invalid)' => [['theme' => 'sepia', 'system' => 'light'], 'theme'],
            'TC-65-S09 a theme without the device setting (blank)' => [['theme' => 'dark'], 'system'],
            'TC-65-S10 an unknown motion setting (invalid)' => [['reduce_motion' => 'sometimes'], 'reduce_motion'],
            'TC-65-S11 an unknown sidebar state (invalid)' => [['sidebar' => 'hidden'], 'sidebar'],
        ];
    }

    #[DataProvider('badAppearance')]
    public function test_bad_appearance_values_are_refused(array $input, string $field): void
    {
        $user = User::factory()->investor()->verified()->create();

        $this->actingAs($user)->patch('/account/appearance', $input)->assertSessionHasErrors($field);
        $this->assertSame(['system', 'collapsed'], [$user->fresh()->reduce_motion, $user->fresh()->sidebar]);
    }

    public function test_tc_65_s12_notification_emails_are_switched_per_category_and_unknown_ones_refused(): void
    {
        $user = User::factory()->investor()->verified()->create();

        $this->actingAs($user)->patch('/account/notifications', ['email' => ['kyc' => false]])->assertSessionHasNoErrors();
        $this->actingAs($user)->patch('/account/notifications', ['email' => ['reports' => false]])->assertSessionHasNoErrors();
        $this->assertSame(['kyc' => false, 'reports' => false], $user->fresh()->notification_preferences);
        $this->assertFalse($user->fresh()->wantsEmail('kyc'));
        $this->assertTrue($user->fresh()->wantsEmail('payments'), 'A category never saved is on.');

        $this->actingAs($user)->patch('/account/notifications', ['email' => ['marketing' => true]])->assertSessionHasErrors('email');
        $this->actingAs($user)->patch('/account/notifications', ['email' => []])->assertSessionHasErrors('email');
    }

    public function test_tc_65_s13_closure_lists_what_stands_in_the_way_and_is_possible_once_nothing_does(): void
    {
        $user = User::factory()->investorAndBorrower()->verified()->create();
        BorrowerProfile::factory()->for($user)->individual()->create();
        Campaign::factory()->for($user, 'borrower')->live()->create();
        app(WalletLedger::class)->topUp($user, 500_00);

        $this->actingAs($user)->get('/individual/settings')->assertInertia(fn (Assert $page) => $page
            ->where('privacy.closure.possible', false)
            ->where('privacy.closure.blockers', [
                'You have a financing request that is being reviewed, raising money or being paid back.',
                'Your wallet holds MVR 500.00. Withdraw it first.',
            ]));

        $empty = User::factory()->investor()->verified()->create();
        $this->actingAs($empty)->get('/individual/settings')->assertInertia(fn (Assert $page) => $page->where('privacy.closure.possible', true)->where('privacy.closure.blockers', []));
        $this->assertModelExists($user);
    }

    // ---- Item 1 of the PB-65 review: the appearance endpoint, one field at a time ---------------

    public function test_tc_65_s14_every_column_appearance_writes_exists_after_the_migrations(): void
    {
        foreach (SettingsController::APPEARANCE_COLUMNS as $field => $columns) {
            foreach ($columns as $column) {
                $this->assertTrue(Schema::hasColumn('users', $column), "{$field} writes users.{$column}, which no migration adds.");
            }
        }
    }

    /**
     * [the one field sent, the columns it must change to these values]
     *
     * @return array<string, array{0: array<string, string>, 1: array<string, ?string>}>
     */
    public static function oneField(): array
    {
        return [
            'TC-65-S15 theme dark' => [['theme' => 'dark', 'system' => 'light'], ['theme' => 'dark', 'theme_system_at_choice' => 'light']],
            'TC-65-S16 theme system' => [['theme' => 'system', 'system' => 'dark'], ['theme' => null, 'theme_system_at_choice' => null]],
            'TC-65-S17 reduce motion on' => [['reduce_motion' => 'on'], ['reduce_motion' => 'on']],
            'TC-65-S18 reduce motion off' => [['reduce_motion' => 'off'], ['reduce_motion' => 'off']],
            'TC-65-S19 sidebar expanded (the rail toggle)' => [['sidebar' => 'expanded'], ['sidebar' => 'expanded']],
            'TC-65-S20 sidebar collapsed' => [['sidebar' => 'collapsed'], ['sidebar' => 'collapsed']],
        ];
    }

    /**
     * @param  array<string, string>  $input
     * @param  array<string, ?string>  $changed
     */
    #[DataProvider('oneField')]
    public function test_each_appearance_field_saves_alone_and_changes_nothing_else(array $input, array $changed): void
    {
        $user = User::factory()->individual()->verified()->create(['theme' => 'light', 'theme_system_at_choice' => 'dark', 'reduce_motion' => 'system', 'sidebar' => 'collapsed']);
        $before = $user->only(['theme', 'theme_system_at_choice', 'reduce_motion', 'sidebar']);
        if (isset($changed['sidebar']) && $changed['sidebar'] === 'collapsed') {
            $user->forceFill(['sidebar' => 'expanded'])->save();
            $before['sidebar'] = 'expanded';
        }

        $this->actingAs($user)->patch('/account/appearance', $input)->assertRedirect()->assertSessionHasNoErrors();

        $after = $user->fresh()->only(array_keys($before));
        $this->assertSame([...$before, ...$changed], $after);
    }
}
