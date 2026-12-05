<?php

namespace App\Support;

use Illuminate\Database\Console\Migrations\FreshCommand;
use Illuminate\Database\Console\Migrations\RefreshCommand;
use Illuminate\Database\Console\Migrations\ResetCommand;
use Illuminate\Database\Console\Seeds\SeedCommand;
use Illuminate\Database\Console\WipeCommand;

/**
 * PB-65, after the 5 Dec 2026 incident (docs/decisions.md): `php artisan migrate:fresh
 * --env=testing` wiped the development database, because there was no .env.testing and Laravel
 * fell back to .env. Now there is one, and this guard refuses the commands that wipe or rewrite a
 * database when:
 *
 *   - the environment is testing but the database is not a testing database (its name ends in
 *     "_testing", or SQLite in memory): refused outright, --force or not;
 *   - any other environment, on a database that is not a testing database (the development
 *     database shariah_p2p, the screenshots database): refused unless --force is given, as an
 *     explicit "yes, this database".
 *
 * How: Laravel's own Prohibitable switch on each of the five commands, set when the application
 * boots in the console. Each command checks it first thing in handle(), before it connects, so it
 * holds however the command is started: from the terminal, with Artisan::call, from inside another
 * command, and with APP_ENV=testing. (Not the CommandStarting event: Laravel never fires it while
 * APP_ENV is testing, the very case of the incident.) --force is read from the command line.
 * demo:reset lifts the switch only after its own confirmation (or its --force).
 */
final class DestructiveCommandGuard
{
    public const COMMANDS = ['migrate:fresh', 'migrate:refresh', 'migrate:reset', 'db:wipe', 'db:seed'];

    public static function isTestingDatabase(?string $database): bool
    {
        return $database === ':memory:' || str_ends_with((string) $database, '_testing');
    }

    /**
     * Why the command must not run, or null if it may.
     */
    public static function refusal(?string $command, string $environment, ?string $database, bool $force): ?string
    {
        if (! in_array($command, self::COMMANDS, true) || self::isTestingDatabase($database)) {
            return null;
        }

        if ($environment === 'testing') {
            return "Refused: {$command} in the testing environment, but the database is \"{$database}\", not a testing database. Check .env.testing (DB_DATABASE=shariah_p2p_testing).";
        }

        return $force ? null : "Refused: {$command} would change the \"{$database}\" database, which is not a testing database. If you mean it, run it again with --force.";
    }

    /** @var list<class-string> */
    private const PROHIBITABLE = [FreshCommand::class, RefreshCommand::class, ResetCommand::class, WipeCommand::class, SeedCommand::class];

    /**
     * At boot, in the console: switch the five commands off when this process may not run them on
     * its database, and say why if one of them is the command being run.
     *
     * @param  list<string>  $argv
     */
    public static function apply(string $environment, ?string $database, array $argv): void
    {
        $command = $argv[1] ?? null;
        $refusal = self::refusal(in_array($command, self::COMMANDS, true) ? $command : 'migrate:fresh', $environment, $database, in_array('--force', $argv, true));
        self::prohibit($refusal !== null);

        if ($refusal !== null && in_array($command, self::COMMANDS, true)) {
            fwrite(STDERR, $refusal.PHP_EOL);
        }
    }

    /** demo:reset, after its own confirmation: it may wipe and reseed this database. */
    public static function allow(): void
    {
        self::prohibit(false);
    }

    public static function prohibit(bool $prohibit): void
    {
        foreach (self::PROHIBITABLE as $command) {
            $command::prohibit($prohibit);
        }
    }
}
