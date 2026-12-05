<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\User;
use App\Services\AccountSuspension;
use App\Services\WalletLedger;
use App\Support\Legal\LegalAcceptances;
use App\Support\Legal\LegalDocuments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * PB-43: the administrator's user management. Suspending needs a reason, signs the account out
 * everywhere and stops it signing in; reinstating restores the status it had; a closure happens
 * only when nothing is open; every action is audit-logged; administrators only.
 */
class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        // The app keeps sessions in the database (.env.example); phpunit.xml uses the array
        // driver, which has no sessions to end. These tests use the app's driver.
        config(['session.driver' => 'database']);
        $this->admin = User::factory()->admin()->create(['name' => 'Platform Admin']);
    }

    private function verifiedInvestor(array $attributes = []): User
    {
        $user = User::factory()->investor()->verified()->create($attributes);
        LegalAcceptances::record($user, LegalDocuments::AT_REGISTRATION, 'registration', '10.0.0.5');

        return $user;
    }

    private function suspend(User $user, string $reason = 'Documents found to be forged.')
    {
        return $this->actingAs($this->admin)->from("/admin/users/{$user->id}")->post("/admin/users/{$user->id}/suspend", ['reason' => $reason]);
    }

    private function addSession(User $user, string $id): void
    {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'ip_address' => '10.0.0.5', 'user_agent' => 'Test', 'payload' => '', 'last_activity' => now()->timestamp]);
    }

    public function test_tc_43_01_only_administrators_reach_user_management(): void
    {
        $user = $this->verifiedInvestor();
        $sme = User::factory()->sme()->verified()->create();

        foreach ([$user, $sme] as $customer) {
            $this->actingAs($customer)->get('/admin/users')->assertForbidden();
            $this->actingAs($customer)->get("/admin/users/{$user->id}")->assertForbidden();
            $this->actingAs($customer)->post("/admin/users/{$user->id}/suspend", ['reason' => 'Not allowed to do this.'])->assertForbidden();
            $this->actingAs($customer)->post("/admin/users/{$user->id}/reinstate")->assertForbidden();
            $this->actingAs($customer)->post("/admin/users/{$user->id}/close", ['request' => 'Not allowed to do this.'])->assertForbidden();
        }
        auth()->logout();
        $this->get('/admin/users')->assertRedirect('/login');
        $this->assertSame('verified', $user->fresh()->status);
    }

    public function test_tc_43_02_the_list_is_newest_first_and_filters_by_type_status_and_search(): void
    {
        $old = $this->verifiedInvestor(['name' => 'Ali Hassan', 'created_at' => now()->subDays(3)]);
        $new = User::factory()->sme()->create(['name' => 'Zara Ahmed', 'created_at' => now()->subDay()]);
        BorrowerProfile::factory()->for($new)->create(['business_name' => 'Reef Fresh']);
        $names = fn (string $query = '') => array_column($this->actingAs($this->admin)->get("/admin/users?{$query}")->assertOk()->inertiaProps('users.data'), 'name');

        $this->assertSame(['Platform Admin', 'Zara Ahmed', 'Ali Hassan'], $names());
        $this->assertSame(['Ali Hassan', 'Platform Admin', 'Zara Ahmed'], $names('sort=name&dir=asc'));
        $this->assertSame(['Zara Ahmed'], $names('type=sme'));
        $this->assertSame(['Ali Hassan'], $names('status=verified&type=individual'));
        $this->assertSame(['Zara Ahmed'], $names('search=reef'));
        $this->assertSame(['Ali Hassan'], $names('search='.$old->ref));
        $this->assertSame(['Platform Admin', 'Zara Ahmed', 'Ali Hassan'], $names('status=nonsense'));

        app(AccountSuspension::class)->suspend($old, $this->admin, 'Documents found to be forged.');
        $this->assertSame(['Ali Hassan'], $names('status=suspended'));
        $this->assertSame([], $names('status=closed'));
    }

    public function test_tc_43_03_the_account_page_shows_its_details_sessions_legal_acceptances_and_activity(): void
    {
        $user = $this->verifiedInvestor(['name' => 'Aishath Nuha']);
        $this->addSession($user, 'session-one');
        AuditLog::record('wallet.top_up', $user, ['amount' => '100.00'], $user);

        $this->actingAs($this->admin)->get("/admin/users/{$user->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Users/Show')
            ->where('account.ref', $user->ref)
            ->where('account.status', 'verified')
            ->where('account.sides', ['Investing'])
            ->where('sessions.count', 1)
            ->where('legal.0.title', 'Terms of Use')
            ->where('legal.0.acceptedCurrent', true)
            ->where('legal.0.acceptances.0.source', 'At registration')
            ->where('legal.0.acceptances.0.ip_address', '10.0.0.5')
            ->where('legal.2.title', 'Risk Disclosure')
            ->where('legal.2.acceptedCurrent', false)
            ->where('activity.0.action', 'Wallet topped up')
            ->where('activityUrl', route('admin.audit-log.index', ['search' => $user->ref]))
            ->where('actions.managed', true)
            ->where('actions.suspend', route('admin.users.suspend', $user))
            ->where('actions.reinstate', null));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function badReasons(): array
    {
        return [
            'TC-43-04a blank' => ['', 'Give a reason for the suspension. The user sees it when they try to sign in.'],
            'TC-43-04b 9 characters' => ['Too short', 'Write at least 10 characters so the user knows why.'],
            'TC-43-04c 256 characters' => [str_repeat('a', 256), 'The reason must be 255 characters or fewer.'],
        ];
    }

    #[DataProvider('badReasons')]
    public function test_tc_43_04_a_suspension_needs_a_reason_of_10_to_255_characters(string $reason, string $message): void
    {
        $user = $this->verifiedInvestor();

        $this->suspend($user, $reason)->assertSessionHasErrors(['reason' => $message]);
        $this->assertSame('verified', $user->fresh()->status);
        $this->assertSame(0, AuditLog::where('action', 'user.suspended')->count());
    }

    public function test_tc_43_05_suspending_records_the_reason_and_the_status_before_and_audits_it(): void
    {
        $user = $this->verifiedInvestor();

        $this->suspend($user)->assertRedirect("/admin/users/{$user->id}")->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame('suspended', $user->status);
        $this->assertSame('Documents found to be forged.', $user->status_reason);
        $this->assertSame('verified', $user->status_before_suspension);
        $this->assertNotNull($user->suspended_at);
        $entry = AuditLog::where('action', 'user.suspended')->sole();
        $this->assertSame($this->admin->id, $entry->actor_id);
        $this->assertSame($user->ref, $entry->subject_ref);
        $this->assertSame(['reason' => 'Documents found to be forged.', 'status_before' => 'verified'], $entry->details);
        $this->assertNotNull($entry->created_at);
    }

    public function test_tc_43_06_suspending_ends_every_session_and_the_remember_me_token(): void
    {
        $user = $this->verifiedInvestor();
        $other = $this->verifiedInvestor();
        $this->addSession($user, 'laptop');
        $this->addSession($user, 'phone');
        $this->addSession($other, 'someone-else');
        $token = $user->remember_token;

        $this->suspend($user);

        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertSame(1, DB::table('sessions')->where('user_id', $other->id)->count());
        $this->assertNotSame($token, $user->fresh()->remember_token);
    }

    public function test_tc_43_07_a_suspended_user_still_signed_in_is_signed_out_on_their_next_request(): void
    {
        $user = $this->verifiedInvestor();
        app(AccountSuspension::class)->suspend($user, $this->admin, 'Documents found to be forged.');

        $this->actingAs($user->fresh())->get('/individual')
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => 'This account is suspended: Documents found to be forged. To ask about it, contact the platform administrator.']);
        $this->assertGuest();
    }

    public function test_tc_43_08_a_suspended_account_cannot_sign_in_and_only_the_right_password_hears_why(): void
    {
        $user = $this->verifiedInvestor(['email' => 'nuha@example.com']);
        app(AccountSuspension::class)->suspend($user, $this->admin, 'Documents found to be forged.');

        $this->post('/login', ['email' => 'nuha@example.com', 'password' => 'wrong-password'])
            ->assertSessionHasErrors(['email' => 'These details do not match our records.']);
        $this->post('/login', ['email' => 'nuha@example.com', 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'This account is suspended: Documents found to be forged. To ask about it, contact the platform administrator.']);
        $this->assertGuest();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function statusesBefore(): array
    {
        return [
            'TC-43-09a verified' => ['verified'],
            'TC-43-09b pending verification' => ['pending_verification'],
            'TC-43-09c rejected' => ['rejected'],
        ];
    }

    #[DataProvider('statusesBefore')]
    public function test_tc_43_09_reinstating_restores_the_status_the_account_had_and_it_can_sign_in(string $before): void
    {
        $user = $this->verifiedInvestor(['email' => 'nuha@example.com', 'status' => $before]);
        app(AccountSuspension::class)->suspend($user, $this->admin, 'Documents found to be forged.');

        $this->actingAs($this->admin)->from("/admin/users/{$user->id}")->post("/admin/users/{$user->id}/reinstate")->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame($before, $user->status);
        $this->assertNull($user->suspended_at);
        $this->assertNull($user->status_before_suspension);
        $this->assertSame(['status' => $before], AuditLog::where('action', 'user.reinstated')->sole()->details);
        auth()->logout();
        $this->post('/login', ['email' => 'nuha@example.com', 'password' => 'password'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
    }

    public function test_tc_43_10_a_closure_is_refused_while_money_is_in_the_wallet_or_a_request_is_open(): void
    {
        $user = $this->verifiedInvestor();
        app(WalletLedger::class)->topUp($user, 50_000);
        $borrower = User::factory()->borrower()->verified()->create();
        Campaign::factory()->murabahah()->submitted()->for($borrower, 'borrower')->create();

        foreach ([$user, $borrower] as $account) {
            $this->actingAs($this->admin)->from("/admin/users/{$account->id}")->post("/admin/users/{$account->id}/close", ['request' => 'Email from the registered address.'])
                ->assertSessionHasErrors('action');
            $this->assertSame('verified', $account->fresh()->status);
            $this->assertNull($account->fresh()->closed_at);
        }
        $this->actingAs($this->admin)->get("/admin/users/{$user->id}")->assertInertia(fn (Assert $page) => $page
            ->where('actions.closureBlockers', ['Your wallet holds MVR 500.00. Withdraw it first.']));
        $this->assertSame(0, AuditLog::where('action', 'user.closed')->count());
    }

    public function test_tc_43_11_closing_an_account_signs_it_out_keeps_its_records_and_can_be_reopened(): void
    {
        $user = $this->verifiedInvestor(['email' => 'nuha@example.com']);
        $this->addSession($user, 'laptop');

        $this->actingAs($this->admin)->from("/admin/users/{$user->id}")->post("/admin/users/{$user->id}/close", ['request' => ''])
            ->assertSessionHasErrors(['request' => 'Say how the user asked to close their account, for the record.']);
        $this->actingAs($this->admin)->from("/admin/users/{$user->id}")->post("/admin/users/{$user->id}/close", ['request' => 'Email from the registered address on 3 Dec.'])
            ->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertTrue($user->isClosed());
        $this->assertSame(AccountSuspension::CLOSED_REASON, $user->status_reason);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertSame(['request' => 'Email from the registered address on 3 Dec.', 'status_before' => 'verified'], AuditLog::where('action', 'user.closed')->sole()->details);
        $this->assertDatabaseHas('users', ['id' => $user->id]);
        auth()->logout();
        $this->post('/login', ['email' => 'nuha@example.com', 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'This account was closed at your request on '.now()->format('j M Y').'. To open it again, contact the platform administrator.']);

        $this->actingAs($this->admin)->get('/admin/users?status=closed')->assertInertia(fn (Assert $page) => $page->where('users.data.0.status', 'closed'));
        $this->actingAs($this->admin)->post("/admin/users/{$user->id}/reinstate")->assertSessionHasNoErrors();
        $this->assertSame('verified', $user->fresh()->status);
        $this->assertNull($user->fresh()->closed_at);
    }

    public function test_tc_43_12_administrators_are_never_suspended_or_closed_and_not_by_themselves(): void
    {
        $other = User::factory()->admin()->create();

        foreach ([$other, $this->admin] as $admin) {
            $this->actingAs($this->admin)->post("/admin/users/{$admin->id}/suspend", ['reason' => 'Trying to lock an admin out.'])->assertForbidden();
            $this->actingAs($this->admin)->post("/admin/users/{$admin->id}/close", ['request' => 'Trying to close an admin.'])->assertForbidden();
            $this->assertSame('verified', $admin->fresh()->status);
        }
        $this->actingAs($this->admin)->get("/admin/users/{$other->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('actions.managed', false)->where('actions.suspend', null)->where('actions.close', null));
    }

    public function test_tc_43_13_an_account_suspended_before_pb_43_is_reinstated_as_verified_once_reviewed(): void
    {
        $reviewed = User::factory()->investor()->create(['status' => 'suspended', 'kyc_reviewed_at' => now()->subMonth()]);
        $never = User::factory()->individual()->create(['status' => 'suspended']);

        $this->actingAs($this->admin)->post("/admin/users/{$reviewed->id}/reinstate")->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post("/admin/users/{$never->id}/reinstate")->assertSessionHasNoErrors();

        $this->assertSame('verified', $reviewed->fresh()->status);
        $this->assertSame('pending_verification', $never->fresh()->status);
    }

    public function test_tc_43_14_suspending_twice_or_reinstating_an_active_account_is_refused(): void
    {
        $user = $this->verifiedInvestor();
        $this->actingAs($this->admin)->from("/admin/users/{$user->id}")->post("/admin/users/{$user->id}/reinstate")
            ->assertSessionHasErrors(['action' => 'This account is not suspended.']);
        $this->suspend($user)->assertSessionHasNoErrors();
        $this->suspend($user)->assertSessionHasErrors(['action' => 'This account is already suspended.']);
        $this->assertSame(1, AuditLog::where('action', 'user.suspended')->count());
    }
}
