<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CloseAccountRequest;
use App\Http\Requests\Admin\SuspendUserRequest;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\LegalAcceptance;
use App\Models\Pledge;
use App\Models\User;
use App\Services\AccountSuspension;
use App\Services\WalletLedger;
use App\Support\AccountClosure;
use App\Support\AccountType;
use App\Support\AuditActions;
use App\Support\Legal\LegalDocuments;
use App\Support\ListFilters;
use App\Support\Money;
use App\Support\ReturnUrl;
use App\Support\TableQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * PB-43: the administrator's user management. Every account in thin rows, searchable by
 * reference, name, email or business; each account's page with its details, its sessions, its
 * legal acceptances and its recent audit entries, and the actions an administrator may take:
 * suspend (with a reason), reinstate, and close at the user's request (AccountSuspension).
 * Inside the admin portal group, so only administrators reach it.
 */
class UserController extends Controller
{
    public const STATUS_FILTERS = [
        'pending_verification' => 'Waiting for verification',
        'verified' => 'Verified',
        'rejected' => 'Rejected',
        'suspended' => 'Suspended',
        'closed' => 'Closed',
    ];

    public const SOURCE_LABELS = [
        LegalAcceptance::SOURCE_REGISTRATION => 'At registration',
        LegalAcceptance::SOURCE_START_INVESTING => 'On starting to invest',
        LegalAcceptance::SOURCE_UPDATE => 'Accepted a new version',
        LegalAcceptance::SOURCE_BACKFILL => 'Recorded for an existing account',
    ];

    public function index(Request $request): Response
    {
        $filters = ListFilters::from($request, ['type' => AccountType::ALL, 'status' => array_keys(self::STATUS_FILTERS)]);
        $query = User::with('borrowerProfile:id,user_id,business_name')
            ->when($filters->get('type'), fn ($q, $type) => $q->where('account_type', $type))
            ->when($filters->get('status'), fn ($q, $status) => self::whereStatus($q, $status));
        $filters->applySearch($query, ['ref', 'name', 'email', 'borrowerProfile.business_name']);

        $table = TableQuery::from($request, [
            'ref' => 'ref', 'name' => 'name', 'account' => 'account_type', 'status' => 'status', 'registered' => 'created_at',
        ], 'registered', 'desc');

        return Inertia::render('Admin/Users/Index', [
            'users' => $table->paginate($query, fn (User $user) => [
                'id' => $user->id,
                'ref' => $user->ref,
                'name' => $user->name,
                'email' => $user->email,
                'account_type' => $user->account_type,
                'status' => self::status($user),
                'status_label' => self::statusLabel($user),
                'business_name' => $user->borrowerProfile?->business_name,
                'sides' => self::sides($user),
                'registered_at' => $user->created_at->toIso8601String(),
                'kyc_reviewed_at' => $user->kyc_reviewed_at?->toIso8601String(),
                'suspended_at' => $user->suspended_at?->toIso8601String(),
                // PB-69: a date of birth added later showed the account holder is under 18.
                'age_restricted_at' => $user->age_restricted_at?->toIso8601String(),
                'url' => route('admin.users.show', $user),
            ]),
            'table' => $table->toArray(),
            'filters' => $filters->toArray(),
            'filterOptions' => [
                'type' => ListFilters::options([AccountType::INDIVIDUAL => 'Individuals', AccountType::SME => 'SMEs', AccountType::ADMIN => 'Administrators']),
                'status' => ListFilters::options(self::STATUS_FILTERS),
            ],
        ]);
    }

    public function show(Request $request, User $user): Response
    {
        $user->load(['borrowerProfile', 'legalAcceptances']);
        $managed = ! $user->isAdmin() && ! $user->is($request->user());
        $closure = $managed ? AccountClosure::check($user) : null;

        return Inertia::render('Admin/Users/Show', [
            'account' => [
                'id' => $user->id,
                'ref' => $user->ref,
                'name' => $user->name,
                'email' => $user->email,
                'account_type' => $user->account_type,
                'account_label' => AccountType::label($user->account_type),
                'status' => self::status($user),
                'status_label' => self::statusLabel($user),
                'status_reason' => $user->status_reason,
                'business_name' => $user->borrowerProfile?->business_name,
                'sides' => self::sides($user),
                'registered_at' => $user->created_at->toIso8601String(),
                'kyc_reviewed_at' => $user->kyc_reviewed_at?->toIso8601String(),
                'suspended_at' => $user->suspended_at?->toIso8601String(),
                'closed_at' => $user->closed_at?->toIso8601String(),
                'age_restricted_at' => $user->age_restricted_at?->toIso8601String(),
                'restores_to' => $user->isSuspended() ? (self::STATUS_FILTERS[$user->status_before_suspension] ?? null) : null,
                'requests' => Campaign::where('borrower_id', $user->id)->count(),
                'pledges' => Pledge::where('investor_id', $user->id)->count(),
                'balance' => Money::fromCents(app(WalletLedger::class)->balanceFor($user)),
                'verification_url' => $user->isAdmin() ? null : route('admin.verifications.show', $user),
            ],
            'sessions' => self::sessions($user),
            'legal' => self::legal($user),
            'activity' => AuditLog::with('actor')
                ->where(fn ($q) => $q->where(fn ($q) => $q->where('subject_type', $user->getMorphClass())->where('subject_id', $user->id))->orWhere('actor_id', $user->id))
                ->latest('id')->limit(10)->get()
                ->map(fn (AuditLog $entry) => [
                    'id' => $entry->id,
                    'ref' => $entry->ref,
                    'action' => AuditActions::label($entry->action),
                    'actor' => AuditActions::actor($entry)['name'],
                    'at' => $entry->created_at->toIso8601String(),
                    'url' => route('admin.audit-log.show', $entry),
                ])->all(),
            'activityUrl' => route('admin.audit-log.index', ['search' => $user->ref]),
            'actions' => [
                'managed' => $managed,
                'suspend' => $managed && ! $user->isSuspended() ? route('admin.users.suspend', $user) : null,
                'reinstate' => $managed && $user->isSuspended() ? route('admin.users.reinstate', $user) : null,
                'close' => $managed && ! $user->isClosed() ? route('admin.users.close', $user) : null,
                'closureBlockers' => $closure['blockers'] ?? [],
            ],
            'back' => ReturnUrl::back($request, 'admin.users.index'),
        ]);
    }

