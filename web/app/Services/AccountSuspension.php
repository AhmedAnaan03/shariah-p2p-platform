<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\AccountClosure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * PB-43: an administrator suspends, reinstates or closes an Individual's or SME's account.
 *
 * A suspended account can't sign in (LoginRequest refuses it with the reason) and every session
 * it has ends at once: its rows in the sessions table are deleted and its "remember me" token is
 * replaced, so no browser or cookie can resume it; EndSuspendedSessions signs out anything left.
 * Reinstating restores the status it had before (verified, pending or rejected).
 *
 * A closure is a suspension "closed at the user's request", recorded with closed_at. It is
 * allowed only when AccountClosure::check finds nothing open (no request in progress, no money
 * held, an empty wallet). Records are kept, as the Privacy Policy says: nothing is deleted.
 *
 * Each change is one database transaction with its audit entry (user.suspended,
 * user.reinstated, user.closed), so it is never recorded without happening or the reverse.
 */
class AccountSuspension
{
    public const CLOSED_REASON = 'Closed at your request.';

    public function suspend(User $user, User $admin, string $reason): void
    {
        $this->guard($user, $admin);
        if ($user->isSuspended()) {
            throw ValidationException::withMessages(['action' => 'This account is already suspended.']);
        }

        DB::transaction(function () use ($user, $admin, $reason) {
            $before = $user->status;
            $this->lock($user, $reason);
            AuditLog::record('user.suspended', $user, ['reason' => $reason, 'status_before' => $before], $admin);
        });

        $this->endSessions($user);
    }

    public function reinstate(User $user, User $admin): void
    {
        $this->guard($user, $admin);
        if (! $user->isSuspended()) {
            throw ValidationException::withMessages(['action' => 'This account is not suspended.']);
        }

        DB::transaction(function () use ($user, $admin) {
            $restored = $user->status_before_suspension ?? self::likelyStatus($user);
            $wasClosed = $user->isClosed();
            $user->forceFill([
                'status' => $restored,
                // A rejected account gets its reason back only from a new decision; keep it clear.
                'status_reason' => null,
                'suspended_at' => null,
                'status_before_suspension' => null,
                'closed_at' => null,
            ])->save();
            AuditLog::record('user.reinstated', $user, array_filter(['status' => $restored, 'reopened' => $wasClosed ?: null]), $admin);
        });
    }

    /** @param string $request how the user asked (an email on 3 Dec, a phone call), for the record */
    public function close(User $user, User $admin, string $request): void
    {
        $this->guard($user, $admin);
        if ($user->isClosed()) {
            throw ValidationException::withMessages(['action' => 'This account is already closed.']);
        }
        $check = AccountClosure::check($user);
        if (! $check['possible']) {
            throw ValidationException::withMessages(['action' => 'This account can’t be closed yet: '.implode(' ', $check['blockers'])]);
        }

        DB::transaction(function () use ($user, $admin, $request) {
            $before = $user->isSuspended() ? $user->status_before_suspension : $user->status;
            $this->lock($user, self::CLOSED_REASON, $before);
            $user->forceFill(['closed_at' => now()])->save();
            AuditLog::record('user.closed', $user, ['request' => $request, 'status_before' => $before], $admin);
        });

        $this->endSessions($user);
    }

    /** Administrators are never suspended or closed here, and nobody acts on their own account. */
    private function guard(User $user, User $admin): void
    {
        if ($user->isAdmin() || $user->is($admin)) {
            throw new LogicException('Administrator accounts are not suspended or closed from the user pages.');
        }
    }

    private function lock(User $user, string $reason, ?string $before = null): void
    {
        $user->forceFill([
            'status' => 'suspended',
            'status_reason' => $reason,
            'suspended_at' => $user->suspended_at ?? now(),
            'status_before_suspension' => $before ?? $user->status,
        ])->save();
    }

    /**
     * Sign the account out everywhere: delete its sessions (the database driver keeps them in a
     * table, with the user's id) and replace its "remember me" token, so an old cookie no longer
     * matches.
     */
    private function endSessions(User $user): void
    {
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }
        $user->forceFill(['remember_token' => Str::random(60)])->save();
    }

    /**
     * For an account suspended before PB-43 (no status saved): verified if a side was ever
     * switched on or its KYC was reviewed, otherwise waiting for verification.
     */
    private static function likelyStatus(User $user): string
    {
        return $user->investing_enabled_at || $user->borrowing_enabled_at || $user->kyc_reviewed_at ? 'verified' : 'pending_verification';
    }
}
