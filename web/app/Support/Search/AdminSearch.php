<?php

namespace App\Support\Search;

use App\Models\AuditLog;
use App\Models\BusinessReport;
use App\Models\Campaign;
use App\Models\KycUpdate;
use App\Models\Pledge;
use App\Models\RepaymentSchedule;
use App\Models\RiskNote;
use App\Models\User;
use App\Models\VerificationDecision;
use App\Models\WalletAccount;
use App\Models\WalletTransaction;
use App\Support\AccountType;
use App\Support\AuditActions;
use App\Support\CampaignPresenter;
use App\Support\ListFilters;
use App\Support\Money;
use App\Support\MudarabahPresenter;
use App\Support\Reference;

/**
 * The administrator's records in the global search (PB-68, PB-71): a reference number of any
 * type, or text matching a person, a campaign, a business report or an audit entry.
 *
 *   AdminSearch::records('cmp-7k2q9d', 6)   → the campaign, its review page as the url
 *   AdminSearch::records('aishath', 6)      → users, then campaigns, reports and audit entries
 *
 * Every result has the shape SearchResult::make() gives. A transfer has no page of its own (url
 * null): the search page shows the record itself. A reference is read the Crockford way
 * (Reference::normalise), so "cmp 7k2q9d" or a mistyped O for 0 still finds it.
 *
 * Only ever called for an administrator: GlobalSearch picks this scope from the signed-in user.
 */
