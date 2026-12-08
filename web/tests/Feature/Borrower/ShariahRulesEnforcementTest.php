<?php

namespace Tests\Feature\Borrower;

use App\Models\AuditLog;
use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\ShariahRuleVersion;
use App\Models\User;
use App\Services\CampaignSubmissionService;
use App\Services\ShariahRules;
use App\Support\RiskWording;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\GivesCreditReports;
use Tests\TestCase;

/**
 * PB-32: the Shariah rules apply to new requests immediately (acceptance criterion 2). A
 * Murabahah or Mudarabah request is refused when its contract is switched off or the SME's
 * sector is prohibited; conventional requests and individuals are never limited by them. A
 * Shariah request keeps the rules version it was checked against, and existing requests are not
 * touched when the rules change.
 */
class ShariahRulesEnforcementTest extends TestCase
{
    use GivesCreditReports, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-02 10:00:00');
        Storage::fake('kyc');
        $this->admin = User::factory()->admin()->create();
    }

    private static function borrower(?string $sector = 'retail'): User
    {
        $profile = $sector === null
            ? BorrowerProfile::factory()->individual()->create()
            : BorrowerProfile::factory()->create(['sector' => $sector]);
        $profile->user->forceFill(['status' => 'verified', 'kyc_reviewed_at' => now()])->save();
        self::giveCreditReport($profile->user);

        return $profile->user;
    }

    /** @return array<string, array<string, string>> */
    private const TERMS = [
        'conventional' => ['contract_type' => 'conventional', 'interest_rate_percent' => '8.5'],
        'murabahah' => ['contract_type' => 'murabahah', 'markup_amount' => '9000', 'asset_description' => 'Refrigerated delivery van'],
        'mudarabah' => ['contract_type' => 'mudarabah', 'investor_profit_share_percent' => '60'],
    ];

    private function submit(User $borrower, string $contract)
    {
        return $this->actingAs($borrower)->from('/borrower/campaigns/create')->post('/borrower/campaigns', [
            ...CampaignSubmissionTest::validInput(),
            'interest_rate_percent' => null,
            ...self::TERMS[$contract],
        ]);
    }

    /** Save new rules as the administrator, as the admin page does. */
    private function rules(array $sectors, array $contracts = ['murabahah', 'mudarabah']): void
    {
        app(ShariahRules::class)->update($this->admin, $sectors, $contracts, 'Rules changed for the test.');
    }

    // ---- Prohibited sectors ---------------------------------------------------------------------

    /**
     * @return array<string, array{string, string}>
     */
    public static function prohibitedSectorsAndShariahContracts(): array
    {
        $cases = [];
        foreach (['alcohol_tobacco', 'conventional_finance', 'gambling_adult_entertainment'] as $sector) {
            foreach (['murabahah', 'mudarabah'] as $contract) {
                $cases["TC-32-E01 {$sector} {$contract}"] = [$sector, $contract];
            }
        }

        return $cases;
    }

    #[DataProvider('prohibitedSectorsAndShariahContracts')]
    public function test_an_sme_in_a_prohibited_sector_cannot_make_a_shariah_request(string $sector, string $contract): void
    {
        $label = mb_strtolower(BorrowerProfile::SECTORS[$sector]);

        $this->submit(self::borrower($sector), $contract)
            ->assertRedirect('/borrower/campaigns/create')
            ->assertSessionHasErrors(['contract_type' => "Under the platform’s Shariah rules, businesses in {$label} can’t use a Murabahah or Mudarabah contract. Choose a conventional contract instead."]);

        $this->assertSame(0, Campaign::count());
    }

    public function test_tc_32_e02_an_sme_in_a_prohibited_sector_can_still_make_a_conventional_request(): void
    {
        $this->submit(self::borrower('conventional_finance'), 'conventional')->assertSessionHasNoErrors();

        $campaign = Campaign::sole();
        $this->assertSame('conventional', $campaign->contract_type);
        $this->assertNull($campaign->shariah_rule_version_id, 'A conventional request is not checked against the Shariah rules.');
    }

    public function test_tc_32_e03_an_individual_has_no_sector_so_is_never_refused_for_one(): void
    {
        $this->rules(array_keys(BorrowerProfile::SECTORS));

        $this->submit(self::borrower(null), 'murabahah')->assertSessionHasNoErrors();
        $this->assertSame('murabahah', Campaign::sole()->contract_type);
    }

    public function test_tc_32_e04_an_sme_in_an_allowed_sector_makes_a_shariah_request_that_records_the_rules_version(): void
    {
        $this->rules(['tourism']);

        $this->submit(self::borrower('retail'), 'mudarabah')->assertSessionHasNoErrors();

        $campaign = Campaign::sole();
        $this->assertSame(2, $campaign->shariahRuleVersion->version);
        $this->assertSame(2, AuditLog::where('action', 'campaign.submitted')->sole()->details['shariah_rule_version']);
    }

    // ---- Allowed contracts ---------------------------------------------------------------------

    public function test_tc_32_e05_a_switched_off_contract_is_refused_and_the_other_still_works(): void
    {
        $this->rules([], ['murabahah']);
        $borrower = self::borrower();

        $this->submit($borrower, 'mudarabah')
            ->assertSessionHasErrors(['contract_type' => 'Mudarabah requests are not being accepted at the moment. Choose another contract type.']);
        $this->assertSame(0, Campaign::count());

        $this->submit($borrower, 'murabahah')->assertSessionHasNoErrors();
        $this->submit($borrower, 'conventional')->assertSessionHasNoErrors();
        $this->assertSame(['murabahah', 'conventional'], Campaign::orderBy('id')->pluck('contract_type')->all());
    }

    // ---- Immediately, and only for new requests (acceptance criterion 2) ------------------------------

    public function test_tc_32_e06_rules_saved_on_the_admin_page_apply_to_the_very_next_request(): void
    {
        $borrower = self::borrower('tourism');
        $this->submit($borrower, 'murabahah')->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->post('/admin/shariah-rules', [
            'prohibited_sectors' => ['alcohol_tobacco', 'conventional_finance', 'gambling_adult_entertainment', 'tourism'],
            'allowed_contracts' => ['murabahah', 'mudarabah'],
            'reason' => 'Tourism prohibited for the test.',
        ])->assertSessionHasNoErrors();

        $this->submit($borrower, 'murabahah')->assertSessionHasErrors('contract_type');
        $this->assertSame(1, Campaign::count());
    }

    public function test_tc_32_e07_rules_saved_after_validation_are_still_applied_inside_the_submission(): void
    {
        // The form was validated on version 1; an administrator saves version 2 before the
        // submission's transaction runs.
        $borrower = self::borrower();
        $this->rules([], ['murabahah']);

        try {
            app(CampaignSubmissionService::class)->submit($borrower, [
                ...CampaignSubmissionTest::validInput(),
                'interest_rate_percent' => null,
                ...self::TERMS['mudarabah'],
            ]);
            $this->fail('The submission should have been refused.');
        } catch (ValidationException $e) {
            $this->assertSame(['contract_type' => ['Mudarabah requests are not being accepted at the moment. Choose another contract type.']], $e->errors());
        }

        $this->assertSame(0, Campaign::count());
        $this->assertSame(0, AuditLog::where('action', 'campaign.submitted')->count());
    }

    public function test_tc_32_e08_requests_made_before_a_change_are_not_touched(): void
    {
        $live = Campaign::factory()->mudarabah()->live()->for(self::borrower('tourism'), 'borrower')->create();
        $submitted = Campaign::factory()->murabahah()->submitted()->for(self::borrower('tourism'), 'borrower')->create();

        $this->rules(['tourism'], ['murabahah']);

        foreach ([[$live, Campaign::STATUS_LIVE], [$submitted, Campaign::STATUS_SUBMITTED]] as [$campaign, $status]) {
            $fresh = $campaign->fresh();
            $this->assertSame($status, $fresh->status);
            $this->assertSame(1, $fresh->shariahRuleVersion->version);
        }
    }

    // ---- The form mirrors the rules --------------------------------------------------------------

    public function test_tc_32_e09_the_form_disables_the_shariah_contracts_the_rules_refuse_for_this_borrower(): void
    {
        $prohibited = 'Under the platform’s Shariah rules, businesses in alcohol and tobacco can’t use a Murabahah or Mudarabah contract. Choose a conventional contract instead.';
        $this->actingAs(self::borrower('alcohol_tobacco'))->get('/borrower/campaigns/create')
            ->assertInertia(fn (Assert $page) => $page->where('unavailableContracts', ['murabahah' => $prohibited, 'mudarabah' => $prohibited]));

        $this->actingAs(self::borrower('retail'))->get('/borrower/campaigns/create')
            ->assertInertia(fn (Assert $page) => $page->where('unavailableContracts', []));

        $this->rules([], ['murabahah']);
        $this->actingAs(self::borrower('retail'))->get('/borrower/campaigns/create')
            ->assertInertia(fn (Assert $page) => $page->where('unavailableContracts', ['mudarabah' => 'Mudarabah requests are not being accepted at the moment. Choose another contract type.']));
    }

    public function test_tc_32_e10_the_admin_review_shows_the_rules_version_a_shariah_request_was_checked_against(): void
    {
        $shariah = Campaign::factory()->murabahah()->submitted()->create();
        $legacy = Campaign::factory()->murabahah()->submitted()->create(['shariah_rule_version_id' => null]);
        $conventional = Campaign::factory()->submitted()->create();

        $this->actingAs($this->admin)->get("/admin/campaigns/{$shariah->id}")->assertInertia(fn (Assert $page) => $page->where('shariahRuleVersion', 1));
        $this->actingAs($this->admin)->get("/admin/campaigns/{$legacy->id}")->assertInertia(fn (Assert $page) => $page->where('shariahRuleVersion', null));
        $this->actingAs($this->admin)->get("/admin/campaigns/{$conventional->id}")->assertInertia(fn (Assert $page) => $page->where('shariahRuleVersion', null));
    }

    // ---- Wording ----------------------------------------------------------------------------------

    public function test_tc_32_e11_every_refusal_never_says_interest_or_guaranteed_and_the_mudarabah_ones_never_speak_of_a_debt(): void
    {
        $refusals = [ShariahRuleVersion::contractName('murabahah').' requests are not being accepted at the moment. Choose another contract type.'];
        foreach (array_keys(BorrowerProfile::SECTORS) as $sector) {
            $profile = BorrowerProfile::factory()->make(['sector' => $sector]);
            $refusals[] = (new ShariahRuleVersion)->forceFill(['prohibited_sectors' => [$sector], 'allowed_contracts' => ['murabahah', 'mudarabah']])->refusalFor('mudarabah', $profile);
        }
        $mudarabah = (new ShariahRuleVersion)->forceFill(['prohibited_sectors' => [], 'allowed_contracts' => ['murabahah']])->refusalFor('mudarabah', null);

        foreach ([...$refusals, $mudarabah] as $text) {
            $this->assertNotNull($text);
            $this->assertSame([], RiskWording::bannedWordsIn($text, RiskWording::SHARIAH_BANNED), $text);
        }
        // Shown for a Mudarabah: the sector refusals and the switched-off message.
        foreach ([...array_slice($refusals, 1), $mudarabah] as $text) {
            $this->assertSame([], RiskWording::bannedWordsIn($text, RiskWording::MUDARABAH_BANNED), $text);
        }
    }
}
