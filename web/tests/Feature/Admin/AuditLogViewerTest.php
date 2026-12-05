<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\User;
use App\Services\AccountSuspension;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Tests\TestCase;

/**
 * PB-41: the audit log viewer. Administrators only; newest first; filters by area, by who acted
 * and by period; search by any reference, action or person; one entry's details on its own page.
 * Read-only: the viewer has no write routes, and the model refuses to change or delete an entry.
 */
class AuditLogViewerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $investor;

    private Campaign $campaign;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create(['name' => 'Platform Admin']);
        $this->investor = User::factory()->investor()->verified()->create(['name' => 'Aishath Nuha']);
        $this->campaign = Campaign::factory()->murabahah()->submitted()->create();

        Carbon::setTestNow('2026-11-01 09:00');
        AuditLog::record('campaign.funded', $this->campaign, ['raised' => '50000.00']); // the platform: no one signed in
        Carbon::setTestNow('2026-12-01 10:00');
        AuditLog::record('wallet.top_up', $this->investor, ['amount' => '2000.00'], $this->investor);
        Carbon::setTestNow('2026-12-05 11:00');
        app(AccountSuspension::class)->suspend($this->investor, $this->admin, 'Documents found to be forged.');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return list<string> */
    private function actions(string $query = ''): array
    {
        return array_column($this->actingAs($this->admin)->get("/admin/audit-log?{$query}")->assertOk()->inertiaProps('entries.data'), 'action');
    }

    public function test_tc_41_01_only_administrators_see_the_audit_log(): void
    {
        $entry = AuditLog::first();
        $customer = User::factory()->sme()->verified()->create();

        $this->actingAs($customer)->get('/admin/audit-log')->assertForbidden();
        $this->actingAs($customer)->get("/admin/audit-log/{$entry->id}")->assertForbidden();
        auth()->logout();
        $this->get('/admin/audit-log')->assertRedirect('/login');
    }

    public function test_tc_41_02_entries_are_newest_first_with_who_what_when_and_about_what(): void
    {
        $this->assertSame(['user.suspended', 'wallet.top_up', 'campaign.funded'], $this->actions());

        $rows = $this->actingAs($this->admin)->get('/admin/audit-log')->inertiaProps('entries.data');
        $this->assertSame('Account suspended', $rows[0]['label']);
        $this->assertSame('Accounts and KYC', $rows[0]['area']);
        $this->assertSame(['name' => 'Platform Admin', 'ref' => $this->admin->ref, 'account_type' => 'admin', 'url' => route('admin.users.show', $this->admin)], $rows[0]['actor']);
        $this->assertSame(['kind' => 'User', 'ref' => $this->investor->ref, 'url' => route('admin.users.show', $this->investor)], $rows[0]['subject']);
        $this->assertSame([['label' => 'Reason', 'value' => 'Documents found to be forged.'], ['label' => 'Status before', 'value' => 'verified']], $rows[0]['details']);
        $this->assertSame('The platform', $rows[2]['actor']['name']);
        $this->assertMatchesRegularExpression('/^AUD-[0-9A-HJKMNP-TV-Z]{6}$/', $rows[0]['ref']);
    }

    public function test_tc_41_03_filters_by_area_by_who_acted_and_by_period(): void
    {
        $this->assertSame(['user.suspended'], $this->actions('area=accounts'));
        $this->assertSame(['wallet.top_up'], $this->actions('area=money'));
        $this->assertSame(['campaign.funded'], $this->actions('area=campaigns'));
        $this->assertSame(['user.suspended'], $this->actions('actor=admin'));
        $this->assertSame(['wallet.top_up'], $this->actions('actor=user'));
        $this->assertSame(['campaign.funded'], $this->actions('actor=platform'));
        Carbon::setTestNow('2026-12-05 18:00');
        $this->assertSame(['user.suspended'], $this->actions('period=today'));
        $this->assertSame(['user.suspended', 'wallet.top_up'], $this->actions('period=7d'));
        $this->assertSame(['user.suspended', 'wallet.top_up', 'campaign.funded'], $this->actions('period=nonsense'));
    }

    public function test_tc_41_04_search_finds_an_entry_by_any_reference_action_or_person(): void
    {
        $suspension = AuditLog::where('action', 'user.suspended')->sole();

        $this->assertSame(['user.suspended'], $this->actions('search='.$suspension->ref));
        $this->assertSame(['user.suspended', 'wallet.top_up'], $this->actions('search='.$this->investor->ref));
        $this->assertSame(['campaign.funded'], $this->actions('search='.$this->campaign->ref));
        $this->assertSame(['user.suspended'], $this->actions('search=Platform+Admin'));
        $this->assertSame(['wallet.top_up'], $this->actions('search=top_up'));
        $this->assertSame(['user.suspended', 'wallet.top_up', 'campaign.funded'], $this->actions('sort=when&dir=desc'));
        $this->assertSame(['campaign.funded', 'wallet.top_up', 'user.suspended'], $this->actions('sort=when&dir=asc'));
    }

    public function test_tc_41_05_an_entry_page_shows_every_detail_the_ip_address_and_links_to_the_record(): void
    {
        $entry = AuditLog::where('action', 'campaign.funded')->sole();

        $this->actingAs($this->admin)->get("/admin/audit-log/{$entry->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/AuditLog/Show')
            ->where('entry.ref', $entry->ref)
            ->where('entry.label', 'Campaign funded')
            ->where('entry.actor.name', 'The platform')
            ->where('entry.subject', ['kind' => 'Campaign', 'ref' => $this->campaign->ref, 'url' => route('admin.campaigns.show', $this->campaign)])
            ->where('entry.details', [['label' => 'Raised', 'value' => '50000.00']])
            ->where('entry.ip_address', '127.0.0.1')
            ->where('back.url', '/admin/audit-log'));
    }

    public function test_tc_41_06_the_viewer_has_no_write_routes(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => str_starts_with($route->uri(), 'admin/audit-log'));

        $this->assertCount(2, $routes);
        foreach ($routes as $route) {
            $this->assertSame(['GET', 'HEAD'], $route->methods(), $route->uri());
        }

        $entry = AuditLog::first();
        foreach (['post', 'put', 'patch', 'delete'] as $method) {
            $this->actingAs($this->admin)->{$method}("/admin/audit-log/{$entry->id}")->assertStatus(405);
            $this->actingAs($this->admin)->{$method}('/admin/audit-log')->assertStatus(405);
        }
        $this->assertSame(3, AuditLog::count());
    }

    public function test_tc_41_07_an_entry_cannot_be_changed_or_deleted_through_the_model(): void
    {
        $entry = AuditLog::where('action', 'wallet.top_up')->sole();

        try {
            $entry->update(['action' => 'wallet.withdrawal']);
            $this->fail('An audit entry was changed.');
        } catch (LogicException $e) {
            $this->assertSame('Audit entries are read-only.', $e->getMessage());
        }
        try {
            $entry->delete();
            $this->fail('An audit entry was deleted.');
        } catch (LogicException $e) {
            $this->assertSame('Audit entries are read-only.', $e->getMessage());
        }
        $this->assertSame('wallet.top_up', $entry->fresh()->action);
        $this->assertSame(3, AuditLog::count());
    }

    public function test_tc_41_08_an_audit_reference_opens_its_entry_from_the_admin_search(): void
    {
        $entry = AuditLog::where('action', 'user.suspended')->sole();

        $this->actingAs($this->admin)->get('/admin/search?q='.$entry->ref)->assertRedirect("/admin/audit-log/{$entry->id}");
    }
}
