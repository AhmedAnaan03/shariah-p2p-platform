<?php

namespace App\Support;

/**
 * ACCOUNTS-1: what kind of account a user has, and which sides it can switch on. Replaces the
 * single role (borrower, investor or admin) of PB-06.
 *
 *   individual  a person: can switch on investing (self-declared, at once) and borrowing
 *               (finances checked by an administrator first), either or both
 *   sme         a business: borrows only, through the SME borrower flow
 *   admin       an administrator: neither side
 *
 * The account type decides which portal shell, rail and dashboard a user sees; what they may
 * do is decided by capabilities (User::canInvest(), User::canBorrow()), never by the type alone.
 */
final class AccountType
{
    public const INDIVIDUAL = 'individual';

    public const SME = 'sme';

    public const ADMIN = 'admin';

    public const ALL = [self::INDIVIDUAL, self::SME, self::ADMIN];

    /** The types a visitor may register as. Administrators are never created by the public form. */
    public const SELF_REGISTER = [self::INDIVIDUAL, self::SME];

    public const LABELS = [
        self::INDIVIDUAL => 'Individual',
        self::SME => 'SME',
        self::ADMIN => 'Administrator',
    ];

    /** The two sides an account can have. */
    public const INVEST = 'invest';

    public const BORROW = 'borrow';

    /**
     * Which sides each type can ever have. A side missing here is refused outright (403); a side
     * listed but not switched on yet shows a "Start investing" or "Apply for financing" page.
     */
    private const SIDES = [
        self::INDIVIDUAL => [self::INVEST, self::BORROW],
        self::SME => [self::BORROW],
        self::ADMIN => [],
    ];

    /**
     * The route prefix (and route-name prefix) of each type's portal. An SME keeps the borrower
     * portal it had before account types; an Individual has its own.
     */
    private const PORTALS = [
        self::INDIVIDUAL => 'individual',
        self::SME => 'borrower',
        self::ADMIN => 'admin',
    ];

    public static function allows(?string $type, string $side): bool
    {
        return in_array($side, self::SIDES[$type] ?? [], true);
    }

    public static function portal(string $type): string
    {
        return self::PORTALS[$type];
    }

    public static function label(?string $type): string
    {
        return self::LABELS[$type] ?? '';
    }
}
