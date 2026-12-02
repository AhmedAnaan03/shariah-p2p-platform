<?php

namespace Tests\Feature\Admin;

use App\Exceptions\ContractRuleViolation;
use App\Http\Requests\Admin\ShariahRulesRequest;
use App\Models\AuditLog;
use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\ShariahRuleVersion;
use App\Models\User;
use App\Support\RiskWording;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\AssertsDatabaseConstraints;
use Tests\TestCase;

/**
 * PB-32: an administrator configures the prohibited sectors and the allowed Shariah contracts.
 * Rule changes are versioned (a new row each time, never an edit) and audit-logged. After a
 * save that newly prohibits a sector, the page lists the Shariah requests already in it, without
 * changing them.
 */
class ShariahRulesTest extends TestCase
{
    use AssertsDatabaseConstraints, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create(['name' => 'Aisha Admin']);
    }

    private const V1_SECTORS = ['alcohol_tobacco', 'conventional_finance', 'gambling_adult_entertainment'];

    /**
     * Version 1's rules plus $overrides: a valid save once something differs.
     *
     * @return array<string, mixed>
     */
    private static function input(array $overrides = []): array
    {
        return array_merge([
            'prohibited_sectors' => self::V1_SECTORS,
            'allowed_contracts' => ['murabahah', 'mudarabah'],
            'reason' => 'Tourism added after the review of resort alcohol sales.',
        ], $overrides);
    }

    private function save(array $input, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->admin)->from('/admin/shariah-rules')->post('/admin/shariah-rules', $input);
    }

    // ---- Who may see and change the rules --------------------------------------------------

    public function test_tc_32_01_only_administrators_can_open_or_change_the_rules(): void
    {
        $others = [
            User::factory()->borrower()->verified()->create(),
            User::factory()->investor()->verified()->create(),
        ];

        foreach ($others as $user) {
            $this->actingAs($user)->get('/admin/shariah-rules')->assertForbidden();
            $this->save(self::input(['prohibited_sectors' => []]), $user)->assertForbidden();
        }

        $this->assertSame(1, ShariahRuleVersion::count());
    }

    public function test_tc_32_02_guests_are_sent_to_sign_in(): void
    {
        $this->get('/admin/shariah-rules')->assertRedirect('/login');
        $this->post('/admin/shariah-rules', self::input(['prohibited_sectors' => []]))->assertRedirect('/login');
        $this->assertSame(1, ShariahRuleVersion::count());
    }

    // ---- The page ----------------------------------------------------------------------------

    public function test_tc_32_03_the_page_shows_version_1_all_15_sectors_and_the_history(): void
    {
        $this->actingAs($this->admin)->get('/admin/shariah-rules')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/ShariahRules')
                ->where('current.version', 1)
                ->where('current.saved_by', null)
                ->where('current.prohibited_sectors', self::V1_SECTORS)
                ->where('current.allowed_contracts', ['murabahah', 'mudarabah'])
                ->has('sectors', 15)
                ->where('contracts', ['murabahah', 'mudarabah'])
                ->has('history', 1)
                ->where('history.0.changes', ['Initial rules'])
                ->where('saved', null));
    }

    // ---- Saving: versioned and audit-logged (acceptance criterion 1) -----------------------------

    public function test_tc_32_04_saving_inserts_the_next_version_and_never_edits_the_old_one(): void
    {
        $v1 = ShariahRuleVersion::current();

        $this->save(self::input([
            'prohibited_sectors' => [...self::V1_SECTORS, 'tourism'],
            'allowed_contracts' => ['murabahah'],
        ]))->assertRedirect('/admin/shariah-rules')
            ->assertSessionHas('status', 'Version 2 of the Shariah rules is in force. New requests are checked against it from now on.');

        $v2 = ShariahRuleVersion::current();
        $this->assertSame(2, $v2->version);
        $this->assertSame(['alcohol_tobacco', 'conventional_finance', 'gambling_adult_entertainment', 'tourism'], $v2->prohibited_sectors);
        $this->assertSame(['murabahah'], $v2->allowed_contracts);
        $this->assertSame('Tourism added after the review of resort alcohol sales.', $v2->reason);
        $this->assertTrue($v2->author->is($this->admin));

        // Version 1 is exactly as it was.
        $this->assertEquals($v1->getAttributes(), $v1->fresh()->getAttributes());
    }

    public function test_tc_32_05_each_save_writes_an_audit_entry_with_before_after_and_reason(): void
    {
        $this->save(self::input(['prohibited_sectors' => ['tourism', 'alcohol_tobacco'], 'allowed_contracts' => ['mudarabah']]));

        $entry = AuditLog::where('action', 'shariah_rules.updated')->sole();
        $this->assertSame($this->admin->id, $entry->actor_id);
        $this->assertTrue($entry->subject->is(ShariahRuleVersion::current()));
        $this->assertSame(2, $entry->details['version']);
        $this->assertSame(1, $entry->details['previous_version']);
        $this->assertSame('Tourism added after the review of resort alcohol sales.', $entry->details['reason']);
        // assertEquals: MySQL's JSON type stores an object's keys in its own order.
        $this->assertEquals(['before' => self::V1_SECTORS, 'after' => ['alcohol_tobacco', 'tourism']], $entry->details['prohibited_sectors']);
        $this->assertEquals(['before' => ['murabahah', 'mudarabah'], 'after' => ['mudarabah']], $entry->details['allowed_contracts']);
        $this->assertSame(['tourism'], $entry->details['newly_prohibited']);
        $this->assertSame(['conventional_finance', 'gambling_adult_entertainment'], $entry->details['newly_allowed_sectors']);
        $this->assertSame(['murabahah'], $entry->details['contracts_switched_off']);
        $this->assertSame([], $entry->details['contracts_switched_on']);
    }

    public function test_tc_32_06_the_history_lists_every_version_newest_first_with_what_changed(): void
    {
        $this->save(self::input(['prohibited_sectors' => [...self::V1_SECTORS, 'tourism']]));
        $this->save(self::input(['prohibited_sectors' => self::V1_SECTORS, 'allowed_contracts' => ['murabahah'], 'reason' => 'Tourism allowed again; Mudarabah paused.']));

        $this->actingAs($this->admin)->get('/admin/shariah-rules')
            ->assertInertia(fn (Assert $page) => $page
                ->where('current.version', 3)
                ->where('current.saved_by', 'Aisha Admin')
                ->has('history', 3)
                ->where('history.0.version', 3)
                ->where('history.0.changes', ['Allowed again: Tourism and hospitality', 'Switched off: Mudarabah'])
                ->where('history.0.reason', 'Tourism allowed again; Mudarabah paused.')
                ->where('history.1.changes', ['Prohibited: Tourism and hospitality'])
                ->where('history.2.changes', ['Initial rules'])
                ->where('history.2.saved_by', null));
    }

    public function test_tc_32_07_every_sector_can_be_allowed_and_any_can_be_prohibited(): void
    {
        $this->save(self::input(['prohibited_sectors' => []]))->assertSessionHasNoErrors();
        $this->assertSame([], ShariahRuleVersion::current()->prohibited_sectors);

        $all = array_keys(BorrowerProfile::SECTORS);
        $this->save(self::input(['prohibited_sectors' => array_reverse($all)]))->assertSessionHasNoErrors();
        $this->assertSame($all, ShariahRuleVersion::current()->prohibited_sectors, 'Stored in the order of the sector list.');
    }

    // ---- Validation: blank, invalid and valid -----------------------------------------------

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidInputs(): array
    {
        return [
            'TC-32-08 reason blank' => [['reason' => ''], 'reason', 'Say why the rules are changing. It is kept with this version.'],
            'TC-32-09 reason too short' => [['reason' => 'Because'], 'reason', 'Write at least 10 characters so the reason is clear in the history.'],
            'TC-32-10 reason too long' => [['reason' => str_repeat('a', 501)], 'reason', 'Keep the reason to 500 characters or fewer.'],
            'TC-32-11 no contract allowed' => [['allowed_contracts' => []], 'allowed_contracts', 'Keep at least one Shariah contract allowed, or Shariah requests can’t be made at all.'],
            'TC-32-12 conventional is not a Shariah contract' => [['allowed_contracts' => ['murabahah', 'conventional']], 'allowed_contracts.1', 'Choose Murabahah, Mudarabah or both.'],
            'TC-32-13 unknown sector' => [['prohibited_sectors' => ['space_mining']], 'prohibited_sectors.0', 'Choose the prohibited sectors from the list.'],
            'TC-32-14 prohibited sectors missing' => [['prohibited_sectors' => null], 'prohibited_sectors', 'Choose the prohibited sectors from the list.'],
            'TC-32-15 nothing changed' => [[], 'rules', 'Nothing has changed from version 1. Change a sector or a contract before saving.'],
        ];
    }

    #[DataProvider('invalidInputs')]
    public function test_invalid_rules_are_refused_and_save_nothing(array $overrides, string $field, string $message): void
    {
        $this->save(self::input($overrides))->assertRedirect('/admin/shariah-rules')->assertSessionHasErrors([$field => $message]);

        $this->assertSame(1, ShariahRuleVersion::count());
        $this->assertSame(0, AuditLog::where('action', 'shariah_rules.updated')->count());
    }

    public function test_tc_32_15b_nothing_changed_is_reported_together_with_a_blank_reason(): void
    {
        $this->save(self::input(['reason' => '']))->assertSessionHasErrors(['rules', 'reason']);
        $this->assertSame(1, ShariahRuleVersion::count());
    }

    public function test_tc_32_16_the_same_rules_in_another_order_count_as_unchanged(): void
    {
        $this->save(self::input(['prohibited_sectors' => array_reverse(self::V1_SECTORS), 'allowed_contracts' => ['mudarabah', 'murabahah']]))
            ->assertSessionHasErrors('rules');
        $this->assertSame(1, ShariahRuleVersion::count());
    }

    // ---- The version table protects itself ----------------------------------------------------

    public function test_tc_32_17_a_version_cannot_be_edited_or_deleted_through_the_model(): void
    {
        $v1 = ShariahRuleVersion::current();

        $v1->reason = 'Rewritten history';
        $this->assertThrows(fn () => $v1->save(), ContractRuleViolation::class);
        $this->assertThrows(fn () => $v1->delete(), ContractRuleViolation::class);
        $this->assertSame(1, ShariahRuleVersion::count());
    }

    public function test_tc_32_18_the_database_refuses_a_version_with_no_allowed_contract(): void
    {
        $this->assertCheckViolated('shariah_rule_versions_contracts_check', fn () => DB::table('shariah_rule_versions')->insert([
            'version' => 2, 'prohibited_sectors' => '[]', 'allowed_contracts' => '[]', 'reason' => 'Testing the CHECK', 'created_at' => now(),
        ]));
        $this->assertCheckViolated('shariah_rule_versions_version_check', fn () => DB::table('shariah_rule_versions')->insert([
            'version' => 0, 'prohibited_sectors' => '[]', 'allowed_contracts' => '["murabahah"]', 'reason' => 'Testing the CHECK', 'created_at' => now(),
        ]));
    }

    // ---- After a save: requests already in a newly prohibited sector ----------------------------

    /** A request from an SME in $sector, or from an individual when $sector is null. */
    private static function campaignIn(?string $sector, string $contract, string $state): Campaign
    {
        $profile = $sector === null
            ? BorrowerProfile::factory()->individual()->create()
            : BorrowerProfile::factory()->create(['sector' => $sector]);
        $factory = Campaign::factory()->{$contract}()->for($profile->user, 'borrower');

        return match ($state) {
            'live' => $factory->live()->create(),
            'submitted' => $factory->submitted()->create(),
            'funded' => $factory->create(['status' => Campaign::STATUS_FUNDED, 'funded_at' => now()]),
        };
    }

    public function test_tc_32_19_newly_prohibiting_a_sector_lists_its_open_shariah_requests_without_changing_them(): void
    {
        $submitted = self::campaignIn('tourism', 'murabahah', 'submitted');
        $live = self::campaignIn('tourism', 'mudarabah', 'live');
        // Not listed: conventional, another sector, an individual, or no longer open.
        self::campaignIn('tourism', 'conventional', 'live');
        self::campaignIn('retail', 'murabahah', 'live');
        self::campaignIn(null, 'murabahah', 'live');
        self::campaignIn('tourism', 'murabahah', 'funded');

        $this->save(self::input(['prohibited_sectors' => [...self::V1_SECTORS, 'tourism']]))->assertRedirect('/admin/shariah-rules');

        $this->actingAs($this->admin)->get('/admin/shariah-rules')
            ->assertInertia(fn (Assert $page) => $page
                ->where('saved.version', 2)
                ->where('saved.newly_prohibited', ['Tourism and hospitality'])
                // Waiting for review first, then live.
                ->has('saved.affected', 2)
                ->where('saved.affected.0.id', $submitted->id)
                ->where('saved.affected.0.status', 'submitted')
                ->where('saved.affected.0.contract_type', 'murabahah')
                ->where('saved.affected.0.sector_label', 'Tourism and hospitality')
                ->where('saved.affected.0.url', "/admin/campaigns/{$submitted->id}")
                ->where('saved.affected.1.id', $live->id)
                ->where('saved.affected.1.status', 'live'));

        // Nothing was changed automatically.
        $this->assertSame(Campaign::STATUS_SUBMITTED, $submitted->fresh()->status);
        $this->assertSame(Campaign::STATUS_LIVE, $live->fresh()->status);
        $this->assertSame(1, $live->fresh()->shariahRuleVersion->version, 'It keeps the rules it was checked against.');

        // The notice is shown once, right after the save.
        $this->actingAs($this->admin)->get('/admin/shariah-rules')->assertInertia(fn (Assert $page) => $page->where('saved', null));
    }

    public function test_tc_32_20_a_newly_prohibited_sector_with_no_open_shariah_requests_lists_none(): void
    {
        self::campaignIn('retail', 'murabahah', 'live');

        $this->save(self::input(['prohibited_sectors' => [...self::V1_SECTORS, 'tourism']]));

        $this->actingAs($this->admin)->get('/admin/shariah-rules')
            ->assertInertia(fn (Assert $page) => $page->where('saved.newly_prohibited', ['Tourism and hospitality'])->has('saved.affected', 0));
    }

    public function test_tc_32_21_a_save_that_prohibits_nothing_new_lists_nothing(): void
    {
        self::campaignIn('alcohol_tobacco', 'murabahah', 'live');

        $this->save(self::input(['allowed_contracts' => ['murabahah']]));

        $this->actingAs($this->admin)->get('/admin/shariah-rules')
            ->assertInertia(fn (Assert $page) => $page->where('saved.newly_prohibited', [])->has('saved.affected', 0));
    }

    // ---- Wording ----------------------------------------------------------------------------

    public function test_tc_32_22_the_admin_messages_and_summaries_never_say_interest_or_guaranteed(): void
    {
        $this->save(self::input(['prohibited_sectors' => ['tourism'], 'allowed_contracts' => ['mudarabah']]));
        $status = session('status');
        $this->save(self::input(['prohibited_sectors' => [], 'allowed_contracts' => ['murabahah', 'mudarabah']]));
        $response = $this->actingAs($this->admin)->get('/admin/shariah-rules');
        $history = collect($response->viewData('page')['props']['history'])->flatMap(fn (array $row) => $row['changes'])->all();

        $texts = [...array_values((new ShariahRulesRequest)->messages()), ...$history, $status];
        foreach ($texts as $text) {
            $this->assertSame([], RiskWording::bannedWordsIn($text, RiskWording::SHARIAH_BANNED), $text);
        }
    }
}
