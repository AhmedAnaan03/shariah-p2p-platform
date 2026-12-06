<?php

namespace App\Models;

use App\Models\Concerns\HasStructuredAddress;
use Database\Factories\BorrowerProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'borrower_type', 'phone', 'national_id_no', 'address_house', 'address_road', 'island_id', 'postcode',
    'business_name', 'business_registration_no', 'sector', 'years_operating',
    // The financial profile (PB-58).
    'monthly_income', 'monthly_debt_repayments', 'employment_years', 'housing',
    'open_credit_lines', 'late_payments_2y', 'public_records',
    // An SME's business figures (PB-62; on each request in PB-61).
    'monthly_profit', 'revenue_latest_year', 'revenue_previous_year', 'monthly_business_commitments',
    // What the business-loan model needs besides them (PB-67).
    'employees', 'is_franchise',
])]
// Kept out of arrays/JSON (and so out of React page props) unless a page asks for it.
#[Hidden(['national_id_no'])]
class BorrowerProfile extends Model
{
    /** @use HasFactory<BorrowerProfileFactory> */
    use HasFactory, HasStructuredAddress;

    public const TYPES = [
        'individual' => 'Individual',
        'sme' => 'Business (SME)',
    ];

    /**
     * The sectors an SME can choose (stored as the key). A fixed list rather than free text,
     * so the risk model (Sprint 3) gets clean categories instead of spelling variants.
     *
     * PB-32: alcohol_tobacco, conventional_finance and gambling_adult_entertainment are listed
     * so such a business can register and raise conventional financing; the Shariah rules
     * (ShariahRuleVersion) prohibit them from Murabahah and Mudarabah from version 1. An
     * administrator can prohibit or allow any sector here without a code change.
     */
    public const SECTORS = [
        'agriculture' => 'Agriculture',
        'alcohol_tobacco' => 'Alcohol and tobacco',
        'construction' => 'Construction',
        'conventional_finance' => 'Conventional banking and insurance',
        'education' => 'Education',
        'fisheries' => 'Fisheries',
        'food_and_beverage' => 'Food and beverage',
        'gambling_adult_entertainment' => 'Gambling and adult entertainment',
        'health' => 'Health',
        'manufacturing' => 'Manufacturing',
        'retail' => 'Retail and trade',
        'technology' => 'Technology',
        'tourism' => 'Tourism and hospitality',
        'transport' => 'Transport and logistics',
        'other_services' => 'Other services',
    ];

    /**
     * Fields that only apply to an SME. They are NULL for an individual.
     */
    public const BUSINESS_FIELDS = ['business_name', 'business_registration_no', 'sector', 'years_operating'];

    /**
     * The financial profile (PB-58): what the risk model needs, declared once in the onboarding
     * wizard's finance step, checked by an administrator, and copied into each financing
     * request when it is submitted (CampaignFinancials).
     */
    public const FINANCIAL_FIELDS = [
        'monthly_income', 'monthly_debt_repayments', 'employment_years', 'housing',
        'open_credit_lines', 'late_payments_2y', 'public_records',
    ];

    /**
     * An SME's business figures (PB-62): declared on the profile, checked by an administrator,
     * kept current through Update KYC, and snapshotted with the health check into each request
     * (CampaignBusinessDetails). NULL for an individual.
     *
     * PB-67 adds the number of employees and whether the business is a franchise, which the
     * business-loan model scores. They are declared, checked and snapshotted with the figures,
     * so an SME that registered before PB-67 is asked for them before its next request.
     */
    public const BUSINESS_FIGURE_FIELDS = [...self::BUSINESS_AMOUNT_FIELDS, 'employees', 'is_franchise'];

    /**
     * The business figures that are amounts in MVR.
     */
    public const BUSINESS_AMOUNT_FIELDS = ['monthly_profit', 'revenue_latest_year', 'revenue_previous_year', 'monthly_business_commitments'];

    /**
     * The most employees an SME can declare (PB-67). A sanity limit, not a rule: an SME in the
     * Maldives is far smaller, and anything above the business-loan model's training range
     * (125) is still scored, with an out-of-range flag for the administrator.
     */
    public const MAX_EMPLOYEES = 1000;

    /**
     * Upper limit that catches typing mistakes, not a real rule.
     */
    public const MAX_BUSINESS_AMOUNT = 1_000_000_000;

    /**
     * Whether an SME has declared every business figure. Always true for an individual, who
     * has none to declare.
     */
    public function hasBusinessFigures(): bool
    {
        if (! $this->isSme()) {
            return true;
        }
        foreach (self::BUSINESS_FIGURE_FIELDS as $field) {
            if ($this->{$field} === null) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function businessFigures(): array
    {
        return $this->only(self::BUSINESS_FIGURE_FIELDS);
    }

    public function hasFinancialProfile(): bool
    {
        foreach (self::FINANCIAL_FIELDS as $field) {
            if ($this->{$field} === null) {
                return false;
            }
        }

        return true;
    }

    /**
     * The financial profile as stored, for a request's snapshot.
     *
     * @return array<string, mixed>
     */
    public function financialProfile(): array
    {
        return $this->only(self::FINANCIAL_FIELDS);
    }

    public function isSme(): bool
    {
        return $this->borrower_type === 'sme';
    }

    protected function casts(): array
    {
        return [
            // Encrypted with APP_KEY on save, decrypted on read: the database only holds ciphertext.
            'national_id_no' => 'encrypted',
            'years_operating' => 'integer',
            'monthly_income' => 'decimal:2',
            'monthly_debt_repayments' => 'decimal:2',
            'employment_years' => 'integer',
            'open_credit_lines' => 'integer',
            'late_payments_2y' => 'integer',
            'public_records' => 'integer',
            'monthly_profit' => 'decimal:2',
            'revenue_latest_year' => 'decimal:2',
            'revenue_previous_year' => 'decimal:2',
            'monthly_business_commitments' => 'decimal:2',
            'employees' => 'integer',
            'is_franchise' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