    public function suspend(SuspendUserRequest $request, User $user, AccountSuspension $suspension): RedirectResponse
    {
        $this->ensureManaged($request, $user);
        $suspension->suspend($user, $request->user(), $request->validated('reason'));

        return back()->with('status', "{$user->name}’s account is suspended and signed out everywhere.");
    }

    public function reinstate(Request $request, User $user, AccountSuspension $suspension): RedirectResponse
    {
        $this->ensureManaged($request, $user);
        $suspension->reinstate($user, $request->user());

        return back()->with('status', "{$user->name}’s account is reinstated. They can sign in again.");
    }

    public function close(CloseAccountRequest $request, User $user, AccountSuspension $suspension): RedirectResponse
    {
        $this->ensureManaged($request, $user);
        $suspension->close($user, $request->user(), $request->validated('request'));

        return back()->with('status', "{$user->name}’s account is closed and signed out everywhere. Their records are kept.");
    }

    /** Administrators aren't suspended or closed here, and nobody acts on their own account. */
    private function ensureManaged(Request $request, User $user): void
    {
        abort_if($user->isAdmin() || $user->is($request->user()), 403);
    }

    private static function whereStatus(Builder $query, string $status): void
    {
        match ($status) {
            'closed' => $query->whereNotNull('closed_at'),
            'suspended' => $query->where('status', 'suspended')->whereNull('closed_at'),
            default => $query->where('status', $status),
        };
    }

    /** The status shown: "closed" for a closure, otherwise the stored one. */
    private static function status(User $user): string
    {
        return $user->isClosed() ? 'closed' : $user->status;
    }

    private static function statusLabel(User $user): string
    {
        return self::STATUS_FILTERS[self::status($user)] ?? $user->status;
    }

    /** @return list<string> */
    private static function sides(User $user): array
    {
        return array_values(array_filter([
            $user->investing_enabled_at ? 'Investing' : null,
            $user->borrowing_enabled_at ? 'Borrowing' : null,
        ]));
    }

    /**
     * The account's signed-in sessions (the database session driver keeps each with its user,
     * IP address, browser and last activity). Suspending deletes them all.
     *
     * @return array{count: int, lastActive: string|null}|null
     */
    private static function sessions(User $user): ?array
    {
        if (config('session.driver') !== 'database') {
            return null;
        }
        $rows = DB::table(config('session.table', 'sessions'))->where('user_id', $user->id);
        $last = (clone $rows)->max('last_activity');

        return ['count' => $rows->count(), 'lastActive' => $last ? Carbon::createFromTimestamp($last)->toIso8601String() : null];
    }

    /**
     * Each legal document: the version in force, whether the user has accepted it, and every
     * acceptance on record (version, when, how, from which IP address), newest first.
     *
     * @return list<array<string, mixed>>
     */
    private static function legal(User $user): array
    {
        return collect(LegalDocuments::all())->map(function (array $meta, string $slug) use ($user) {
            $accepted = $user->legalAcceptances->where('document', $slug)->sortByDesc('accepted_at')->values();

            return [
                'document' => $slug,
                'title' => $meta['title'],
                'current' => $meta['version'],
                'acceptedCurrent' => $accepted->contains('version', $meta['version']),
                'acceptances' => $accepted->map(fn (LegalAcceptance $row) => [
                    'version' => $row->version,
                    'accepted_at' => $row->accepted_at->toIso8601String(),
                    'source' => self::SOURCE_LABELS[$row->source] ?? $row->source,
                    'ip_address' => $row->ip_address,
                ])->all(),
            ];
        })->values()->all();
    }
}
