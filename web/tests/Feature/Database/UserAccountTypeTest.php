<?php

namespace Tests\Feature\Database;

use App\Models\Campaign;
use App\Models\User;
use App\Support\AccountType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AssertsDatabaseConstraints;
use Tests\TestCase;

/**
 * ACCOUNTS-1: account types, capabilities and account status, and the users table's constraints.
 * (Roles and their tests until ACCOUNTS-1, PB-06.)
 */
class UserAccountTypeTest extends TestCase
{
    use AssertsDatabaseConstraints, RefreshDatabase;

    public function test_each_factory_state_gives_the_user_that_account_type_and_sides(): void
    {
        // [state, account type, can invest, can borrow]
        foreach ([
            ['individual', AccountType::INDIVIDUAL, false, false],
            ['investor', AccountType::INDIVIDUAL, true, false],
            ['borrower', AccountType::INDIVIDUAL, false, true],
            ['investorAndBorrower', AccountType::INDIVIDUAL, true, true],
            ['sme', AccountType::SME, false, true],
            ['admin', AccountType::ADMIN, false, false],
        ] as [$state, $type, $invests, $borrows]) {
            $user = User::factory()->{$state}()->create();
            $this->assertSame($type, $user->account_type, $state);
            $this->assertSame($invests, $user->canInvest(), "{$state} invests");
            $this->assertSame($borrows, $user->canBorrow(), "{$state} borrows");
        }
    }

    public function test_a_side_the_account_type_cannot_have_is_never_on_whatever_the_date_says(): void
    {
        // An SME with an investing date (written straight to the database) still can't invest.
        $sme = User::factory()->sme()->create(['investing_enabled_at' => now()]);
        $admin = User::factory()->admin()->create(['investing_enabled_at' => now(), 'borrowing_enabled_at' => now()]);

        $this->assertFalse($sme->canInvest());
        $this->assertFalse($admin->canInvest());
        $this->assertFalse($admin->canBorrow());
    }

    public function test_switching_a_side_on_keeps_the_first_date(): void
    {
        $user = User::factory()->individual()->create();
        $this->travelTo(now()->subDay());
        $user->enableInvesting();
        $first = $user->investing_enabled_at;
        $this->travelBack();

        $user->enableInvesting();

        $this->assertTrue($user->investing_enabled_at->equalTo($first));
    }

    public function test_a_new_account_starts_pending_verification(): void
    {
        $user = new User(['name' => 'Aminath', 'email' => 'aminath@example.com', 'password' => 'Secret-pass-1']);
        $user->account_type = AccountType::INDIVIDUAL;
        $user->save();

        $this->assertSame('pending_verification', $user->fresh()->status);
    }

    public function test_account_type_capabilities_and_status_cannot_be_mass_assigned_from_request_data(): void
    {
        // A tampered registration request trying to make itself a verified admin with both sides on.
        $user = new User([
            'name' => 'Mallory',
            'email' => 'mallory@example.com',
            'password' => 'Secret-pass-1',
            'account_type' => AccountType::ADMIN,
            'investing_enabled_at' => now(),
            'borrowing_enabled_at' => now(),
            'status' => 'verified',
        ]);

        $this->assertNull($user->account_type);
        $this->assertNull($user->investing_enabled_at);
        $this->assertNull($user->borrowing_enabled_at);
        $this->assertSame('pending_verification', $user->status);
    }

    public function test_a_user_without_an_account_type_is_rejected(): void
    {
        $this->assertQueryRejected("Column 'account_type' cannot be null", fn () => User::factory()->create([
            'account_type' => null,
        ]));
    }

    public function test_an_unknown_account_type_is_rejected(): void
    {
        $this->assertQueryRejected("Data truncated for column 'account_type'", fn () => User::factory()->create([
            'account_type' => 'investor',
        ]));
    }

    public function test_an_unknown_status_is_rejected(): void
    {
        $this->assertQueryRejected("Data truncated for column 'status'", fn () => User::factory()->create([
            'status' => 'banana',
        ]));
    }

    public function test_a_user_with_a_campaign_cannot_be_deleted(): void
    {
        $campaign = Campaign::factory()->create();

        $this->assertQueryRejected('Cannot delete or update a parent row', fn () => $campaign->borrower->delete());
        $this->assertDatabaseHas('campaigns', ['id' => $campaign->id]);
    }
}
