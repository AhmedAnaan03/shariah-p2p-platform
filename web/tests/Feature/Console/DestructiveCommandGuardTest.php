<?php

namespace Tests\Feature\Console;

use App\Support\DestructiveCommandGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * PB-65, after the 5 Dec 2026 incident: the commands that wipe or reseed a database are refused
 * on a database that isn't a testing database (outright in the testing environment, without
 * --force elsewhere), and the test suite itself runs on the testing database from .env.testing.
 */
class DestructiveCommandGuardTest extends TestCase
{
    /** No such database exists, and the app's database user has no rights to it. */
    private const UNREACHABLE = 'guard_check_not_a_real_database';

    /**
     * [command, environment, database, --force, refused?]
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: bool, 4: bool}>
     */
    public static function cases(): array
    {
        return [
            'TC-65-G01 migrate:fresh, testing env, dev database' => ['migrate:fresh', 'testing', 'shariah_p2p', false, true],
            'TC-65-G02 migrate:fresh, testing env, dev database, --force' => ['migrate:fresh', 'testing', 'shariah_p2p', true, true],
            'TC-65-G03 migrate:fresh, testing env, testing database' => ['migrate:fresh', 'testing', 'shariah_p2p_testing', false, false],
            'TC-65-G04 migrate:fresh, local env, dev database' => ['migrate:fresh', 'local', 'shariah_p2p', false, true],
            'TC-65-G05 migrate:fresh, local env, dev database, --force' => ['migrate:fresh', 'local', 'shariah_p2p', true, false],
            'TC-65-G06 migrate:refresh, local env, dev database' => ['migrate:refresh', 'local', 'shariah_p2p', false, true],
            'TC-65-G07 migrate:reset, local env, dev database' => ['migrate:reset', 'local', 'shariah_p2p', false, true],
            'TC-65-G08 db:wipe, local env, dev database' => ['db:wipe', 'local', 'shariah_p2p', false, true],
            'TC-65-G09 db:seed, local env, dev database' => ['db:seed', 'local', 'shariah_p2p', false, true],
            'TC-65-G10 db:seed, testing env, dev database, --force' => ['db:seed', 'testing', 'shariah_p2p', true, true],
            'TC-65-G11 migrate (not destructive), local env, dev database' => ['migrate', 'local', 'shariah_p2p', false, false],
            'TC-65-G12 migrate (not destructive), testing env, dev database' => ['migrate', 'testing', 'shariah_p2p', false, false],
            'TC-65-G13 db:wipe, local env, screenshots database' => ['db:wipe', 'local', 'shariah_p2p_screenshots', false, true],
            'TC-65-G14 db:wipe, testing env, SQLite in memory' => ['db:wipe', 'testing', ':memory:', false, false],
        ];
    }

    #[DataProvider('cases')]
    public function test_the_guard_for_each_command_environment_and_database(string $command, string $environment, string $database, bool $force, bool $refused): void
    {
        $refusal = DestructiveCommandGuard::refusal($command, $environment, $database, $force);

        $this->assertSame($refused, $refusal !== null, (string) $refusal);
        if ($refused) {
            $this->assertStringContainsString($database, $refusal);
        }
    }

    public function test_tc_65_g15_the_suite_runs_on_the_testing_database(): void
    {
        $this->assertSame('testing', app()->environment());
        $this->assertSame('shariah_p2p_testing', DB::connection()->getDatabaseName());
    }

    /**
     * [environment, command]: run for real, in a separate `php artisan` process. Laravel only fires
     * CommandStarting outside unit tests, so the guard can't be tested in-process (the first,
     * in-process version of this test is what wiped the development schema: docs/decisions.md).
     * The database is one the app's user can't even reach, so a broken guard still couldn't change
     * anything: the command would fail with "access denied" instead of "Refused:".
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function realCommands(): array
    {
        return [
            'TC-65-G16 db:wipe --force, testing env' => ['testing', 'db:wipe --force'],
            'TC-65-G17 migrate:fresh, testing env' => ['testing', 'migrate:fresh'],
            'TC-65-G18 db:seed, local env, no --force' => ['local', 'db:seed'],
        ];
    }

    #[DataProvider('realCommands')]
    public function test_artisan_refuses_the_command_before_it_touches_a_database_that_is_not_for_testing(string $environment, string $command): void
    {
        $result = Process::path(base_path())
            ->env(['APP_ENV' => $environment, 'DB_DATABASE' => self::UNREACHABLE])
            ->run('php artisan '.$command.' --no-interaction');

        $this->assertFalse($result->successful());
        $this->assertStringContainsString('Refused: ', $result->output().$result->errorOutput());
        $this->assertStringContainsString(self::UNREACHABLE, $result->output().$result->errorOutput());
    }
}
