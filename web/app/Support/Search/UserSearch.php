<?php

namespace App\Support\Search;

use App\Models\BusinessReport;
use App\Models\Campaign;
use App\Models\KycDocument;
use App\Models\KycUpdate;
use App\Models\Pledge;
use App\Models\RepaymentSchedule;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Support\CampaignPresenter;
use App\Support\ListFilters;
use App\Support\MarketplaceFilters;
use App\Support\Money;
use App\Support\MudarabahPresenter;
use App\Support\OnboardingSteps;
use App\Support\PortfolioPositions;
use App\Support\Reference;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Gate;

/**
 * An Individual's or SME's own records and the marketplace, in the global search (PB-71).
 *
 * The rule: a record is found only if the page it links to would show it to this user. So every
 * query below starts from the scope that page itself uses, and nothing else:
 *
 *   their requests          $user->campaigns()                (the financing requests list)
 *   their pledges           PortfolioPositions::campaigns()   (the Investments list)
 *   wallet transactions     WalletTransaction::inWalletOf()    (the wallet page)
 *   the marketplace         MarketplaceFilters::query()        (the marketplace page)
 *
 * and each side only while it is switched on, because its pages are behind capability:invest or
 * capability:borrow: an SME never gets investing results, an investing-only Individual no
 * requests. Campaign results also pass the same CampaignPolicy check as the page they open.
 *
 * Schedule rows and business reports are found by their references on the borrower's own
 * requests only: an investor's view of a campaign never shows them (PB-68), so they aren't found
 * through a pledge either. Verification decisions, reviewer notes and audit entries are the
 * administrator's records: never found here.
 */
final class UserSearch
{
    /** How many of their notifications are looked through (newest first). */
    public const NOTIFICATIONS_SEARCHED = 200;

    public function __construct(private readonly User $user) {}

    /**
     * The user's own records matching $text: one by its reference, or several by text.
     *
     * @return list<array<string, mixed>>
     */
    public function records(string $text, int $limit): array
    {
        $ref = Reference::normalise($text);
        if ($ref !== null) {
            $result = $this->byReference($ref);

            return $result === null ? [] : [$result];
        }

        $filters = ListFilters::fromSearch($text);

        return array_slice([
            ...$this->requests($filters, $limit),
            ...$this->pledges($filters, $limit),
            ...$this->transactions($filters, $limit),
            ...$this->documents($text, $limit),
            ...$this->notifications($text, $limit),
        ], 0, $limit);
    }

