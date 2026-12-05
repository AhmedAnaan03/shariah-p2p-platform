<?php

namespace Tests\Feature\Admin;

use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\CampaignBusinessDetails;
use App\Models\KycDocument;
use App\Models\User;
use App\Services\KycDocumentStore;
use App\Services\ShariahRules;
use App\Support\BusinessHealthInput;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The admin campaign review's evidence (PB-30 / PB-27 follow-up):
 *
 * - the bank statements card and the health check's documents check read the same statements
 *   (BusinessHealthInput::bankStatementFor), so they always agree, on the admin's and the
 *   borrower's page alike;
 * - the borrower card shows the business's sector with its status under the Shariah rules in
 *   force: "Allowed" or "Prohibited since rules vN", or "Individual: no sector".
 */
class CampaignReviewEvidenceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(KycDocumentStore::DISK);
        $this->admin = User::factory()->admin()->create();
    }

    private static function sme(string $sector = 'retail'): User
    {
        $user = BorrowerProfile::factory()->create(['sector' => $sector])->user;
        $user->forceFill(['status' => 'verified', 'kyc_reviewed_at' => now()])->save();

        return $user;
    }

    /**
     * Where the bank statements come from, and whether the documents check should count them.
     *
     * [how the request was made, statement status, days old, attached to the request itself, counted]
     *
     * @return array<string, array{string, ?string, int, bool, bool}>
     */
    public static function statements(): array
    {
        return [
            'TC-RV-01 PB-62: approved profile statements from this quarter' => ['pb62', 'approved', 10, false, true],
            'TC-RV-02 PB-62: none on file' => ['pb62', null, 0, false, false],
            'TC-RV-03 PB-62: older than a quarter' => ['pb62', 'approved', 91, false, false],
            'TC-RV-04 PB-62: still waiting for approval' => ['pb62', 'pending', 5, false, false],
            'TC-RV-05 PB-61: attached to the request' => ['pb61', 'pending', 30, true, true],
            'TC-RV-06 PB-61: attached but rejected' => ['pb61', 'rejected', 30, true, false],
            'TC-RV-07 PB-61: none attached' => ['pb61', null, 0, true, false],
        ];
    }

    #[DataProvider('statements')]
    public function test_the_bank_statements_card_and_the_documents_check_always_agree(string $made, ?string $status, int $daysOld, bool $onRequest, bool $counted): void
    {
        $borrower = self::sme();
        $campaign = Campaign::factory()->submitted()->for($borrower, 'borrower')->create(['amount_requested' => 120_000, 'tenure_months' => 36]);
        foreach (['business_registration', 'financial_statement'] as $type) {
            KycDocument::factory()->ofType($type)->for($borrower)->create(['status' => 'approved']);
        }
        $statement = $status === null ? null : KycDocument::factory()->ofType(KycDocument::TYPE_BANK_STATEMENT)->for($borrower)->create([
            'status' => $status,
            'created_at' => now()->subDays($daysOld),
            'campaign_id' => $onRequest ? $campaign->id : null,
        ]);

        if ($made === 'pb62') {
            // What submission saves (PB-62): the profile's figures, the statement counted, the result.
            CampaignBusinessDetails::factory()->for($campaign)->create(BusinessHealthInput::snapshot($campaign, $borrower->borrowerProfile));
        } else {
            CampaignBusinessDetails::factory()->for($campaign)->create();
        }

        foreach ([
            $this->actingAs($this->admin)->get("/admin/campaigns/{$campaign->id}"),
            $this->actingAs($borrower)->get("/borrower/campaigns/{$campaign->id}"),
        ] as $page) {
            [$card, $check] = self::cardAndCheck($page);

            // The two never disagree ...
            $this->assertSame($card !== null, $check['result'] === 'pass', "card and check disagree: {$check['sentence']}");
            $this->assertSame($card === null, str_contains(mb_strtolower($check['sentence']), 'bank statements for the last 3 months'));
            // ... and they are the expected statements.
            $this->assertSame($counted ? $statement->id : null, $card['id'] ?? null);
        }
    }

    /**
     * @return array{0: array<string, mixed>|null, 1: array<string, mixed>}
     */
    private static function cardAndCheck(TestResponse $page): array
    {
        $props = $page->assertOk()->viewData('page')['props'];
        $check = collect($props['health']['checks'])->firstWhere('key', 'documents');

        return [$props['bankStatement'], $check];
    }

    public function test_tc_rv_08_the_passing_documents_check_says_3_months_never_6(): void
    {
        $this->test_the_bank_statements_card_and_the_documents_check_always_agree('pb62', 'approved', 10, false, true);

        $campaign = Campaign::sole();
        $check = collect(BusinessHealthInput::resultFor($campaign)['checks'])->firstWhere('key', 'documents');
        $this->assertSame('Business registration, financial statements and the last 3 months of bank statements are on file.', $check['sentence']);
    }

    private function sectorShown(User $borrower): array
    {
        $campaign = Campaign::factory()->murabahah()->submitted()->for($borrower, 'borrower')->create();

        return $this->actingAs($this->admin)->get("/admin/campaigns/{$campaign->id}")->assertOk()->viewData('page')['props']['borrower'];
    }

    private function rules(array $sectors, array $contracts = ['murabahah', 'mudarabah']): void
    {
        app(ShariahRules::class)->update($this->admin, $sectors, $contracts, 'Rules changed for the test.');
    }

    public function test_tc_rv_09_an_allowed_sector_reads_allowed(): void
    {
        $borrower = $this->sectorShown(self::sme('retail'));

        $this->assertSame(['label' => 'Retail and trade', 'status' => 'Allowed', 'prohibited' => false], $borrower['sector']);
        $this->assertSame(['SME', true], [$borrower['account_label'], $borrower['verified']]);
    }

    public function test_tc_rv_10_a_sector_prohibited_from_the_first_rules_reads_since_v1(): void
    {
        $this->assertSame('Prohibited since rules v1', $this->sectorShown(self::sme('alcohol_tobacco'))['sector']['status']);
    }

    public function test_tc_rv_11_the_version_is_where_the_current_unbroken_run_began(): void
    {
        $borrower = self::sme('retail');
        $this->rules(['retail']);                              // v2: prohibited
        $this->rules(['retail'], ['murabahah']);               // v3: still prohibited
        $this->assertSame('Prohibited since rules v2', $this->sectorShown($borrower)['sector']['status']);

        $this->rules([]);                                      // v4: allowed again
        $this->assertSame('Allowed', $this->sectorShown($borrower)['sector']['status']);

        $this->rules(['retail']);                              // v5: prohibited again
        $sector = $this->sectorShown($borrower)['sector'];
        $this->assertSame(['Prohibited since rules v5', true], [$sector['status'], $sector['prohibited']]);
    }

    public function test_tc_rv_12_an_individual_has_no_sector(): void
    {
        $profile = BorrowerProfile::factory()->individual()->create();

        $borrower = $this->sectorShown($profile->user);

        $this->assertSame(['label' => 'Individual: no sector', 'status' => null, 'prohibited' => false], $borrower['sector']);
        $this->assertSame('Individual', $borrower['account_label']);
    }
}
