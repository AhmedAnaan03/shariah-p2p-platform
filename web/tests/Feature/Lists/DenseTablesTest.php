<?php

namespace Tests\Feature\Lists;

use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\User;
use App\Services\ShariahCompliance;
use App\Services\ShariahRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesOnboardedUsers;
use Tests\TestCase;

/**
 * PB-68: the admin lists are dense tables sorted, filtered and paginated on the server. A sort or
 * page size the table doesn't offer falls back to its default, like a filter; the id breaks ties
 * so a page never repeats or skips a row; and the search finds a record by its reference.
 */
class DenseTablesTest extends TestCase
{
    use CreatesOnboardedUsers, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('kyc');
        $this->admin = User::factory()->admin()->create();
    }

    /** @return array<string, mixed> */
    private function campaigns(string $query = ''): array
    {
        return $this->actingAs($this->admin)->get("/admin/campaigns?{$query}")->assertOk()->inertiaProps();
    }

    private function seedReview(): void
    {
        foreach ([['Bakery oven', 30_000], ['Delivery van', 120_000], ['Cold room', 75_000]] as $i => [$title, $amount]) {
            Campaign::factory()->murabahah()->submitted()->create(['title' => $title, 'amount_requested' => $amount, 'submitted_at' => Carbon::parse('2026-11-01')->addDays($i)]);
        }
        Campaign::factory()->mudarabah()->submitted()->create(['title' => 'Fishing boat', 'amount_requested' => 50_000, 'submitted_at' => '2026-11-10']);
    }

    public function test_tc_68_t01_the_review_tab_is_oldest_first_by_default(): void
    {
        $this->seedReview();
        $props = $this->campaigns();

        $this->assertSame(['Bakery oven', 'Delivery van', 'Cold room', 'Fishing boat'], array_column($props['campaigns']['data'], 'title'));
        $this->assertSame(['sort' => 'submitted', 'dir' => 'asc', 'per_page' => 25], $props['table']);
    }

    public function test_tc_68_t02_any_offered_column_sorts_both_ways(): void
    {
        $this->seedReview();

        $this->assertSame(['Bakery oven', 'Fishing boat', 'Cold room', 'Delivery van'], array_column($this->campaigns('sort=amount&dir=asc')['campaigns']['data'], 'title'));
        $this->assertSame(['Delivery van', 'Cold room', 'Fishing boat', 'Bakery oven'], array_column($this->campaigns('sort=amount&dir=desc')['campaigns']['data'], 'title'));
        $this->assertSame(['Bakery oven', 'Cold room', 'Delivery van', 'Fishing boat'], array_column($this->campaigns('sort=title&dir=asc')['campaigns']['data'], 'title'));
    }

    public function test_tc_68_t03_an_unknown_sort_direction_or_page_size_falls_back_to_the_default(): void
    {
        $this->seedReview();

        foreach (['sort=password&dir=asc', 'sort=amount;drop&dir=asc', 'sort=amount&dir=sideways&per_page=7', 'per_page=1000', 'per_page=-25'] as $query) {
            $table = $this->campaigns($query)['table'];
            $this->assertContains($table['sort'], ['submitted', 'amount'], $query);
            $this->assertContains($table['dir'], ['asc', 'desc'], $query);
            $this->assertSame(25, $table['per_page'], $query);
        }
        $this->assertSame(['sort' => 'submitted', 'dir' => 'asc', 'per_page' => 25], $this->campaigns('sort=password&dir=desc')['table']);
    }

    public function test_tc_68_t04_pages_of_25_50_or_100_never_repeat_or_skip_a_row(): void
    {
        // 60 requests with the same amount: only the id tells them apart.
        Campaign::factory()->murabahah()->submitted()->count(60)->create(['amount_requested' => 10_000, 'submitted_at' => '2026-11-01']);

        $seen = [];
        foreach ([1, 2, 3] as $page) {
            $props = $this->campaigns("sort=amount&dir=asc&page={$page}");
            $this->assertSame(60, $props['campaigns']['total']);
            $seen = [...$seen, ...array_column($props['campaigns']['data'], 'id')];
        }
        $this->assertCount(60, $seen);
        $this->assertCount(60, array_unique($seen));

        $this->assertCount(50, $this->campaigns('per_page=50')['campaigns']['data']);
        $this->assertCount(60, $this->campaigns('per_page=100')['campaigns']['data']);
        $this->assertSame(1, $this->campaigns('per_page=100')['campaigns']['last_page']);
    }

    public function test_tc_68_t05_search_by_reference_and_filters_apply_with_the_sort(): void
    {
        $this->seedReview();
        $boat = Campaign::where('title', 'Fishing boat')->sole();

        $this->assertSame(['Fishing boat'], array_column($this->campaigns('search='.strtolower($boat->ref))['campaigns']['data'], 'title'));
        $this->assertSame(['Delivery van', 'Cold room', 'Bakery oven'], array_column($this->campaigns('contract=murabahah&sort=amount&dir=desc')['campaigns']['data'], 'title'));
    }

    public function test_tc_68_t06_every_status_has_a_tab_with_its_count(): void
    {
        $this->seedReview();
        Campaign::factory()->murabahah()->live(now()->addDays(10))->create();
        $tabs = collect($this->campaigns()['tabs'])->keyBy('value');

        $this->assertSame(['review', 'live', 'funded', 'repaying', 'completed', 'rejected', 'failed', 'suspended'], $tabs->keys()->all());
        $this->assertSame('Not funded', $tabs['failed']['label']);
        $this->assertSame(4, $tabs['review']['count']);
        $this->assertSame(1, $tabs['live']['count']);
        $this->assertCount(1, $this->campaigns('tab=live')['campaigns']['data']);
    }

    public function test_tc_68_t07_the_verification_queue_sorts_by_name_and_finds_a_reference(): void
    {
        $zara = $this->onboardedBorrower(['name' => 'Zara Ahmed', 'created_at' => '2026-11-01']);
        $this->onboardedInvestor(['name' => 'Ali Hassan', 'created_at' => '2026-11-02']);
        $names = fn (string $query) => array_column($this->actingAs($this->admin)->get("/admin/verifications?{$query}")->assertOk()->inertiaProps('applicants.data'), 'name');

        $this->assertSame(['Zara Ahmed', 'Ali Hassan'], $names(''));
        $this->assertSame(['Ali Hassan', 'Zara Ahmed'], $names('sort=name&dir=asc'));
        $this->assertSame(['Zara Ahmed'], $names('search='.$zara->fresh()->ref));
    }

    public function test_tc_68_t09_an_open_row_has_the_rules_version_and_any_compliance_warning(): void
    {
        $tourism = BorrowerProfile::factory()->create(['sector' => 'tourism'])->user;
        $retail = BorrowerProfile::factory()->create(['sector' => 'retail'])->user;
        $blocked = Campaign::factory()->murabahah()->live()->for($tourism, 'borrower')->create(['title' => 'Guest house']);
        Campaign::factory()->murabahah()->live()->for($retail, 'borrower')->create(['title' => 'Corner shop']);
        Campaign::factory()->conventional()->live()->create(['title' => 'Conventional loan']);
        app(ShariahRules::class)->update($this->admin, ['tourism'], ['murabahah', 'mudarabah'], 'Rules changed for the test.');

        $rows = collect($this->campaigns('tab=live')['campaigns']['data'])->keyBy('title');

        $this->assertSame(ShariahCompliance::pledgeRefusal($blocked), $rows['Guest house']['compliance_warning']);
        $this->assertNotNull($rows['Guest house']['compliance_warning']);
        $this->assertNull($rows['Corner shop']['compliance_warning']);
        $this->assertNull($rows['Conventional loan']['compliance_warning']);
        // Checked against version 1 when it was created; the change above made version 2.
        $this->assertSame(1, $rows['Guest house']['rules_version']);
        $this->assertNull($rows['Conventional loan']['rules_version']);
    }

    public function test_tc_68_t08_each_row_links_to_its_record(): void
    {
        $this->seedReview();
        foreach ($this->campaigns()['campaigns']['data'] as $row) {
            $this->assertSame(route('admin.campaigns.show', $row['id']), $row['url']);
            $this->assertMatchesRegularExpression('/^CMP-[0-9A-HJKMNP-TV-Z]{6}$/', $row['ref']);
        }
    }
}