    /**
     * Live campaigns this investor could pledge to, exactly as their marketplace lists them. No
     * reference is shown: an investor's view of a campaign never carries one (PB-68).
     *
     * @return list<array<string, mixed>>
     */
    public function marketplace(string $text, int $limit): array
    {
        if (! $this->user->canInvest() || Reference::normalise($text) !== null) {
            return [];
        }

        $query = MarketplaceFilters::query($this->user);
        MarketplaceFilters::search($query, ListFilters::fromSearch($text));

        return $query->orderBy('funding_deadline')->orderBy('id')->limit($limit)->get()
            ->filter(fn (Campaign $campaign) => Gate::forUser($this->user)->allows('browse', $campaign))
            ->map(function (Campaign $campaign) {
                $card = CampaignPresenter::card($campaign);

                return SearchResult::make(
                    GlobalSearch::MARKETPLACE, null, 'Campaign', $campaign->title,
                    // An SME's business name, or "Individual borrower": never a person's name.
                    implode(' · ', [$card['business_name'] ?? $card['sector_label'], CampaignPresenter::CONTRACT_LABELS[$campaign->contract_type]]),
                    $card['url'],
                    CampaignPresenter::badgeStatus($campaign),
                    Money::fromCents(Money::fromDatabase($campaign->amount_requested)),
                );
            })->values()->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function byReference(string $ref): ?array
    {
        $user = $this->user;

        return match (Reference::prefixOf($ref)) {
            'CMP' => $user->canBorrow() && ($campaign = $user->campaigns()->where('ref', $ref)->first()) ? $this->request($campaign) : null,
            'PLG' => ($pledge = $this->ownPledges()->where('ref', $ref)->first()) ? $this->pledge($pledge) : null,
            'TXN' => ($leg = WalletTransaction::inWalletOf($user)->where('transfer_ref', $ref)->first()) ? $this->transaction($leg) : null,
            'INS' => ($row = $this->ownSchedules()->where('ref', $ref)->first()) ? $this->scheduleRow($row) : null,
            'RPT' => ($report = $this->ownReports()->where('ref', $ref)->first()) ? $this->report($report) : null,
            'KYC' => ($update = $this->ownKycUpdates()->where('ref', $ref)->first()) ? $this->kycUpdate($update) : null,
            default => null,
        };
    }

    /** @return list<array<string, mixed>> */
    private function requests(ListFilters $filters, int $limit): array
    {
        if (! $this->user->canBorrow()) {
            return [];
        }

        // The same query and search columns as the financing requests list.
        $query = $this->user->campaigns();
        $filters->applySearch($query, ['ref', 'title']);

        return $query->latest('id')->limit($limit)->get()->map($this->request(...))->filter()->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function pledges(ListFilters $filters, int $limit): array
    {
        // The Investments list's campaigns and search, then this investor's pledges to them.
        $campaigns = PortfolioPositions::campaigns($this->user);
        $filters->applySearch($campaigns, ['title']);

        return $this->ownPledges()->whereIn('campaign_id', $campaigns->select('id'))
            ->latest('id')->limit($limit)->get()->map($this->pledge(...))->filter()->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function transactions(ListFilters $filters, int $limit): array
    {
        // The same query and search columns as the wallet page.
        $query = WalletTransaction::inWalletOf($this->user);
        $filters->applySearch($query, ['transfer_ref', 'description']);

        return $query->orderByDesc('id')->limit($limit)->get()->map($this->transaction(...))->all();
    }

    /**
     * Their current documents, by type and file name. Never their contents: the result opens the
     * documents page, not the file.
     *
     * @return list<array<string, mixed>>
     */
    private function documents(string $text, int $limit): array
    {
        $needle = mb_strtolower($text);
        $types = array_keys(array_filter(KycDocument::TYPE_LABELS, fn (string $label) => str_contains(mb_strtolower($label), $needle)));

        return KycDocument::where('user_id', $this->user->id)->whereNull('replaced_at')
            ->where(fn (Builder $q) => $q->where('original_name', 'like', '%'.ListFilters::escapeLike($text).'%')->orWhereIn('document_type', $types))
            ->latest('id')->limit($limit)->get()
            ->map(fn (KycDocument $document) => SearchResult::make(
                GlobalSearch::RECORDS, null, 'Document', KycDocument::TYPE_LABELS[$document->document_type] ?? 'Document',
                $document->original_name, $this->documentsUrl(), $document->status,
            ))->all();
    }

    /**
     * Their notifications, by their words or the references in them.
     *
     * @return list<array<string, mixed>>
     */
    private function notifications(string $text, int $limit): array
    {
        $needle = mb_strtolower($text);

        return $this->user->notifications()->limit(self::NOTIFICATIONS_SEARCHED)->get()
            ->filter(fn (DatabaseNotification $n) => str_contains(mb_strtolower((string) ($n->data['message'] ?? '')), $needle)
                || collect($n->data['refs'] ?? [])->contains(fn ($ref) => str_contains(mb_strtolower((string) $ref), $needle)))
            ->take($limit)
            ->map(fn (DatabaseNotification $n) => SearchResult::make(
                GlobalSearch::RECORDS, null, 'Notification', (string) ($n->data['message'] ?? 'Notification'),
                $n->created_at?->toDateString(), route('notifications.open', $n->id, false),
            ))->values()->all();
    }

    /** @return array<string, mixed>|null */
    private function request(Campaign $campaign): ?array
    {
        if (! Gate::forUser($this->user)->allows('view', $campaign)) {
            return null;
        }

        return SearchResult::make(
            GlobalSearch::RECORDS, $campaign->ref, 'Financing request', $campaign->title,
            CampaignPresenter::CONTRACT_LABELS[$campaign->contract_type],
            route('borrower.campaigns.show', $campaign, false),
            CampaignPresenter::badgeStatus($campaign),
            Money::fromCents(Money::fromDatabase($campaign->amount_requested)),
        );
    }

    /** @return array<string, mixed>|null */
    private function pledge(Pledge $pledge): ?array
    {
        if (! Gate::forUser($this->user)->allows('browse', $pledge->campaign)) {
            return null;
        }

        return SearchResult::make(
            GlobalSearch::RECORDS, $pledge->ref, 'Pledge', 'Pledge to '.$pledge->campaign->title,
            $pledge->created_at?->toDateString(),
            route('investor.campaigns.show', $pledge->campaign, false),
            $pledge->status,
            Money::fromCents(Money::fromDatabase($pledge->amount)),
        );
    }

    /** @return array<string, mixed> */
    private function transaction(WalletTransaction $leg): array
    {
        $cents = Money::fromDatabase($leg->amount);

        return SearchResult::make(
            GlobalSearch::RECORDS, $leg->transfer_ref, 'Wallet transaction', WalletTransaction::LABELS[$leg->type] ?? $leg->type,
            implode(' · ', array_filter([$leg->description, $leg->created_at?->toDateString()])),
            // The wallet page, filtered to this transfer.
            route($this->user->portalPrefix().'.wallet.show', [ListFilters::SEARCH => $leg->transfer_ref], false),
            null,
            // Money into the wallet is positive, out of it negative, as the wallet shows it.
            Money::fromCents($leg->direction === WalletTransaction::DEBIT ? -$cents : $cents),
        );
    }

    /** @return array<string, mixed> */
    private function scheduleRow(RepaymentSchedule $row): array
    {
        [$state, $label] = SearchResult::scheduleState($row);

        return SearchResult::make(
            GlobalSearch::RECORDS, $row->ref, 'Schedule row', SearchResult::scheduleLabel($row).' of '.$row->campaign->title,
            $row->due_date->toDateString(),
            route('borrower.campaigns.show', $row->campaign, false).'#schedule',
            $state, SearchResult::scheduleAmount($row), $label,
        );
    }

    /** @return array<string, mixed> */
    private function report(BusinessReport $report): array
    {
        return SearchResult::make(
            GlobalSearch::RECORDS, $report->ref, 'Business report', "Business report for {$report->campaign->title}",
            $report->submitted_at?->toDateString(),
            route('borrower.campaigns.show', $report->campaign, false),
            $report->status, null, MudarabahPresenter::REPORT_STATUS_LABELS[$report->status] ?? null,
        );
    }

    /** @return array<string, mixed> */
    private function kycUpdate(KycUpdate $update): array
    {
        return SearchResult::make(
            GlobalSearch::RECORDS, $update->ref, 'KYC update', KycUpdate::KIND_LABELS[$update->kind] ?? 'KYC update',
            $update->submitted_at?->toDateString(),
            route($this->user->portalPrefix().'.kyc.show', [], false),
            $update->status,
        );
    }

    /** @return Builder<Pledge> */
    private function ownPledges(): Builder
    {
        // The Investments pages are behind capability:invest.
        return Pledge::with('campaign')->where('investor_id', $this->user->canInvest() ? $this->user->id : 0);
    }

    /** @return Builder<RepaymentSchedule> */
    private function ownSchedules(): Builder
    {
        return RepaymentSchedule::with('campaign')->whereIn('campaign_id', $this->ownRequestIds());
    }

    /** @return Builder<BusinessReport> */
    private function ownReports(): Builder
    {
        return BusinessReport::with('campaign')->whereIn('campaign_id', $this->ownRequestIds());
    }

    /**
     * Their requests' ids, while borrowing is on (the request pages are behind capability:borrow).
     */
    private function ownRequestIds(): Builder
    {
        return Campaign::select('id')->where('borrower_id', $this->user->canBorrow() ? $this->user->id : 0);
    }

    /** Update KYC shows their updates once they are verified (KycController::unlessVerified). */
    private function ownKycUpdates(): Builder
    {
        return KycUpdate::where('user_id', $this->user->status === 'verified' ? $this->user->id : 0);
    }

    private function documentsUrl(): string
    {
        $portal = $this->user->portalPrefix();

        return $this->user->status === 'verified'
            ? route("{$portal}.kyc.edit", 'documents', false)
            : route("{$portal}.onboarding.show", OnboardingSteps::DOCUMENTS, false);
    }
}
