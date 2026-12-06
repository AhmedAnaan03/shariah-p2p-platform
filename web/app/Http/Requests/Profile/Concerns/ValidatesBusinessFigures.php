<?php

namespace App\Http\Requests\Profile\Concerns;

use App\Models\BorrowerProfile;

/**
 * An SME's business figures (PB-62; on the financing request form in PB-61): average monthly
 * profit (a loss is negative), revenue for the last two years, and monthly payments on the
 * business's financing outside this platform. Shared by the onboarding finance step and the
 * Update KYC business section. PB-67 adds the number of employees and whether the business is a
 * franchise, which the business-loan model scores.
 */
trait ValidatesBusinessFigures
{
    /**
     * Money arrives as typed digits from the MoneyInput; strip separators typed elsewhere.
     */
    protected function stripBusinessFigureSeparators(): void
    {
        foreach (BorrowerProfile::BUSINESS_AMOUNT_FIELDS as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => preg_replace('/[\s,]+/', '', $this->input($field))]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function businessFigureRules(): array
    {
        $max = BorrowerProfile::MAX_BUSINESS_AMOUNT;
        $money = fn (int $min) => ['required', 'numeric', 'decimal:0,2', "min:{$min}", "max:{$max}"];

        return [
            // A loss is a negative profit.
            'monthly_profit' => $money(-$max),
            'revenue_latest_year' => $money(0),
            'revenue_previous_year' => $money(0),
            'monthly_business_commitments' => $money(0),
            // PB-67: what the business-loan model needs besides the figures.
            'employees' => ['required', 'integer', 'min:0', 'max:'.BorrowerProfile::MAX_EMPLOYEES],
            'is_franchise' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function businessFigureMessages(): array
    {
        $messages = [
            'monthly_profit.required' => 'Enter your business’s average monthly profit. Enter a loss as a negative number.',
            'monthly_profit.numeric' => 'Enter the profit as a number, like 25000, or -5000 for a loss.',
            'monthly_profit.min' => 'That loss looks too large. Check it is in MVR, not laari.',
            'revenue_latest_year.required' => 'Enter your business’s revenue for the last full year.',
            'revenue_previous_year.required' => 'Enter your business’s revenue for the year before.',
            'monthly_business_commitments.required' => 'Enter what the business pays each month on financing outside this platform. Enter 0 if it has none.',
            'revenue_latest_year.min' => 'Revenue can’t be negative.',
            'revenue_previous_year.min' => 'Revenue can’t be negative.',
            'monthly_business_commitments.min' => 'The monthly commitments can’t be negative. Enter 0 if there are none.',
        ];
        $employees = 'Enter how many people the business employs, as a whole number from 0 to '.number_format(BorrowerProfile::MAX_EMPLOYEES).'. Enter 0 if you run it alone.';
        $messages += [
            'employees.required' => $employees,
            'employees.integer' => $employees,
            'employees.min' => $employees,
            'employees.max' => $employees,
            'is_franchise.required' => 'Choose whether the business is part of a franchise.',
            'is_franchise.boolean' => 'Choose whether the business is part of a franchise.',
        ];
        foreach (BorrowerProfile::BUSINESS_AMOUNT_FIELDS as $field) {
            $messages += [
                "{$field}.numeric" => 'Enter an amount in MVR as a number, like 25000.',
                "{$field}.decimal" => 'Enter the amount with at most 2 decimal places.',
                "{$field}.max" => 'That amount looks too large. Check it is in MVR, not laari.',
            ];
        }

        return $messages;
    }
}