final class AdminSearch
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function records(string $text, int $limit): array
    {
        $ref = Reference::normalise($text);
        if ($ref !== null) {
            $result = self::byReference($ref);

            return $result === null ? [] : [$result];
        }

        // Each kind is limited on its own, then the whole list: people first, as PB-68 had them.
        return array_slice([
            ...self::people($text, $limit),
            ...self::campaigns($text, $limit),
            ...self::reports($text, $limit),
            ...self::auditEntries($text, $limit),
        ], 0, $limit);
    }

    /**
     * One record by its reference, or null.
     *
     * @return array<string, mixed>|null
     */
    public static function byReference(string $ref): ?array
    {
        $type = Reference::TYPES[Reference::prefixOf($ref)][2];
        $result = fn (string $title, ?string $detail, ?string $url, ?string $status = null, ?string $amount = null, ?string $statusLabel = null) => SearchResult::make(GlobalSearch::RECORDS, $ref, $type, $title, $detail, $url, $status, $amount, $statusLabel);

        return match (Reference::prefixOf($ref)) {
            'USR' => ($user = User::findByRef($ref)) ? self::user($user) : null,
            'CMP' => ($campaign = Campaign::with('borrower')->where('ref', $ref)->first()) ? self::campaign($campaign) : null,
            'PLG' => ($pledge = Pledge::with(['campaign', 'investor'])->where('ref', $ref)->first())
                ? $result('Pledge to '.$pledge->campaign->title, $pledge->investor->name, route('admin.campaigns.show', $pledge->campaign), $pledge->status, Money::fromCents(Money::fromDatabase($pledge->amount))) : null,
            'INS' => ($row = RepaymentSchedule::with('campaign')->where('ref', $ref)->first())
                ? self::instalment($row, $result) : null,
            'RPT' => ($report = BusinessReport::with('campaign')->where('ref', $ref)->first()) ? self::report($report) : null,
            'KYC' => ($update = KycUpdate::with('user')->where('ref', $ref)->first())
                ? $result("KYC update from {$update->user->name}", KycUpdate::KIND_LABELS[$update->kind] ?? $update->kind, route('admin.kyc-updates.show', $update), $update->status) : null,
            'VER' => ($decision = VerificationDecision::with(['user', 'admin'])->where('ref', $ref)->first())
                ? $result("Verification of {$decision->user->name}", trim(($decision->admin?->name ?? 'Unknown').' · '.$decision->created_at?->toDateString().($decision->reason ? " · {$decision->reason}" : '')), route('admin.users.show', $decision->user), $decision->decision) : null,
            'NTE' => ($note = RiskNote::with(['campaign', 'author'])->where('ref', $ref)->first())
                ? $result("Reviewer note on {$note->campaign->title}", $note->author->name.' · '.$note->created_at->toDateString(), route('admin.campaigns.show', $note->campaign).'#reviewer-notes') : null,
            'TXN' => self::transfer($ref, $result),
            'AUD' => ($entry = AuditLog::with('actor')->where('ref', $ref)->first()) ? self::auditEntry($entry) : null,
            default => null,
        };
    }

    /**
     * Users by name, email or business name, best matches first (an exact email, then names
     * that start with the text).
     *
     * @return list<array<string, mixed>>
     */
    public static function people(string $text, int $limit): array
    {
        $filters = ListFilters::fromSearch($text);
        $query = User::with('borrowerProfile:id,user_id,business_name');
        $filters->applySearch($query, ['name', 'email', 'borrowerProfile.business_name']);
        $like = ListFilters::escapeLike($text).'%';

        return $query->orderByRaw('email = ? desc', [$text])->orderByRaw('name like ? desc', [$like])->orderBy('name')
            ->limit($limit)->get()->map(self::user(...))->all();
    }

    /**
     * Campaigns and requests by title, as the admin's campaign list searches them.
     *
     * @return list<array<string, mixed>>
     */
    public static function campaigns(string $text, int $limit): array
    {
        $query = Campaign::with('borrower');
        ListFilters::fromSearch($text)->applySearch($query, ['title']);

        return $query->latest('id')->limit($limit)->get()->map(self::campaign(...))->all();
    }

    /**
     * Mudarabah business reports by their campaign's title.
     *
     * @return list<array<string, mixed>>
     */
    public static function reports(string $text, int $limit): array
    {
        $query = BusinessReport::with('campaign');
        ListFilters::fromSearch($text)->applySearch($query, ['campaign.title']);

        return $query->latest('id')->limit($limit)->get()->map(self::report(...))->all();
    }

    /**
     * Audit entries by what happened, in the words the audit log viewer shows.
     *
     * @return list<array<string, mixed>>
     */
    public static function auditEntries(string $text, int $limit): array
    {
        $needle = mb_strtolower($text);
        $actions = array_keys(array_filter(AuditActions::LABELS, fn (string $label, string $action) => str_contains(mb_strtolower($label), $needle) || str_contains($action, $needle), ARRAY_FILTER_USE_BOTH));
        if ($actions === []) {
            return [];
        }

        return AuditLog::with('actor')->whereIn('action', $actions)->latest('id')->limit($limit)->get()->map(self::auditEntry(...))->all();
    }

    /** @return array<string, mixed> */
    private static function user(User $user): array
    {
        return SearchResult::make(
            GlobalSearch::RECORDS, $user->ref, 'User', $user->name,
            implode(' · ', array_filter([$user->email, AccountType::label($user->account_type), $user->borrowerProfile?->business_name])),
            // PB-43: a person's account page, which links to their verification record.
            route('admin.users.show', $user),
            $user->status,
        );
    }

    /** @return array<string, mixed> */
    private static function campaign(Campaign $campaign): array
    {
        return SearchResult::make(
            GlobalSearch::RECORDS, $campaign->ref, 'Campaign', $campaign->title,
            $campaign->borrower->name.' · '.CampaignPresenter::CONTRACT_LABELS[$campaign->contract_type],
            route('admin.campaigns.show', $campaign),
            CampaignPresenter::badgeStatus($campaign),
            Money::fromCents(Money::fromDatabase($campaign->amount_requested)),
        );
    }

    /** @return array<string, mixed> */
    private static function report(BusinessReport $report): array
    {
        return SearchResult::make(
            GlobalSearch::RECORDS, $report->ref, 'Business report', "Business report for {$report->campaign->title}",
            $report->submitted_at?->toDateString(),
            route('admin.reports.show', $report),
            $report->status,
            null,
            MudarabahPresenter::REPORT_STATUS_LABELS[$report->status] ?? null,
        );
    }

    /** @return array<string, mixed> */
    private static function auditEntry(AuditLog $entry): array
    {
        return SearchResult::make(
            GlobalSearch::RECORDS, $entry->ref, 'Audit entry', AuditActions::label($entry->action),
            trim(($entry->actor?->name ?? 'The platform').' · '.$entry->created_at?->toDateTimeString().($entry->subject_ref ? " · {$entry->subject_ref}" : '')),
            route('admin.audit-log.show', $entry),
        );
    }

    /** @return array<string, mixed> */
    private static function instalment(RepaymentSchedule $row, callable $result): array
    {
        [$state, $label] = SearchResult::scheduleState($row);

        return $result(
            SearchResult::scheduleLabel($row)." of {$row->campaign->title}",
            $row->due_date->toDateString(),
            route('admin.campaigns.show', $row->campaign),
            $state, SearchResult::scheduleAmount($row), $label,
        );
    }

    /** @return array<string, mixed>|null */
    private static function transfer(string $ref, callable $result): ?array
    {
        $legs = WalletTransaction::with('walletAccount.user', 'walletAccount.campaign')->where('transfer_ref', $ref)->orderBy('direction')->get();
        if ($legs->isEmpty()) {
            return null;
        }

        $name = fn (?WalletTransaction $leg) => match ($leg?->walletAccount?->type) {
            WalletAccount::TYPE_USER => $leg->walletAccount->user->name.'’s wallet',
            WalletAccount::TYPE_ESCROW => 'escrow for '.$leg->walletAccount->campaign->title,
            default => 'outside the platform',
        };
        $debit = $legs->firstWhere('direction', WalletTransaction::DEBIT);
        $credit = $legs->firstWhere('direction', WalletTransaction::CREDIT);
        $cents = Money::fromDatabase($legs[0]->amount);

        return $result(
            (WalletTransaction::LABELS[$legs[0]->type] ?? $legs[0]->type).' of '.Money::format($cents),
            'From '.$name($debit).' to '.$name($credit).' · '.$legs[0]->created_at?->toDateTimeString(),
            null, null, Money::fromCents($cents),
        );
    }
}
