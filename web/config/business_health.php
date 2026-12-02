<?php

/*
|--------------------------------------------------------------------------
| Business health check thresholds (PB-61)
|--------------------------------------------------------------------------
|
| The rule-based check shown next to the risk model's grade on SME requests
| (App\Services\BusinessHealthCheck). Every number here is a judgement, not a
| fitted value: there is no Maldivian SME repayment data to fit them on. They
| are kept in one file so they can be argued about, cited and changed without
| touching code, and every change shows up in review. See docs/decisions.md,
| 29 Nov 2026.
|
*/

return [

    // Monthly profit ÷ (the new monthly payment + existing monthly business commitments).
    // At least 1.25 passes: a 1.25x debt service coverage ratio is the common floor in
    // commercial lending (the source is cited in the report). 1.0 to under 1.25 is a warning
    // (profit covers the payments, with little to spare); under 1.0 is a flag. For a
    // Mudarabah the "payment" is the planned monthly capital return, and the check is called
    // capacity cover, because a Mudarabah business owes no fixed repayment.
    'repayment_cover' => [
        'pass' => 1.25,
        'warning' => 1.0,
    ],

    // Years the business has been trading (from the verified profile). At least 2 passes,
    // 1 to under 2 is a warning, under 1 is a flag.
    'years_trading' => [
        'pass' => 2,
        'warning' => 1,
    ],

    // Revenue for the last full year against the year before. A change within ±5% counts as
    // flat; flat or growing passes, falling by more than 5% is a warning. Never a flag: one
    // weaker year is a question for the administrator, not a verdict.
    'revenue_trend' => [
        'flat_band' => 0.05,
    ],

    // Existing monthly business commitments ÷ monthly profit. Up to 30% passes, over 30% to
    // 50% is a warning, over 50% is a flag. This overlaps the cover check above, which also
    // counts the commitments; it is kept because it isolates debt the business already
    // carries from the new request (noted in the report).
    'commitments_to_profit' => [
        'pass' => 0.30,
        'warning' => 0.50,
    ],

    // Documents an SME request should have: the two from the KYC slots (PB-53) and the bank
    // statements attached to the request. Any missing is a flag.
    'documents' => ['business_registration', 'financial_statement', 'bank_statement'],

    // How exposed a sector is to shocks outside the business's control (seasonality, weather,
    // fuel prices, tourist arrivals). Keys are BorrowerProfile::SECTORS; a sector not listed
    // counts as medium.
    'sector_bands' => [
        'agriculture' => 'higher',
        // PB-32: the three sectors added for the Shariah rules. Licensing, regulation and
        // (in the Maldives) dependence on resort trade make them exposed to outside shocks.
        'alcohol_tobacco' => 'higher',
        'construction' => 'higher',
        'conventional_finance' => 'higher',
        'education' => 'lower',
        'fisheries' => 'higher',
        'food_and_beverage' => 'medium',
        'gambling_adult_entertainment' => 'higher',
        'health' => 'lower',
        'manufacturing' => 'medium',
        'retail' => 'medium',
        'technology' => 'medium',
        'tourism' => 'higher',
        'transport' => 'medium',
        'other_services' => 'medium',
    ],

    // The sector never flags. It describes the industry, not the applicant, and tourism and
    // fisheries are most of the Maldivian SME economy: flagging them would mark down most
    // local businesses for where they work rather than how they are run. Lower and medium
    // pass; higher is a warning, so the administrator knows to look at seasonality.
    'sector_results' => [
        'lower' => 'pass',
        'medium' => 'pass',
        'higher' => 'warning',
    ],

];
