<?php

namespace App\Support;

use App\Models\Campaign;
use App\Models\Island;
use App\Models\KycDocument;
use App\Models\KycUpdate;
use App\Models\LegalAcceptance;
use App\Models\Pledge;
use App\Models\User;
use App\Models\WalletAccount;
use App\Models\WalletTransaction;
use App\Support\Legal\LegalDocuments;

/**
 * PB-65: "Download my data", the right of access: one JSON document of everything the platform
 * holds about the user, built on the server.
 *
 * Every query starts from the user's own id (their profile, KYC updates, documents, requests,
 * pledges, wallet account, acceptances), and each section lists its fields explicitly, so a new
 * column never leaks into the file and nothing about another user can: a pledge shows the
 * campaign's title, never the borrower; a request shows the user's own campaign. Documents are
 * listed by their metadata only, never their files or where they are stored. The user's own
 * national ID number is included, decrypted, because it is theirs (DataExportController asks for
 * the password first).
 */
final class DataExport
{
    public const FORMAT_VERSION = 1;

    /**
     * @return array<string, mixed>
     */
    public static function for(User $user): array
    {
        $profile = $user->identityProfile();

        return [
            'export' => [
                'format_version' => self::FORMAT_VERSION,
                'generated_at' => now()->toIso8601String(),
                'note' => 'Everything Amanah P2P holds about your account. Amanah P2P is an academic prototype; all money in it is simulated.',
            ],
            // PB-68: each record carries its own reference; a pledge never names the campaign's.
            'account' => [
                'ref' => $user->ref,
                'name' => $user->name,
                'email' => $user->email,
                'account_type' => $user->account_type,
                'status' => $user->status,
                'registered_at' => $user->created_at?->toIso8601String(),
                'investing_enabled_at' => $user->investing_enabled_at?->toIso8601String(),
                'borrowing_enabled_at' => $user->borrowing_enabled_at?->toIso8601String(),
                'kyc_reviewed_at' => $user->kyc_reviewed_at?->toIso8601String(),
            ],
            'profile' => $profile === null ? null : self::profile($profile),
            'investing' => $user->investorProfile === null ? null : [
                'risk_acknowledged_at' => $user->investorProfile->risk_acknowledged_at?->toIso8601String(),
            ],
            'settings' => [
                'theme' => $user->theme ?? 'system',
                'reduce_motion' => $user->reduce_motion,
                'sidebar' => $user->sidebar,
                'shariah_mode' => (bool) $user->shariah_mode,
                'email_notifications' => collect(NotificationPreferences::forSettings($user))->mapWithKeys(fn (array $row) => [$row['key'] => $row['email']])->all(),
            ],
            'kyc_updates' => KycUpdate::where('user_id', $user->id)->orderBy('id')->get()->map(fn (KycUpdate $update) => [
                'ref' => $update->ref,
                'kind' => $update->kind,
                'status' => $update->status,
                'changes' => $update->proposed_changes,
                'submitted_at' => $update->submitted_at?->toIso8601String(),
                'decided_at' => $update->reviewed_at?->toIso8601String(),
                'reason' => $update->reason,
            ])->all(),
            'documents' => KycDocument::where('user_id', $user->id)->orderBy('id')->get()->map(fn (KycDocument $document) => [
                'type' => $document->document_type,
                'file_name' => $document->original_name,
                'mime_type' => $document->mime_type,
                'size_bytes' => (int) $document->size_bytes,
                'status' => $document->status,
                'uploaded_at' => $document->created_at?->toIso8601String(),
                'reviewed_at' => $document->reviewed_at?->toIso8601String(),
            ])->all(),
            'financing_requests' => Campaign::where('borrower_id', $user->id)->orderBy('id')->get()->map(fn (Campaign $campaign) => [
                'ref' => $campaign->ref,
                'title' => $campaign->title,
                'contract_type' => $campaign->contract_type,
                'purpose' => $campaign->purpose,
                'amount_requested' => (string) $campaign->amount_requested,
                'tenure_months' => $campaign->tenure_months,
                'status' => $campaign->status,
                'submitted_at' => $campaign->submitted_at?->toIso8601String(),
                'approved_at' => $campaign->approved_at?->toIso8601String(),
                'funded_at' => $campaign->funded_at?->toIso8601String(),
            ])->all(),
            'pledges' => Pledge::where('investor_id', $user->id)->with('campaign:id,title,contract_type')->orderBy('id')->get()->map(fn (Pledge $pledge) => [
                'ref' => $pledge->ref,
                'campaign' => $pledge->campaign?->title,
                'contract_type' => $pledge->campaign?->contract_type,
                'amount' => (string) $pledge->amount,
                'status' => $pledge->status,
                'pledged_at' => $pledge->created_at?->toIso8601String(),
            ])->all(),
            'wallet_transactions' => self::wallet($user),
            'legal_acceptances' => LegalAcceptance::where('user_id', $user->id)->orderBy('accepted_at')->get()->map(fn (LegalAcceptance $row) => [
                'document' => LegalDocuments::all()[$row->document]['title'] ?? $row->document,
                'version' => $row->version,
                'accepted_at' => $row->accepted_at->toIso8601String(),
                'ip_address' => $row->ip_address,
                'how' => $row->source,
            ])->all(),
        ];
    }

    /**
     * The identity and financial profile, field by field (no internal ids).
     *
     * @return array<string, mixed>
     */
    private static function profile($profile): array
    {
        $fields = [
            'borrower_type', 'phone', 'national_id_no', 'address_house', 'address_road', 'postcode',
            'business_name', 'business_registration_no', 'sector', 'years_operating',
            'monthly_income', 'monthly_debt_repayments', 'employment_years', 'housing',
            'open_credit_lines', 'late_payments_2y', 'public_records',
            'monthly_profit', 'revenue_latest_year', 'revenue_previous_year', 'monthly_business_commitments',
            // PB-67: what the business-loan model scores besides the figures.
            'employees', 'is_franchise',
        ];
        $out = [];
        foreach ($fields as $field) {
            $value = $profile->{$field};
            $out[$field] = $value === null || is_scalar($value) ? $value : (string) $value;
        }
        $island = $profile->island_id === null ? null : Island::with('atoll')->find($profile->island_id);
        $out['island'] = $island === null ? null : trim($island->name.', '.($island->atoll?->name ?? ''), ', ');

        return $out;
    }

    /**
     * The user's own wallet entries, newest last, signed like the Wallet page.
     *
     * @return list<array<string, mixed>>
     */
    private static function wallet(User $user): array
    {
        $account = WalletAccount::where('user_id', $user->id)->first();
        if ($account === null) {
            return [];
        }

        return WalletTransaction::where('wallet_account_id', $account->id)->orderBy('id')->get()->map(fn (WalletTransaction $entry) => [
            'ref' => $entry->transfer_ref,
            'type' => WalletTransaction::LABELS[$entry->type] ?? $entry->type,
            'amount' => ($entry->direction === WalletTransaction::DEBIT ? '-' : '').$entry->amount,
            'balance_after' => (string) $entry->balance_after,
            'description' => $entry->description,
            'at' => $entry->created_at?->toIso8601String(),
        ])->values()->all();
    }
}
