<?php

namespace App\Support\Legal;

use App\Models\LegalAcceptance;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * PB-65: recording that a user accepted a legal document version. One row per user, document and
 * version (a repeat is ignored), with the time, the IP address it came from (proof of consent)
 * and its source:
 *
 *   registration     ticked "I agree to the Terms and Privacy Policy" when registering
 *   start_investing  accepted the Risk Disclosure with the risk acknowledgement
 *   update           accepted a newer version on the "We've updated our documents" screen
 *   backfill         the account existed before consent was recorded; the migration (and the
 *                    demo seeders) add a row so Settings can show the version in force, marked
 *                    as backfilled rather than as a consent given through a form
 */
final class LegalAcceptances
{
    /**
     * @param  list<string>  $documents
     */
    public static function record(User $user, array $documents, string $source, ?string $ip): void
    {
        foreach ($documents as $slug) {
            LegalAcceptance::firstOrCreate(
                ['user_id' => $user->id, 'document' => $slug, 'version' => LegalDocuments::version($slug)],
                ['accepted_at' => now(), 'ip_address' => $ip, 'source' => $source],
            );
        }
    }

    /**
     * Every user without a row for a document version in force gets a backfilled one: the Terms
     * and Privacy Policy dated when the account was created, and for an Individual who invests the
     * Risk Disclosure dated when investing was switched on. Plain queries, so it runs inside a
     * migration whatever the models later become; only adds rows.
     */
    public static function backfill(): void
    {
        DB::transaction(function () {
            DB::table('users')->orderBy('id')->chunkById(200, function ($users) {
                $rows = [];
                foreach ($users as $user) {
                    $due = [
                        LegalDocuments::TERMS => $user->created_at,
                        LegalDocuments::PRIVACY => $user->created_at,
                    ];
                    if ($user->investing_enabled_at !== null) {
                        $due[LegalDocuments::RISK] = $user->investing_enabled_at;
                    }
                    foreach ($due as $slug => $at) {
                        $version = LegalDocuments::version($slug);
                        $exists = DB::table('legal_acceptances')->where(['user_id' => $user->id, 'document' => $slug, 'version' => $version])->exists();
                        if (! $exists) {
                            $rows[] = [
                                'user_id' => $user->id, 'document' => $slug, 'version' => $version,
                                'accepted_at' => $at ?? now(), 'ip_address' => null, 'source' => 'backfill', 'created_at' => now(),
                            ];
                        }
                    }
                }
                if ($rows !== []) {
                    DB::table('legal_acceptances')->insert($rows);
                }
            });
        });
    }

    /**
     * The documents this user accepted an earlier version of, but not the version in force: they
     * must accept these before going on (RequireCurrentLegalAcceptance). A document they never
     * accepted is not asked for here (the Risk Disclosure until they start investing).
     *
     * @return list<string>
     */
    public static function outdated(User $user): array
    {
        $accepted = LegalAcceptance::where('user_id', $user->id)->get(['document', 'version'])->groupBy('document');

        return array_values(array_filter(
            array_keys(LegalDocuments::all()),
            fn (string $slug) => isset($accepted[$slug]) && ! $accepted[$slug]->contains('version', LegalDocuments::version($slug)),
        ));
    }

    /**
     * What Settings shows: each document with the version in force, and the user's latest
     * acceptance of it (version, date, how), or null.
     *
     * @return list<array<string, mixed>>
     */
    public static function forSettings(User $user): array
    {
        $latest = LegalAcceptance::where('user_id', $user->id)->orderByDesc('accepted_at')->get()->unique('document')->keyBy('document');

        return array_map(function (array $link) use ($latest) {
            $row = $latest[$link['slug']] ?? null;

            return [
                ...$link,
                'accepted' => $row === null ? null : [
                    'version' => $row->version,
                    'date' => $row->accepted_at->toIso8601String(),
                    'source' => $row->source,
                    'current' => $row->version === $link['version'],
                ],
            ];
        }, LegalDocuments::links());
    }
}
