<?php

namespace Tests\Feature\Database;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * PB-65: moving Shariah mode from investor_profiles.shariah_only to users.shariah_mode. Each
 * existing user keeps the mode they last saw: an investor their Shariah-only choice, anyone else
 * the contract of their latest request; rolling back copies an investor's setting back.
 *
 * Runs the real migration on the testing database (no RefreshDatabase: migrations can't run inside
 * a transaction) and leaves it fully migrated for the tests after it.
 */
class ShariahModeMigrationTest extends TestCase
{
    private const MIGRATION = '2026_12_05_000001_move_shariah_mode_to_users';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('shariah_p2p_testing', DB::connection()->getDatabaseName());
        Artisan::call('migrate:fresh');
    }

    protected function tearDown(): void
    {
        Artisan::call('migrate:fresh');

        parent::tearDown();
    }

    public function test_tc_65_db01_each_user_keeps_the_mode_they_last_saw_and_rolling_back_restores_the_investors_choice(): void
    {
        $this->rollBackToBeforeIt();

        $shariahInvestor = $this->user('shariah-investor@example.com', 'individual', true);
        $conventionalInvestor = $this->user('investor@example.com', 'individual', false);
        $shariahSme = $this->user('sme@example.com', 'sme');
        $this->campaign($shariahSme, 'conventional');
        $this->campaign($shariahSme, 'murabahah'); // latest
        $conventionalSme = $this->user('sme2@example.com', 'sme');
        $this->campaign($conventionalSme, 'mudarabah');
        $this->campaign($conventionalSme, 'conventional'); // latest
        $nothing = $this->user('new@example.com', 'individual');

        $this->assertSame(0, Artisan::call('migrate'));

        $modes = DB::table('users')->pluck('shariah_mode', 'id')->map(fn ($mode) => (int) $mode);
        $this->assertSame([$shariahInvestor => 1, $conventionalInvestor => 0, $shariahSme => 1, $conventionalSme => 0, $nothing => 0],
            $modes->only([$shariahInvestor, $conventionalInvestor, $shariahSme, $conventionalSme, $nothing])->all());
        $this->assertFalse(DB::getSchemaBuilder()->hasColumn('investor_profiles', 'shariah_only'));

        $this->rollBackToBeforeIt();
        $this->assertSame(1, (int) DB::table('investor_profiles')->where('user_id', $shariahInvestor)->value('shariah_only'));
        $this->assertSame(0, (int) DB::table('investor_profiles')->where('user_id', $conventionalInvestor)->value('shariah_only'));
        $this->assertFalse(DB::getSchemaBuilder()->hasColumn('users', 'shariah_mode'));
    }

    /** Roll back this migration and any after it. */
    private function rollBackToBeforeIt(): void
    {
        $steps = DB::table('migrations')->where('migration', '>=', self::MIGRATION)->count();
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--step' => $steps]));
    }

    private function user(string $email, string $type, ?bool $shariahOnly = null): int
    {
        $id = DB::table('users')->insertGetId([
            'name' => $email, 'email' => $email, 'password' => 'x', 'status' => 'verified', 'account_type' => $type,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($shariahOnly !== null) {
            DB::table('investor_profiles')->insert(['user_id' => $id, 'shariah_only' => $shariahOnly, 'risk_acknowledged_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    private function campaign(int $borrower, string $contract): void
    {
        DB::table('campaigns')->insert([
            'borrower_id' => $borrower, 'title' => 'Request', 'description' => str_repeat('A request for the test. ', 3),
            'amount_requested' => 10000, 'tenure_months' => 12, 'contract_type' => $contract, 'status' => 'submitted', 'purpose' => 'growth',
            ...match ($contract) {
                'conventional' => ['interest_rate_percent' => 8.5],
                'murabahah' => ['markup_amount' => 800, 'asset_description' => 'A delivery van'],
                'mudarabah' => ['investor_profit_share_percent' => 40],
            },
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
