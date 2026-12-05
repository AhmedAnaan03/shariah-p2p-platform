<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Gives every existing row its reference number (PB-68). Run by the migration that adds the
 * columns, and by `php artisan refs:backfill`.
 *
 * Safe to run any number of times: each step only touches rows that don't have a valid
 * reference yet, so a second run changes nothing. Returns how many rows each step filled.
 *
 *   - ref on users, campaigns, pledges, schedule rows, reports, KYC updates and reviewer notes;
 *   - verification_decisions rebuilt from the user.verified / user.rejected audit entries that
 *     have no decision row yet (before PB-68 the audit entry was the only record);
 *   - TXN: each ledger transfer's UUID replaced by one TXN reference, the same on both legs, in
 *     investor_payouts, and in the `transfer_ref` kept in audit details;
 *   - ref and subject_ref on audit entries.
 */
final class ReferenceBackfill
{
    /** Tables whose `ref` is filled row by row, in this order. */
    private const PLAIN = ['USR', 'CMP', 'PLG', 'INS', 'RPT', 'KYC', 'NTE'];

    /**
     * @return array<string, int>
     */
    public static function run(): array
    {
        $filled = [];

        foreach (self::PLAIN as $prefix) {
            $filled[$prefix] = self::fillRefs($prefix);
        }
        $filled['VER'] = self::verificationDecisions();
        $filled['TXN'] = self::transfers();
        $filled['AUD'] = self::fillRefs('AUD');
        $filled['subject_ref'] = self::subjectRefs();

        return $filled;
    }

    private static function fillRefs(string $prefix): int
    {
        [$table] = Reference::TYPES[$prefix];
        $count = 0;

        DB::table($table)->where(fn ($q) => self::withoutRef($q, 'ref'))->orderBy('id')->select('id')
            ->chunkById(500, function ($rows) use ($table, $prefix, &$count) {
                foreach ($rows as $row) {
                    DB::table($table)->where('id', $row->id)->update(['ref' => Reference::generate($prefix)]);
                    $count++;
                }
            });

        return $count;
    }

    /**
     * One decision row per verification audit entry that has none yet (matched on the entry's id,
     * kept in audit_log_id), with the entry's time, admin, user and reason.
     */
    private static function verificationDecisions(): int
    {
        $entries = DB::table('audit_logs')
            ->whereIn('action', ['user.verified', 'user.rejected'])
            ->where('subject_type', User::class)
            ->whereNotExists(fn ($q) => $q->from('verification_decisions')->whereColumn('verification_decisions.audit_log_id', 'audit_logs.id'))
            ->orderBy('id')
            ->get(['id', 'action', 'subject_id', 'actor_id', 'details', 'created_at']);

        foreach ($entries as $entry) {
            $details = json_decode($entry->details ?? 'null', true) ?? [];
            DB::table('verification_decisions')->insert([
                'ref' => Reference::generate('VER'),
                'user_id' => $entry->subject_id,
                'admin_id' => $entry->actor_id,
                'decision' => $entry->action === 'user.verified' ? 'approved' : 'rejected',
                'reason' => $details['reason'] ?? null,
                'audit_log_id' => $entry->id,
                'created_at' => $entry->created_at,
            ]);
        }

        $missing = DB::table('verification_decisions')->where(fn ($q) => self::withoutRef($q, 'ref'))->pluck('id');
        foreach ($missing as $id) {
            DB::table('verification_decisions')->where('id', $id)->update(['ref' => Reference::generate('VER')]);
        }

        return $entries->count() + $missing->count();
    }

    /**
     * Each transfer that still has a UUID gets one TXN reference, written to both its legs, to
     * the investor payout it paid, and to any audit entry that recorded it.
     */
    private static function transfers(): int
    {
        $old = DB::table('wallet_transactions')->where(fn ($q) => self::withoutRef($q, 'transfer_ref'))
            ->distinct()->orderBy('transfer_ref')->pluck('transfer_ref');

        foreach ($old as $uuid) {
            $ref = Reference::generate('TXN');
            DB::table('wallet_transactions')->where('transfer_ref', $uuid)->update(['transfer_ref' => $ref]);
            DB::table('investor_payouts')->where('transfer_ref', $uuid)->update(['transfer_ref' => $ref]);
            DB::table('audit_logs')->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(details, '$.transfer_ref')) = ?", [$uuid])
                ->update(['details' => DB::raw("JSON_SET(details, '$.transfer_ref', ".DB::getPdo()->quote($ref).')')]);
        }

        return $old->count();
    }

    /** An audit entry names its subject's reference, so the log can be read and searched by it. */
    private static function subjectRefs(): int
    {
        $tables = [];
        foreach (Reference::TYPES as $prefix => [$table, $column]) {
            if ($column === 'ref') {
                $tables[$table] = $prefix;
            }
        }

        $count = 0;
        $types = DB::table('audit_logs')->whereNull('subject_ref')->whereNotNull('subject_type')->distinct()->pluck('subject_type');
        foreach ($types as $type) {
            $table = class_exists($type) ? (new $type)->getTable() : null;
            if ($table === null || ! isset($tables[$table])) {
                continue;
            }

            $count += DB::table('audit_logs')
                ->join($table, "{$table}.id", '=', 'audit_logs.subject_id')
                ->where('audit_logs.subject_type', $type)
                ->whereNull('audit_logs.subject_ref')
                ->whereNotNull("{$table}.ref")
                ->update(['audit_logs.subject_ref' => DB::raw("{$table}.ref")]);
        }

        return $count;
    }

    /** Rows whose reference is missing or isn't one (a UUID from before PB-68). */
    private static function withoutRef($query, string $column)
    {
        return $query->whereNull($column)->orWhereRaw("{$column} NOT REGEXP '^[A-Z]{3}-[0-9A-HJKMNP-TV-Z]{6}$'");
    }
}
