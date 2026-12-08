<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * PB-69: the 18+ rule. Ages are worked out on the calendar in Malé (Indian/Maldives, UTC+5),
 * whatever the server's timezone: someone born on 8 Dec 2008 turns 18 at midnight in Malé on
 * 8 Dec 2026, which is still 7 Dec in UTC. Used at registration, when a date of birth is added
 * to an older account, and when one is changed through Update KYC.
 *
 * Dates of birth are stored and compared as YYYY-MM-DD strings.
 */
final class Age
{
    public const MINIMUM = 18;

    public const TIMEZONE = 'Indian/Maldives';

    public const UNDER_AGE = 'You must be 18 or over to use Amanah P2P.';

    /** Today's date in Malé. */
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(self::TIMEZONE)->startOfDay();
    }

    /**
     * The latest birth date that is 18 or over today in Malé: today's date 18 years back.
     * subYearsNoOverflow never rolls into the next month, so on 28 Feb 2026 this is 28 Feb 2008
     * and someone born on 29 Feb 2008 turns 18 on 1 Mar 2026.
     */
    public static function latestAdultBirthDate(?CarbonImmutable $on = null): string
    {
        $on ??= self::today();

        return $on->subYearsNoOverflow(self::MINIMUM)->toDateString();
    }

    public static function isAdult(string $dateOfBirth, ?CarbonImmutable $on = null): bool
    {
        return $dateOfBirth <= self::latestAdultBirthDate($on);
    }

    /**
     * Validation rules for a date of birth field: a real date in YYYY-MM-DD (what an
     * <input type="date"> sends), after 1900, and 18 or over today in Malé.
     *
     * @return list<string>
     */
    public static function rules(): array
    {
        return ['required', 'date_format:Y-m-d', 'after:1900-01-01', 'before_or_equal:'.self::latestAdultBirthDate()];
    }

    /**
     * The messages for rules(), for a field named $field.
     *
     * @return array<string, string>
     */
    public static function messages(string $field = 'date_of_birth'): array
    {
        return [
            "{$field}.required" => 'Enter your date of birth.',
            "{$field}.date_format" => 'Enter your date of birth as a full date, like 12 March 1990.',
            "{$field}.after" => 'Enter your date of birth as a full date, like 12 March 1990.',
            "{$field}.before_or_equal" => self::UNDER_AGE,
        ];
    }

    /** "12 Mar 1990" for a page; null stays null. */
    public static function display(?string $dateOfBirth): ?string
    {
        return $dateOfBirth === null ? null : CarbonImmutable::parse($dateOfBirth)->format('j M Y');
    }
}
