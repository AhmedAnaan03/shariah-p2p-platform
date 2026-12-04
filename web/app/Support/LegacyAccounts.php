<?php

namespace App\Support;

/**
 * ACCOUNTS-1: how an account from the role era (one role per user: borrower, investor or admin)
 * becomes an account type with capabilities. Used once, by the
 * add_account_types_to_users_table migration; kept as a pure function so the mapping can be
 * unit-tested row by row.
 *
 *   investor                                  → individual, investing on from the date they
 *                                               accepted the risk acknowledgement (off if never)
 *   borrower (individual), verified/suspended → individual, borrowing on from their verification
 *   borrower (individual), pending/rejected   → individual, nothing on yet: once verified they
 *                                               use "Apply for financing" (finances pre-filled)
 *   borrower (SME)                            → sme, borrowing on from sign-up (an SME is a
 *                                               borrowing account; verification still gates
 *                                               submitting a request, as before)
 *   admin                                     → admin, nothing on
 */
final class LegacyAccounts
{
    /**
     * @param  string  $role  the old roles.name
     * @param  ?string  $borrowerType  borrower_profiles.borrower_type, if the user has a profile
     * @param  string  $status  users.status
     * @param  ?string  $riskAcknowledgedAt  investor_profiles.risk_acknowledged_at
     * @param  ?string  $verifiedAt  when an administrator verified the account (audit log), if known
     * @param  ?string  $reviewedAt  users.kyc_reviewed_at, the fallback for $verifiedAt
     * @param  string  $createdAt  users.created_at
     * @return array{account_type: string, investing_enabled_at: ?string, borrowing_enabled_at: ?string}
     */
    public static function map(
        string $role,
        ?string $borrowerType,
        string $status,
        ?string $riskAcknowledgedAt,
        ?string $verifiedAt,
        ?string $reviewedAt,
        string $createdAt,
    ): array {
        return match (true) {
            $role === 'admin' => self::row(AccountType::ADMIN),
            $role === 'investor' => self::row(AccountType::INDIVIDUAL, investing: $riskAcknowledgedAt),
            $role === 'borrower' && $borrowerType === 'sme' => self::row(AccountType::SME, borrowing: $createdAt),
            $role === 'borrower' => self::row(
                AccountType::INDIVIDUAL,
                // Verified once: the administrator checked the finances then, so borrowing stays on.
                borrowing: in_array($status, ['verified', 'suspended'], true) ? ($verifiedAt ?? $reviewedAt ?? $createdAt) : null,
            ),
            default => throw new \InvalidArgumentException("Unknown role [{$role}]."),
        };
    }

    /**
     * @return array{account_type: string, investing_enabled_at: ?string, borrowing_enabled_at: ?string}
     */
    private static function row(string $type, ?string $investing = null, ?string $borrowing = null): array
    {
        return ['account_type' => $type, 'investing_enabled_at' => $investing, 'borrowing_enabled_at' => $borrowing];
    }
}
