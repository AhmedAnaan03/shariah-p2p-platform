<?php

namespace App\Support;

use App\Models\User;

/**
 * PB-65: which notification emails a user wants. Settings has one switch per category; each
 * notification names its category and asks here in via(). In-app (database) notifications are
 * always sent, and messages about the account's own verification and KYC update decisions are
 * always emailed (they have no category, so no switch).
 *
 * Stored on users.notification_preferences as {category: bool}; a category not stored is on.
 */
final class NotificationPreferences
{
    public const PAYMENTS = 'payments';

    public const INVESTMENTS = 'investments';

    public const KYC = 'kyc';

    public const REQUESTS = 'requests';

    public const REPORTS = 'reports';

    /** category => [label, what it covers] */
    public const CATEGORIES = [
        self::PAYMENTS => ['Payments and schedules', 'Your financing paid out, its payment schedule, funding that fell short, and when it is paid off.'],
        self::INVESTMENTS => ['Investments and distributions', 'Campaigns you funded: paid out, completed, refunded when funding fell short, and distributions.'],
        self::KYC => ['KYC reminders', 'When your periodic KYC review is due soon or overdue.'],
        self::REQUESTS => ['Request decisions', 'An administrator approved or rejected one of your financing requests.'],
        self::REPORTS => ['Report decisions', 'An administrator decided a Mudarabah business report.'],
    ];

    /** Shown under the switches: what can't be turned off. */
    public const ALWAYS = 'In-app notifications are always on, and emails about your account’s verification and KYC update decisions are always sent.';

    public static function wantsEmail(User $user, string $category): bool
    {
        return (bool) (($user->notification_preferences ?? [])[$category] ?? true);
    }

    /**
     * Every category with its current setting, for the Settings page.
     *
     * @return list<array{key: string, label: string, description: string, email: bool}>
     */
    public static function forSettings(User $user): array
    {
        return array_map(fn (string $key) => [
            'key' => $key,
            'label' => self::CATEGORIES[$key][0],
            'description' => self::CATEGORIES[$key][1],
            'email' => self::wantsEmail($user, $key),
        ], array_keys(self::CATEGORIES));
    }
}
