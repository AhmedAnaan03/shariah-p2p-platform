<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Age;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * PB-69: "Add your date of birth", for an account made before date of birth was asked at
 * registration. Until it is added the account can't pledge or submit financing requests.
 *
 * Asked once: after that it is corrected only through Update KYC, where an administrator
 * checks the change. A date showing the account holder is under 18 is accepted here rather
 * than refused (the account exists already): the account is restricted and flagged to
 * administrators (users.age_restricted_at).
 */
class DateOfBirthController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        if (! $user->needsDateOfBirth()) {
            return to_route($user->portalRoute());
        }

        return Inertia::render('Account/DateOfBirth', [
            'saveUrl' => route('account.date-of-birth.store'),
            'today' => Age::today()->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->needsDateOfBirth(), 403, 'Your date of birth is already on your account. Correct it in Update KYC.');

        $validated = $request->validate([
            'date_of_birth' => ['required', 'date_format:Y-m-d', 'after:1900-01-01', 'before_or_equal:'.Age::today()->toDateString()],
        ], [
            ...Age::messages(),
            'date_of_birth.before_or_equal' => 'Enter your date of birth: it can’t be in the future.',
        ]);

        $adult = Age::isAdult($validated['date_of_birth']);
        DB::transaction(function () use ($user, $validated, $adult) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $user->date_of_birth = $validated['date_of_birth'];
            if (! $adult) {
                $user->age_restricted_at = now();
            }
            $user->save();
            // The date itself is personal data: the audit entry says only that it was added.
            AuditLog::record('account.date_of_birth_added', $user, ['adult' => $adult], $user);
            if (! $adult) {
                AuditLog::record('account.age_restricted', $user, ['reason' => 'under_18'], $user);
            }
        });

        return to_route($user->portalRoute())->with('status', $adult
            ? 'Thank you. Your date of birth has been added.'
            : 'Your date of birth has been added. Because it shows you are under 18, your account is restricted and an administrator will contact you.');
    }
}
