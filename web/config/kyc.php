<?php

/*
| PB-62: the periodic KYC review. Risk-based periods (docs/decisions.md, 30 Nov 2026):
|
| - Borrowers and SMEs: 90 days. Their income, commitments and business figures drive a credit
|   decision and change quickly, so they are rechecked every quarter. An SME also uploads its
|   bank statements for the last 3 months at each quarterly review.
| - Investors: 365 days. Their identity and address change slowly, and an out-of-date investor
|   record puts nobody else's money at risk.
|
| A review is due `review_days` after the last verified update or confirmation, and the
| reminders start `due_soon_days` before that. An overdue account can't start new financing
| requests or new investments; nothing it already has is ever blocked.
*/
return [
    'review_days' => [
        'borrower' => (int) env('KYC_REVIEW_DAYS_BORROWER', 90),
        'investor' => (int) env('KYC_REVIEW_DAYS_INVESTOR', 365),
    ],

    'due_soon_days' => (int) env('KYC_DUE_SOON_DAYS', 14),

    // An SME's bank statements count for the health check while they are this recent: one
    // quarterly review period. Older statements show as missing until new ones are approved.
    'bank_statement_max_age_days' => (int) env('KYC_BANK_STATEMENT_MAX_AGE_DAYS', 90),
];
