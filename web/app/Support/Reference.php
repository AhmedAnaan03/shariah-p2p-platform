<?php

namespace App\Support;

use App\Models\WalletTransaction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Random\Engine\Mt19937;
use Random\Engine\Secure;
use Random\Randomizer;
use RuntimeException;

/**
 * Reference numbers (PB-68): a type prefix and six random characters from Crockford's base 32,
 * e.g. CMP-7K2Q9D. Something a person can read out over the phone or paste into the admin
 * search, that says what kind of record it is.
 *
 * Random, never sequential: a sequential number tells anyone who sees one how many records
 * exist and lets them guess their neighbours' (CMP-000041, so CMP-000040 is someone else's).
 * Crockford's alphabet leaves out I, L, O and U, so nothing is mistaken for 1, 0 or V, and no
 * accidental words are spelt.
 *
 * Six characters give 32^6 (about a billion) per prefix; a clash is checked against the table and
 * drawn again. Production draws from the operating system's secure random source; seeding uses
 * a seeded Mersenne Twister (seed()), so demo:reset writes the same references every time.
 */
final class Reference
{
    public const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    public const LENGTH = 6;

    /** Prefix => [table, column, plain name]. */
    public const TYPES = [
        'USR' => ['users', 'ref', 'User'],
        'CMP' => ['campaigns', 'ref', 'Campaign'],
        'PLG' => ['pledges', 'ref', 'Pledge'],
        'TXN' => ['wallet_transactions', 'transfer_ref', 'Wallet transaction'],
        'INS' => ['repayment_schedules', 'ref', 'Schedule row'],
        'RPT' => ['business_reports', 'ref', 'Business report'],
        'KYC' => ['kyc_updates', 'ref', 'KYC update'],
        'VER' => ['verification_decisions', 'ref', 'Verification decision'],
        'NTE' => ['risk_notes', 'ref', 'Reviewer note'],
        'AUD' => ['audit_logs', 'ref', 'Audit entry'],
    ];

    /** A whole reference, any prefix, case as stored. */
    public const PATTERN = '/^(USR|CMP|PLG|TXN|INS|RPT|KYC|VER|NTE|AUD)-[0-9A-HJKMNP-TV-Z]{6}$/';

    private static ?Randomizer $randomizer = null;

    private static ?int $seed = null;

    /**
     * A new reference with $prefix that isn't in use yet. $taken is asked about each draw
     * (defaults to the prefix's table), so a clash is simply drawn again.
     *
     * @param  (callable(string): bool)|null  $taken
     */
    public static function generate(string $prefix, ?callable $taken = null): string
    {
        if (! isset(self::TYPES[$prefix])) {
            throw new InvalidArgumentException("Unknown reference prefix {$prefix}.");
        }

        [$table, $column] = self::TYPES[$prefix];
        $taken ??= fn (string $ref) => DB::table($table)->where($column, $ref)->exists();

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $ref = $prefix.'-'.self::randomizer()->getBytesFromString(self::ALPHABET, self::LENGTH);
            if (! $taken($ref)) {
                return $ref;
            }
        }

        throw new RuntimeException("Could not find a free {$prefix} reference.");
    }

    /**
     * Seeding only: draw from a seeded generator, so the same seed writes the same references.
     * Pass null to go back to the secure source.
     */
    public static function seed(?int $seed): void
    {
        // Seeding the same seed again (a seeder that calls another) carries on with the same
        // sequence: starting it over would draw the references already used.
        if ($seed !== null && $seed === self::$seed) {
            return;
        }

        self::$seed = $seed;
        self::$randomizer = $seed === null ? null : new Randomizer(new Mt19937($seed));
    }

    /**
     * Tidy what someone typed or pasted: trim, upper case, and the Crockford reading of
     * look-alikes (O as 0, I and L as 1) in the six characters. Null when it isn't a reference.
     */
    public static function normalise(string $input): ?string
    {
        $value = strtoupper(trim($input));
        if (! preg_match('/^([A-Z]{3})[-\s]?([0-9A-Z]{6})$/', $value, $m)) {
            return null;
        }

        $ref = $m[1].'-'.strtr($m[2], ['O' => '0', 'I' => '1', 'L' => '1']);

        return preg_match(self::PATTERN, $ref) ? $ref : null;
    }

    public static function isValid(?string $ref): bool
    {
        return $ref !== null && preg_match(self::PATTERN, $ref) === 1;
    }

    public static function prefixOf(string $ref): string
    {
        return substr($ref, 0, 3);
    }

    /** The reference of any model that has one, or null. */
    public static function of(?Model $model): ?string
    {
        if ($model === null) {
            return null;
        }

        $ref = $model->getAttribute($model instanceof WalletTransaction ? 'transfer_ref' : 'ref');

        return is_string($ref) && self::isValid($ref) ? $ref : null;
    }

    private static function randomizer(): Randomizer
    {
        return self::$randomizer ??= new Randomizer(new Secure);
    }
}
