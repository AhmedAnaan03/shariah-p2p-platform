<?php

namespace Tests\Feature\Database;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * ACCOUNTS-1: the data migration from roles to account types, run on a database holding accounts
 * from the role era (the shape of a populated database), then rolled back.
 *
 * Like the other data-migration tests it doesn't use RefreshDatabase (schema changes can't run
 * inside a transaction) and leaves the database fully migrated for the tests after it.
 */
class AccountTypesMigrationTest extends TestCase
{
    private const MIGRATION = '2026_12_04_000001_add_account_types_to_users_table';

    protected function tearDown(): void
    {
        Artisan::call('migrate:fresh');

        parent::tearDown();
    }

    private function rollBackFrom(string $first): void
    {
        $steps = DB::table('migrations')->where('migration', '>=', $first)->count();
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--step' => $steps]));
    }

    private function user(string $email, string $role, string $status, ?string $reviewed = null): int
    {
        return DB::table('users')->insertGetId([
            'role_id' => DB::table('roles')->where('name', $role)->value('id'),
            'name' => $email, 'email' => $email, 'password' => 'x', 'status' => $status, 'kyc_reviewed_at' => $reviewed,
            'created_at' => '2026-11-01 09:00:00', 'updated_at' => '2026-11-01 09:00:00',
        ]);
    }

    private function borrowerProfile(int $userId, string $type): void
    {
        DB::table('borrower_profiles')->insert([
            'user_id' => $userId, 'borrower_type' => $type, 'phone' => '+960 7771234', 'national_id_no' => "cipher-{$userId}",
            'monthly_income' => 30000, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function investorProfile(int $userId, ?string $acknowledged): void
    {
        DB::table('investor_profiles')->insert([
            'user_id' => $userId, 'phone' => '+960 9601234', 'national_id_no' => "cipher-{$userId}",
            'address_house' => 'H. Sea Breeze', 'address_road' => 'Nirolhu Magu',
            'island_id' => DB::table('islands')->where('name', 'Hulhumalé')->value('id'), 'postcode' => '23000',
            'risk_acknowledged_at' => $acknowledged, 'shariah_only' => true, 'created_at' => '2026-11-01 09:30:00', 'updated_at' => now(),
        ]);
    }

    private function verifiedAt(int $userId, string $when): void
    {
        DB::table('audit_logs')->insert([
            'action' => 'user.verified', 'subject_type' => 'App\Models\User', 'subject_id' => $userId, 'created_at' => $when,
        ]);
    }

    /**
     * @return array{account_type: string, investing_enabled_at: ?string, borrowing_enabled_at: ?string}
     */
    private static function account(int $userId): array
    {
        return (array) DB::table('users')->where('id', $userId)->first(['account_type', 'investing_enabled_at', 'borrowing_enabled_at']);
    }

    public function test_tc_a1_g20_existing_accounts_are_mapped_identity_is_copied_and_everything_rolls_back(): void
    {
        $this->assertSame(0, Artisan::call('migrate:fresh'));
        $this->rollBackFrom(self::MIGRATION);
        $this->assertFalse(Schema::hasColumn('users', 'account_type'), 'Rolled back to before account types.');

        // The role era: one role per user.
        $admin = $this->user('admin@example.com', 'admin', 'verified');
        $investor = $this->user('investor@example.com', 'investor', 'verified', '2026-11-05 11:30:00');
        $this->investorProfile($investor, '2026-11-02 18:10:00');
        $newInvestor = $this->user('new-investor@example.com', 'investor', 'pending_verification');
        $individual = $this->user('borrower@example.com', 'borrower', 'verified', '2026-11-06 11:30:00');
        $this->borrowerProfile($individual, 'individual');
        $this->verifiedAt($individual, '2026-11-03 10:00:00');
        $pendingIndividual = $this->user('pending-borrower@example.com', 'borrower', 'pending_verification');
        $this->borrowerProfile($pendingIndividual, 'individual');
        $sme = $this->user('sme@example.com', 'borrower', 'verified');
        $this->borrowerProfile($sme, 'sme');

        $this->assertSame(0, Artisan::call('migrate'));

        $this->assertSame(['account_type' => 'admin', 'investing_enabled_at' => null, 'borrowing_enabled_at' => null], self::account($admin));
        $this->assertSame(['account_type' => 'individual', 'investing_enabled_at' => '2026-11-02 18:10:00', 'borrowing_enabled_at' => null], self::account($investor));
        $this->assertSame(['account_type' => 'individual', 'investing_enabled_at' => null, 'borrowing_enabled_at' => null], self::account($newInvestor));
        $this->assertSame(['account_type' => 'individual', 'investing_enabled_at' => null, 'borrowing_enabled_at' => '2026-11-03 10:00:00'], self::account($individual));
        $this->assertSame(['account_type' => 'individual', 'investing_enabled_at' => null, 'borrowing_enabled_at' => null], self::account($pendingIndividual));
        $this->assertSame(['account_type' => 'sme', 'investing_enabled_at' => null, 'borrowing_enabled_at' => '2026-11-01 09:00:00'], self::account($sme));

        // The investor's identity now also lives on a borrower profile, ciphertext copied as is,
        // with no finances; the investor profile keeps its investing side.
        $copied = DB::table('borrower_profiles')->where('user_id', $investor)->sole();
        $this->assertSame('individual', $copied->borrower_type);
        $this->assertSame('+960 9601234', $copied->phone);
        $this->assertSame("cipher-{$investor}", $copied->national_id_no);
        $this->assertSame(['H. Sea Breeze', 'Nirolhu Magu', '23000'], [$copied->address_house, $copied->address_road, $copied->postcode]);
        $this->assertNull($copied->monthly_income);
        // PB-65: the later migration moves the Shariah-only choice onto the user as Shariah mode.
        $this->assertSame(1, (int) DB::table('users')->where('id', $investor)->value('shariah_mode'));
        // Nothing to copy for an investor who never saved a profile; borrowers keep theirs.
        $this->assertSame(0, DB::table('borrower_profiles')->where('user_id', $newInvestor)->count());
        $this->assertSame(1, DB::table('borrower_profiles')->where('user_id', $individual)->count());

        // Rolling back puts every role back.
        DB::table('kyc_updates')->insert(['ref' => 'KYC-000001', 'user_id' => $individual, 'kind' => 'financing', 'status' => 'pending', 'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->rollBackFrom('2026_12_04_000001_add_account_types_to_users_table');
        $roles = DB::table('users')->join('roles', 'roles.id', '=', 'users.role_id')->pluck('roles.name', 'users.id');
        $this->assertSame('admin', $roles[$admin]);
        $this->assertSame('investor', $roles[$investor]);
        $this->assertSame('investor', $roles[$newInvestor]);
        $this->assertSame('borrower', $roles[$individual]);
        $this->assertSame('investor', $roles[$pendingIndividual], 'An Individual with nothing on rolls back to the commoner role.');
        $this->assertSame('borrower', $roles[$sme]);
        $this->assertSame('+960 9601234', DB::table('investor_profiles')->where('user_id', $investor)->value('phone'));
        $this->assertSame('update', DB::table('kyc_updates')->value('kind'));
        $this->assertFalse(Schema::hasColumn('users', 'account_type'));

        // And migrating again gives the same mapping (the copy is skipped: the profile exists).
        $this->assertSame(0, Artisan::call('migrate'));
        $this->assertSame('individual', self::account($investor)['account_type']);
        $this->assertSame(1, DB::table('borrower_profiles')->where('user_id', $investor)->count());
    }
}
