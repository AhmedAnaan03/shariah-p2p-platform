<?php

namespace App\Models;

use Database\Factories\CampaignBusinessDetailsFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What an SME declares about its business on one financing request (PB-61), for the rule-based
 * business health check. The risk model assesses the owner, not the business (its AUC within
 * business loans is 0.58), so these figures are checked by plain rules instead
 * (App\Services\BusinessHealthCheck) and shown next to the model's grade, never mixed into it.
 *
 * `years_trading` and `sector` are snapshots of the verified profile's years_operating and
 * sector, copied when the request is submitted, like CampaignFinancials (PB-58).
 */
#[Fillable([
    'monthly_profit', 'revenue_latest_year', 'revenue_previous_year', 'monthly_business_commitments',
    'years_trading', 'sector',
])]
class CampaignBusinessDetails extends Model
{
    /** @use HasFactory<CampaignBusinessDetailsFactory> */
    use HasFactory;

    protected $table = 'campaign_business_details';

    /**
     * Upper limit that catches typing mistakes, not a real rule.
     */
    public const MAX_AMOUNT = 1_000_000_000;

    /**
     * Fields the borrower enters on the request form; the other two come from the profile.
     */
    public const FORM_FIELDS = ['monthly_profit', 'revenue_latest_year', 'revenue_previous_year', 'monthly_business_commitments'];

    protected function casts(): array
    {
        return [
            'monthly_profit' => 'decimal:2',
            'revenue_latest_year' => 'decimal:2',
            'revenue_previous_year' => 'decimal:2',
            'monthly_business_commitments' => 'decimal:2',
            'years_trading' => 'integer',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }
}
