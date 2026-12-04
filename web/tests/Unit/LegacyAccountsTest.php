<?php

namespace Tests\Unit;

use App\Support\AccountType;
use App\Support\LegacyAccounts;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * ACCOUNTS-1: the migration mapping from a role to an account type with capabilities, one row of
 * the mapping per case (the report's unit test table).
 */
class LegacyAccountsTest extends TestCase
{
    private const CREATED = '2026-11-01 09:00:00';

    private const ACKNOWLEDGED = '2026-11-02 18:10:00';

    private const VERIFIED = '2026-11-03 10:00:00';

    private const REVIEWED = '2026-11-04 11:30:00';

    /**
     * [role, borrower type, status, risk acknowledged at, verified at (audit log), KYC reviewed
     * at, expected account type, expected investing from, expected borrowing from]
     *
     * @return array<string, array{0: string, 1: ?string, 2: string, 3: ?string, 4: ?string, 5: ?string, 6: string, 7: ?string, 8: ?string}>
     */
    public static function mapping(): array
    {
        return [
            'TC-A1-G01 verified investor' => ['investor', null, 'verified', self::ACKNOWLEDGED, self::VERIFIED, self::REVIEWED, AccountType::INDIVIDUAL, self::ACKNOWLEDGED, null],
            'TC-A1-G02 pending investor who accepted the risks' => ['investor', null, 'pending_verification', self::ACKNOWLEDGED, null, null, AccountType::INDIVIDUAL, self::ACKNOWLEDGED, null],
            'TC-A1-G03 investor who never accepted the risks (blank)' => ['investor', null, 'pending_verification', null, null, null, AccountType::INDIVIDUAL, null, null],
            'TC-A1-G04 verified individual borrower' => ['borrower', 'individual', 'verified', null, self::VERIFIED, self::REVIEWED, AccountType::INDIVIDUAL, null, self::VERIFIED],
            'TC-A1-G05 verified, no audit entry: the review date' => ['borrower', 'individual', 'verified', null, null, self::REVIEWED, AccountType::INDIVIDUAL, null, self::REVIEWED],
            'TC-A1-G06 verified, no dates at all: sign-up' => ['borrower', 'individual', 'verified', null, null, null, AccountType::INDIVIDUAL, null, self::CREATED],
            'TC-A1-G07 suspended individual borrower (was verified)' => ['borrower', 'individual', 'suspended', null, self::VERIFIED, null, AccountType::INDIVIDUAL, null, self::VERIFIED],
            'TC-A1-G08 pending individual borrower' => ['borrower', 'individual', 'pending_verification', null, null, null, AccountType::INDIVIDUAL, null, null],
            'TC-A1-G09 rejected individual borrower' => ['borrower', 'individual', 'rejected', null, null, null, AccountType::INDIVIDUAL, null, null],
            'TC-A1-G10 borrower with no profile yet (blank)' => ['borrower', null, 'pending_verification', null, null, null, AccountType::INDIVIDUAL, null, null],
            'TC-A1-G11 verified SME' => ['borrower', 'sme', 'verified', null, self::VERIFIED, self::REVIEWED, AccountType::SME, null, self::CREATED],
            'TC-A1-G12 pending SME' => ['borrower', 'sme', 'pending_verification', null, null, null, AccountType::SME, null, self::CREATED],
            'TC-A1-G13 administrator' => ['admin', null, 'verified', null, null, null, AccountType::ADMIN, null, null],
        ];
    }

    #[DataProvider('mapping')]
    public function test_each_old_account_maps_to_its_type_and_capabilities(
        string $role, ?string $borrowerType, string $status, ?string $acknowledged, ?string $verified, ?string $reviewed,
        string $type, ?string $investing, ?string $borrowing,
    ): void {
        $this->assertSame(
            ['account_type' => $type, 'investing_enabled_at' => $investing, 'borrowing_enabled_at' => $borrowing],
            LegacyAccounts::map($role, $borrowerType, $status, $acknowledged, $verified, $reviewed, self::CREATED),
        );
    }

    public function test_tc_a1_g14_an_unknown_role_is_refused_rather_than_guessed(): void
    {
        $this->expectException(InvalidArgumentException::class);

        LegacyAccounts::map('superuser', null, 'verified', null, null, null, self::CREATED);
    }
}
