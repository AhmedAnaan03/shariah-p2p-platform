<?php

namespace App\Support;

use App\Models\BorrowerProfile;
use App\Models\CampaignFinancials;
use App\Models\InvestorProfile;
use App\Models\Island;
use App\Models\Role;
use App\Models\User;

/**
 * The fields a verified user can change in Update KYC (PB-62), by section, with a plain label
 * and a readable value for each. One place, so the Update KYC page, the KYC update service and
 * the administrator's "verified now / proposed" table always agree.
 *
 *   details   phone, national ID number, and for an SME its business name, registration
 *             number, sector and years operating
 *   address   house, road, island, postcode
 *   finances  the financial profile (borrowers)
 *   business  the business figures (SMEs)
 *
 * Phone is the only field that changes at once: it is how the platform reaches the user, not
 * part of their identity, address or finances (approved with the plan, 30 Nov 2026). Every
 * other change waits for an administrator.
 */
final class KycFields
{
    public const DETAILS = 'details';

    public const ADDRESS = 'address';

    public const FINANCES = 'finances';

    public const BUSINESS = 'business';

    /** Changed at once, without review. */
    public const IMMEDIATE = ['phone'];

    private const LABELS = [
        'phone' => 'Phone',
        'national_id_no' => 'National ID card number',
        'business_name' => 'Business name',
        'business_registration_no' => 'Business registration number',
        'sector' => 'Sector',
        'years_operating' => 'Years operating',
        'address_house' => 'House or building name',
        'address_road' => 'Road (magu)',
        'island_id' => 'Island',
        'postcode' => 'Postcode',
        'monthly_income' => 'Monthly income before tax',
        'monthly_debt_repayments' => 'Monthly repayments outside this platform',
        'employment_years' => 'Time in current job or business',
        'housing' => 'Housing',
        'open_credit_lines' => 'Open loans, financing facilities and credit cards',
        'late_payments_2y' => 'Repayments 30 or more days late in the past 2 years',
        'public_records' => 'Court judgments, bankruptcies or debts written off',
        'monthly_profit' => 'Average monthly profit',
        'revenue_latest_year' => 'Revenue, last full year',
        'revenue_previous_year' => 'Revenue, the year before',
        'monthly_business_commitments' => 'Monthly business financing outside this platform',
    ];

    private const MONEY = ['monthly_income', 'monthly_debt_repayments', 'monthly_profit', 'revenue_latest_year', 'revenue_previous_year', 'monthly_business_commitments'];

    private const WHOLE = ['years_operating', 'employment_years', 'open_credit_lines', 'late_payments_2y', 'public_records', 'island_id'];

    /**
     * Each section's fields for this user.
     *
     * @return array<string, list<string>>
     */
    public static function sections(User $user): array
    {
        if ($user->hasRole(Role::INVESTOR)) {
            return [
                self::DETAILS => ['phone', 'national_id_no'],
                self::ADDRESS => ['address_house', 'address_road', 'island_id', 'postcode'],
            ];
        }

        $sme = (bool) $user->borrowerProfile?->isSme();

        return [
            self::DETAILS => ['phone', 'national_id_no', ...($sme ? BorrowerProfile::BUSINESS_FIELDS : [])],
            self::ADDRESS => ['address_house', 'address_road', 'island_id', 'postcode'],
            self::FINANCES => BorrowerProfile::FINANCIAL_FIELDS,
            ...($sme ? [self::BUSINESS => BorrowerProfile::BUSINESS_FIGURE_FIELDS] : []),
        ];
    }

    /**
     * @return list<string>
     */
    public static function all(User $user): array
    {
        return array_merge(...array_values(self::sections($user)));
    }

    public static function profile(User $user): BorrowerProfile|InvestorProfile|null
    {
        return $user->hasRole(Role::INVESTOR) ? $user->investorProfile : $user->borrowerProfile;
    }

    public static function label(string $field): string
    {
        return self::LABELS[$field] ?? $field;
    }

    /**
     * The value in a comparable form: money as "12500.00", whole numbers as int, text trimmed,
     * nothing as null. Two values are the same change only if these are identical.
     */
    public static function normalise(string $field, mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (in_array($field, self::MONEY, true)) {
            return number_format((float) $value, 2, '.', '');
        }
        if (in_array($field, self::WHOLE, true)) {
            return (int) $value;
        }

        return trim((string) $value);
    }

    /**
     * The field's value as a person reads it: "MVR 12,500.00", "Rent", "Fuvahmulah, Gnaviyani".
     */
    public static function display(string $field, mixed $value): string
    {
        if ($value === null || $value === '') {
            return 'Not given';
        }

        return match (true) {
            in_array($field, self::MONEY, true) => 'MVR '.number_format((float) $value, 2),
            $field === 'housing' => CampaignFinancials::HOUSING[$value] ?? (string) $value,
            $field === 'employment_years' => CampaignFinancials::employmentLabel((int) $value),
            $field === 'sector' => BorrowerProfile::SECTORS[$value] ?? (string) $value,
            $field === 'years_operating' => ((int) $value === 1 ? '1 year' : ((int) $value).' years'),
            $field === 'island_id' => self::islandName((int) $value),
            default => (string) $value,
        };
    }

    public static function isMono(string $field): bool
    {
        return in_array($field, [...self::MONEY, 'phone', 'national_id_no', 'business_registration_no', 'postcode', 'open_credit_lines', 'late_payments_2y', 'public_records'], true);
    }

    /**
     * A section's verified values for the page, label and readable value.
     *
     * @return list<array{field: string, label: string, value: string, mono: bool}>
     */
    public static function rows(User $user, string $section): array
    {
        $profile = self::profile($user)?->makeVisible('national_id_no');

        return array_map(fn (string $field) => [
            'field' => $field,
            'label' => self::label($field),
            'value' => self::display($field, $profile?->{$field}),
            'mono' => self::isMono($field),
        ], self::sections($user)[$section] ?? []);
    }

    private static function islandName(int $id): string
    {
        $island = Island::with('atoll')->find($id);

        return $island ? "{$island->name}, {$island->atoll->name}" : (string) $id;
    }
}
