<?php

namespace App\Support;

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

/**
 * The administrator's global search (PB-68): a reference number of any type, or a person's name,
 * email or business name.
 *
 *   AdminSearch::find('cmp-7k2q9d')   → one result with the campaign's review page as its url
 *   AdminSearch::find('aishath')      → every user whose name, email or business matches
 *
 * Each result: ref, type (plain name), title, detail and url, the page that shows the record
 * best. A transfer or an audit entry has no page of its own yet (url null): the search page
 * shows the record itself. A reference is read the Crockford way (Reference::normalise), so
 * "cmp 7k2q9d" or a mistyped O for 0 still finds it.
 */
final class AdminSearch
{
    public const LIMIT = 50;

    /**
     * @return list<array{ref: string, type: string, title: string, detail: string|null, url: string|null}>
     */
    public static function find(string $query): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        $ref = Reference::normalise($query);
        if ($ref !== null) {
            $result = self::byReference($ref);

            return $result === null ? [] : [$result];
        }

        return self::people($query);
    }

    /**
     * @return array{ref: string, type: string, title: string, detail: string|null, url: string|null}|null
     */
    public static function byReference(string $ref): ?array
    {
        $type = Reference::TYPES[Reference::prefixOf($ref)][2];
        $result = fn (string $title, ?string $detail, ?string $url) => ['ref' => $ref, 'type' => $type, 'title' => $title, 'detail' => $detail, 'url' => $url];

        return match (Reference::prefixOf($ref)) {
            'USR' => ($user = User::findByRef($ref)) ? $result($user->name, $user->email.' · '.AccountType::label($user->account_type), self::userUrl($user)) : null,
            'CMP' => ($campaign = Campaign::with('borrower')->where('ref', $ref)->first())
                ? $result($campaign->title, $campaign->borrower->name.' · '.$campaign->contract_type, route('admin.campaigns.show', $campaign)) : null,
            'PLG' => ($pledge = Pledge::with(['campaign', 'investor'])->where('ref', $ref)->first())
                ? $result('Pledge of '.Money::format(Money::fromDatabase($pledge->amount)).' to '.$pledge->campaign->title, $pledge->investor->name.' · '.$pledge->status, route('admin.campaigns.show', $pledge->campaign)) : null,
            'INS' => ($row = RepaymentSchedule::with('campaign')->where('ref', $ref)->first())
                ? $result("Schedule row {$row->instalment_no} of {$row->campaign->title}", 'Planned for '.$row->due_date->toDateString().' · '.$row->status, route('admin.campaigns.show', $row->campaign)) : null,
            'RPT' => ($report = BusinessReport::with('campaign')->where('ref', $ref)->first())
                ? $result("Business report for {$report->campaign->title}", $report->status, route('admin.reports.show', $report)) : null,
            'KYC' => ($update = KycUpdate::with('user')->where('ref', $ref)->first())
                ? $result("KYC update from {$update->user->name}", $update->kind.' · '.$update->status, route('admin.kyc-updates.show', $update)) : null,
            'VER' => ($decision = VerificationDecision::with(['user', 'admin'])->where('ref', $ref)->first())
                ? $result("Verification of {$decision->user->name}: {$decision->decision}", trim(($decision->admin?->name ?? 'Unknown').' · '.$decision->created_at?->toDateString().($decision->reason ? " · {$decision->reason}" : '')), self::userUrl($decision->user)) : null,
            'NTE' => ($note = RiskNote::with(['campaign', 'author'])->where('ref', $ref)->first())
                ? $result("Reviewer note on {$note->campaign->title}", $note->author->name.' · '.$note->created_at->toDateString(), route('admin.campaigns.show', $note->campaign).'#reviewer-notes') : null,
            'TXN' => self::transfer($ref, $result),
            'AUD' => ($entry = AuditLog::with('actor')->where('ref', $ref)->first())
                ? $result($entry->action, trim(($entry->actor?->name ?? 'The platform').' · '.$entry->created_at?->toDateTimeString().($entry->subject_ref ? " · {$entry->subject_ref}" : '')), route('admin.audit-log.show', $entry)) : null,
            default => null,
        };
    }

    /**
     * Users by name, email or business name, best matches first (an exact email, then names
     * that start with the text).
     *
     * @return list<array{ref: string, type: string, title: string, detail: string|null, url: string|null}>
     */
    public static function people(string $text): array
    {
        $filters = ListFilters::fromSearch($text);
        $query = User::with('borrowerProfile:id,user_id,business_name');
        $filters->applySearch($query, ['name', 'email', 'borrowerProfile.business_name']);
        $like = ListFilters::escapeLike($text).'%';

        return $query->orderByRaw('email = ? desc', [$text])->orderByRaw('name like ? desc', [$like])->orderBy('name')
            ->limit(self::LIMIT)->get()
            ->map(fn (User $user) => [
                'ref' => $user->ref,
                'type' => 'User',
                'title' => $user->name,
                'detail' => implode(' · ', array_filter([$user->email, AccountType::label($user->account_type), $user->borrowerProfile?->business_name])),
                'url' => self::userUrl($user),
            ])->all();
    }

    /**
     * Where a user's record is opened from the search. PB-43 (B2) gives users a page of their own;
     * until then it is their verification record.
     */
    private static function userUrl(User $user): string
    {
        // PB-43: a person's account page, which links to their verification record.
        return route('admin.users.show', $user);
    }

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

        return $result(
            (WalletTransaction::LABELS[$legs[0]->type] ?? $legs[0]->type).' of '.Money::format(Money::fromDatabase($legs[0]->amount)),
            'From '.$name($debit).' to '.$name($credit).' · '.$legs[0]->created_at?->toDateTimeString(),
            null,
        );
    }
}
