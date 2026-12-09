<?php

namespace Tests\Feature\Search;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\WalletLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * PB-71: the search endpoints themselves: when they search, the empty palette's quick links, the
 * rate limit and its quiet "Slow down", and that search text is never logged or stored.
 */
class SearchEndpointTest extends TestCase
{
    use RefreshDatabase;

    public function test_tc_71_e01_empty_text_gives_the_portal_s_quick_links_and_nothing_else(): void
    {
        $investor = User::factory()->investor()->verified()->create();
        $sme = User::factory()->sme()->verified()->create();
        $admin = User::factory()->admin()->create();

        $links = fn (User $user) => array_column($this->actingAs($user)->postJson('/search/suggestions', ['q' => ''])->assertOk()
            ->assertJsonPath('groups.0.key', 'pages')->assertJsonCount(1, 'groups')->json('groups.0.results'), 'title');

        $this->assertSame(['Overview', 'Marketplace', 'Wallet', 'Investments', 'Cash flow', 'Update KYC'], $links($investor));
        $this->assertSame(['Overview', 'Wallet', 'Financing requests', 'Cash flow', 'Update KYC', 'New financing request'], $links($sme));
        $this->assertSame(['Overview', 'Verifications', 'Campaigns', 'Users', 'Payments', 'Audit log'], $links($admin));
    }

    public function test_tc_71_e02_one_character_is_not_searched_but_a_reference_is(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->individual()->create();

        // Blank, one character, invalid, valid.
        $this->actingAs($admin)->postJson('/search/suggestions', ['q' => '   '])->assertJsonPath('groups.0.key', 'pages');
        $this->actingAs($admin)->postJson('/search/suggestions', ['q' => 'a'])->assertJsonPath('total', 0)->assertJsonPath('groups', []);
        $this->actingAs($admin)->postJson('/search/suggestions', ['q' => ['not', 'text']])->assertOk()->assertJsonPath('query', '');
        $this->actingAs($admin)->postJson('/search/suggestions', ['q' => strtolower($user->ref)])
            ->assertJsonPath('exact.ref', $user->ref)->assertJsonPath('exact.url', route('admin.users.show', $user));
    }

    public function test_tc_71_e03_past_60_a_minute_the_answer_is_a_quiet_slow_down(): void
    {
        $user = User::factory()->investor()->verified()->create();
        $other = User::factory()->investor()->verified()->create();

        for ($i = 0; $i < 60; $i++) {
            $this->actingAs($user)->postJson('/search/suggestions', ['q' => 'wallet'])->assertOk();
        }
        $this->actingAs($user)->postJson('/search/suggestions', ['q' => 'wallet'])
            ->assertStatus(429)->assertExactJson(['throttled' => true]);
        // The search page shares the limit, and says so on the page rather than with an error.
        $this->actingAs($user)->get('/search?q=wallet')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Search')->where('throttled', true)->where('total', 0));
        // Per user: someone else is unaffected.
        $this->actingAs($other)->postJson('/search/suggestions', ['q' => 'wallet'])->assertOk();
    }

    public function test_tc_71_e04_search_text_is_never_logged_or_stored(): void
    {
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
            $logged[] = $event->message.' '.json_encode($event->context);
        });
        $user = User::factory()->investor()->verified()->create();
        $admin = User::factory()->admin()->create();
        $secret = 'zq-private-term-7731';
        $tables = fn () => collect(DB::select("select table_name as name from information_schema.tables where table_schema = database() and table_type = 'BASE TABLE'"))->pluck('name');
        $audits = AuditLog::count();

        foreach ([$user, $admin] as $as) {
            $this->actingAs($as)->postJson('/search/suggestions', ['q' => $secret])->assertOk();
            $this->actingAs($as)->get('/search?q='.$secret)->assertOk();
        }

        $this->assertSame([], array_filter($logged, fn (string $line) => str_contains($line, $secret)));
        $this->assertSame($audits, AuditLog::count());
        foreach ($tables() as $table) {
            foreach (DB::getSchemaBuilder()->getColumnListing($table) as $column) {
                $this->assertFalse(DB::table($table)->where($column, 'like', "%{$secret}%")->exists(), "The search text was stored in {$table}.{$column}.");
            }
        }
    }

    public function test_tc_71_e05_users_have_the_search_page_too(): void
    {
        $user = User::factory()->investor()->verified()->create();

        // One match with a page opens it; several are listed in their groups.
        $this->actingAs($user)->get('/search?q=wallet')->assertRedirect('/individual/wallet');
        $this->actingAs($user)->get('/search?q=in')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Search')
            ->where('query', 'in')->where('groups.0.key', 'pages')->where('groups.0.label', 'Pages')->where('throttled', false));
        $this->actingAs($user)->get('/search')->assertOk()->assertInertia(fn (Assert $page) => $page->where('query', ''));
        auth()->logout();
        $this->get('/search?q=wallet')->assertRedirect('/login');
    }

    public function test_tc_71_e06_records_are_called_your_records_for_users(): void
    {
        $user = User::factory()->investor()->verified()->create();
        app(WalletLedger::class)->topUp($user, 500_00);

        $this->actingAs($user)->postJson('/search/suggestions', ['q' => 'top-up'])
            ->assertJsonPath('groups.0.label', 'Your records')
            ->assertJsonPath('groups.0.results.0.type', 'Wallet transaction')
            ->assertJsonPath('groups.0.results.0.amount', '500.00');
    }
}
