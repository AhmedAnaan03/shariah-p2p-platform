<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\AccountType;
use App\Support\AuditActions;
use App\Support\ListFilters;
use App\Support\ReturnUrl;
use App\Support\TableQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * PB-41: the audit log viewer. Read-only: this controller only has index and show, the routes
 * are GET only (AuditLogViewerTest checks there is no other), and AuditLog itself refuses to
 * change or delete an entry. Entries are written by AuditLog::record wherever something
 * critical happens: verification, campaign and report decisions, Shariah rule changes, account
 * suspensions and closures, money moving.
 */
class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = ListFilters::from($request, [
            'area' => array_keys(AuditActions::AREAS),
            'actor' => array_keys(AuditActions::ACTORS),
            'period' => array_keys(AuditActions::PERIODS),
        ]);
        $query = AuditLog::with(['actor:id,ref,name,email,account_type', 'subject'])
            ->when($filters->get('area'), fn ($q, $area) => $q->where(function ($q) use ($area) {
                foreach (AuditActions::prefixes($area) as $prefix) {
                    $q->orWhere('action', 'like', ListFilters::escapeLike($prefix).'.%');
                }
            }))
            ->when($filters->get('actor'), fn ($q, $actor) => self::whereActor($q, $actor))
            ->when($filters->get('period'), fn ($q, $period) => $q->where('created_at', '>=', match ($period) {
                'today' => now()->startOfDay(),
                '7d' => now()->subDays(7),
                '30d' => now()->subDays(30),
            }));
        $filters->applySearch($query, ['ref', 'subject_ref', 'action', 'actor.ref', 'actor.name', 'actor.email']);

        $actor = fn ($q, $dir) => $q->orderBy(User::select('name')->whereColumn('users.id', 'audit_logs.actor_id'), $dir);
        $table = TableQuery::from($request, ['when' => 'created_at', 'ref' => 'ref', 'action' => 'action', 'actor' => $actor, 'subject' => 'subject_ref'], 'when', 'desc');

        return Inertia::render('Admin/AuditLog/Index', [
            'entries' => $table->paginate($query, fn (AuditLog $entry) => self::row($entry)),
            'table' => $table->toArray(),
            'hasAny' => AuditLog::exists(),
            'filters' => $filters->toArray(),
            'filterOptions' => [
                'area' => ListFilters::options(AuditActions::AREAS),
                'actor' => ListFilters::options(AuditActions::ACTORS),
                'period' => ListFilters::options(AuditActions::PERIODS),
            ],
        ]);
    }

    public function show(Request $request, AuditLog $auditLog): Response
    {
        $auditLog->load('actor');

        return Inertia::render('Admin/AuditLog/Show', [
            'entry' => self::row($auditLog) + ['ip_address' => $auditLog->ip_address],
            'back' => ReturnUrl::back($request, 'admin.audit-log.index'),
        ]);
    }

    /** @return array<string, mixed> */
    private static function row(AuditLog $entry): array
    {
        return [
            'id' => $entry->id,
            'ref' => $entry->ref,
            'action' => $entry->action,
            'label' => AuditActions::label($entry->action),
            'area' => AuditActions::AREAS[AuditActions::area($entry->action)] ?? null,
            'at' => $entry->created_at->toIso8601String(),
            'actor' => AuditActions::actor($entry),
            'subject' => AuditActions::subject($entry),
            'details' => AuditActions::details($entry->details),
            'url' => route('admin.audit-log.show', $entry),
        ];
    }

    private static function whereActor(Builder $query, string $actor): void
    {
        match ($actor) {
            'platform' => $query->whereNull('actor_id'),
            'admin' => $query->whereHas('actor', fn ($q) => $q->where('account_type', AccountType::ADMIN)),
            'user' => $query->whereHas('actor', fn ($q) => $q->whereIn('account_type', AccountType::SELF_REGISTER)),
        };
    }
}
