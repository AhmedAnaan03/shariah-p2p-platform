<?php

namespace Tests\Feature\Database;

use App\Models\Campaign;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * ACCOUNTS-2: users.role_id and the roles table are dropped; rolling back rebuilds them and gives
 * every user the role their account type and capabilities imply. Not inside a transaction
 * (migrations change the schema), so it leaves a fully migrated database behind.
 */
class DropRolesMigrationTest extends TestCase
{
    private const MIGRATION = '2026_12_04_000002_drop_roles_from_users_table';

    protected function tearDown(): void
    {
        Artisan::call('migrate:fresh');

        parent::tearDown();
    }

    public function test_tc_a2_m01_the_role_column_and_table_are_gone(): void
    {
        $this->assertSame(0, Artisan::call('migrate:fresh'));

        $this->assertFalse(Schema::hasColumn('users', 'role_id'));
        $this->assertFalse(Schema::hasTable('roles'));
    }

    public function test_tc_a2_m02_rolling_back_on_a_populated_database_rebuilds_every_role_and_migrating_again_drops_them(): void
    {
        $this->assertSame(0, Artisan::call('migrate:fresh'));
        $admin = User::factory()->admin()->create();
        $sme = User::factory()->sme()->verified()->create();
        $investor = User::factory()->investor()->verified()->create();
        $both = User::factory()->investorAndBorrower()->verified()->create();
        $neither = User::factory()->individual()->create();
        // An Individual whose borrowing isn't on but who has a request (an old draft) borrows.
        $drafted = User::factory()->individual()->create();
        Campaign::factory()->for($drafted, 'borrower')->create();

        $steps = DB::table('migrations')->where('migration', '>=', self::MIGRATION)->count();
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--step' => $steps]));

        $this->assertSame(['admin', 'borrower', 'investor'], DB::table('roles')->orderBy('name')->pluck('name')->all());
        $roles = DB::table('users')->join('roles', 'roles.id', '=', 'users.role_id')->pluck('roles.name', 'users.id');
        $this->assertSame(
            ['admin', 'borrower', 'investor', 'borrower', 'investor', 'borrower'],
            [$roles[$admin->id], $roles[$sme->id], $roles[$investor->id], $roles[$both->id], $roles[$neither->id], $roles[$drafted->id]],
        );

        $this->assertSame(0, Artisan::call('migrate'));
        $this->assertFalse(Schema::hasColumn('users', 'role_id'));
        $this->assertFalse(Schema::hasTable('roles'));
        $this->assertSame(6, User::count(), 'No user is lost either way.');
    }
}
