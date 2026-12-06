<?php

namespace App\Console\Commands\Concerns;

use App\Models\Campaign;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * What the local-only `demo:` commands share (PB-34, PB-40): the refusal outside APP_ENV=local,
 * and finding a campaign or user by id or reference (or, for a user, email).
 *
 * The demo tooling was taken out of the submitted app (PB-40): there is no Demo controls page and
 * no demo route. These commands are the only way in, and only on a developer's machine.
 */
trait DemoCommand
{
    public const ONLY_LOCAL = 'The demo tools only run in the local environment (APP_ENV=local).';

    /** False (with the message printed) anywhere but the local environment. */
    protected function local(): bool
    {
        if (app()->environment('local')) {
            return true;
        }
        $this->error(self::ONLY_LOCAL);

        return false;
    }

    /** The campaign with this id or reference (CMP-…), among $query's. */
    protected function findCampaign(string $key, ?Builder $query = null): ?Campaign
    {
        $query ??= Campaign::query();

        return ctype_digit($key) ? $query->find((int) $key) : $query->where('ref', strtoupper($key))->first();
    }

    /** The user with this id, reference (USR-…) or email. */
    protected function findUser(string $key): ?User
    {
        return match (true) {
            ctype_digit($key) => User::find((int) $key),
            str_contains($key, '@') => User::where('email', $key)->first(),
            default => User::where('ref', strtoupper($key))->first(),
        };
    }
}
