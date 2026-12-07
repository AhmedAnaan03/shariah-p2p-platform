<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\BusinessReport;
use App\Models\Campaign;
use App\Models\InvestorProfile;
use App\Models\KycUpdate;
use App\Models\Pledge;
use App\Models\ShariahRuleVersion;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * PB-41: how the audit log viewer names and groups what was recorded. Every action the app
 * writes (AuditLog::record) has a plain-words label and an area for the filter; an action not
 * listed here is shown by its own name, so a new one never breaks the viewer.
 */
final class AuditActions
{
    public const AREAS = [
        'accounts' => 'Accounts and KYC',
        'campaigns' => 'Campaigns and reports',
        'money' => 'Pledges, wallets and repayments',
        'shariah' => 'Shariah rules',
        'demo' => 'Demo tools',
    ];

    /** The action names' first part, by area. */
    private const AREA_PREFIXES = [
        'accounts' => ['user', 'account', 'kyc', 'investor', 'credit_report'],
        'campaigns' => ['campaign', 'risk_note', 'business_report'],
        'money' => ['pledge', 'wallet', 'repayment'],
        'shariah' => ['shariah', 'shariah_rules'],
        'demo' => ['demo'],
    ];

    public const ACTORS = [
        'admin' => 'Administrators',
        'user' => 'Individuals and SMEs',
        'platform' => 'The platform (scheduled jobs)',
    ];

    public const PERIODS = [
        'today' => 'Today',
        '7d' => 'Last 7 days',
        '30d' => 'Last 30 days',
    ];

    public const LABELS = [
        'user.submitted_for_verification' => 'Account sent for verification',
        'user.verified' => 'Account verified',
        'user.rejected' => 'Verification rejected',
        'user.suspended' => 'Account suspended',
        'user.reinstated' => 'Account reinstated',
        'user.closed' => 'Account closed at the user’s request',
        'account.data_exported' => 'Data exported',
        // PB-69
        'account.date_of_birth_added' => 'Date of birth added',
        'account.age_restricted' => 'Account restricted: under 18',
        'credit_report.checked' => 'Credit report checked',
        'credit_report.rechecked' => 'Credit report checks re-run',
        'credit_report.unavailable' => 'Credit report couldn’t be checked automatically',
        'credit_report.override' => 'Approved despite credit report findings',
        'account.financing_applied' => 'Applied for financing',
        'account.investing_enabled' => 'Investing switched on',
        'account.logged_out_other_devices' => 'Signed out of other devices',
        'investor.risk_acknowledged' => 'Investment risks acknowledged',
        'kyc.confirmed' => 'Details confirmed',
        'kyc.contact_changed' => 'Contact details changed',
        'kyc.document_submitted' => 'KYC document sent',
        'kyc.update_submitted' => 'KYC update sent',
        'kyc.update_withdrawn' => 'KYC update withdrawn',
        'kyc.update_approved' => 'KYC update approved',
        'kyc.update_rejected' => 'KYC update rejected',
        'campaign.submitted' => 'Financing request submitted',
        'campaign.scoring_started' => 'Risk scoring started',
        'campaign.scored' => 'Risk score received',
        'campaign.approved' => 'Campaign approved',
        'campaign.rejected' => 'Campaign rejected',
        'campaign.suspended' => 'Campaign suspended',
        'campaign.funded' => 'Campaign funded',
        'campaign.not_funded' => 'Campaign not funded',
        'campaign.disbursed' => 'Funds paid out',
        'campaign.completed' => 'Campaign completed',
        'risk_note.added' => 'Reviewer note added',
        'business_report.submitted' => 'Business report submitted',
        'business_report.approved' => 'Business report approved',
        'business_report.rejected' => 'Business report rejected',
        'pledge.created' => 'Pledge made',
        'wallet.top_up' => 'Wallet topped up',
        'wallet.withdrawal' => 'Withdrawal',
        'repayment.paid' => 'Instalment paid',
        'repayment.paid_off' => 'Paid off',
        'shariah.violation' => 'Refused by the Shariah rules',
        'shariah_rules.updated' => 'Shariah rules changed',
        'demo.kyc_review_moved' => 'Demo: KYC review moved',
        'demo.sample_report' => 'Demo: sample report',
        'demo.schedule_moved' => 'Demo: schedule moved',
    ];

    public static function label(string $action): string
    {
        return self::LABELS[$action] ?? Str::ucfirst(str_replace(['.', '_'], ' ', $action));
    }

    public static function area(string $action): ?string
    {
        $prefix = Str::before($action, '.');
        foreach (self::AREA_PREFIXES as $area => $prefixes) {
            if (in_array($prefix, $prefixes, true)) {
                return $area;
            }
        }

        return null;
    }

    /** The action-name prefixes of an area, for the filter (`action like 'kyc.%'`). */
    public static function prefixes(string $area): array
    {
        return self::AREA_PREFIXES[$area] ?? [];
    }

    /** Who acted, in words: the person, or the platform for a scheduled job. */
    public static function actor(AuditLog $entry): array
    {
        $actor = $entry->actor;

        return [
            'name' => $actor?->name ?? 'The platform',
            'ref' => $actor?->ref,
            'account_type' => $actor?->account_type,
            'url' => $actor ? route('admin.users.show', $actor) : null,
        ];
    }

    /** The record it was about: its kind, reference and admin page (if it has one). */
    public static function subject(AuditLog $entry): ?array
    {
        if ($entry->subject_type === null) {
            return null;
        }
        $ref = $entry->subject_ref;
        $kind = $ref ? Reference::TYPES[Reference::prefixOf($ref)][2] ?? class_basename($entry->subject_type) : Str::headline(class_basename($entry->subject_type));

        return ['kind' => $kind, 'ref' => $ref, 'url' => self::subjectUrl($entry)];
    }

    /**
     * The details recorded with the entry, as label and value rows: keys in words, values as
     * text (a list or nested value as compact JSON).
     *
     * @return list<array{label: string, value: string}>
     */
    public static function details(?array $details): array
    {
        return collect($details ?? [])->map(fn ($value, $key) => [
            'label' => Str::ucfirst(str_replace('_', ' ', (string) $key)),
            'value' => match (true) {
                is_bool($value) => $value ? 'Yes' : 'No',
                $value === null => '—',
                is_scalar($value) => (string) $value,
                default => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            },
        ])->values()->all();
    }

    private static function subjectUrl(AuditLog $entry): ?string
    {
        $subject = $entry->subject;

        return match (true) {
            $subject instanceof User => route('admin.users.show', $subject),
            $subject instanceof Campaign => route('admin.campaigns.show', $subject),
            $subject instanceof Pledge => route('admin.campaigns.show', $subject->campaign_id),
            $subject instanceof BusinessReport => route('admin.reports.show', $subject),
            $subject instanceof KycUpdate => route('admin.kyc-updates.show', $subject),
            $subject instanceof InvestorProfile => route('admin.users.show', $subject->user_id),
            $subject instanceof ShariahRuleVersion => route('admin.shariah-rules.index'),
            default => null,
        };
    }
}
