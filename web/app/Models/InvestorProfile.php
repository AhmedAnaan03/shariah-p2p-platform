<?php

namespace App\Models;

use Database\Factories\InvestorProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ACCOUNTS-1: the investing side of an Individual's account, created by "Start investing": the
 * Shariah-only preference (PB-31) and when the risk acknowledgement was accepted (PB-10).
 *
 * The identity columns from before account types (phone, national ID, address) are still in the
 * table, nullable and no longer read: an Individual's identity lives on the borrower profile
 * (User::identityProfile()). The cast and Hidden stay so nothing could ever store or show an ID
 * number in plain text.
 */
#[Fillable(['shariah_only'])]
#[Hidden(['national_id_no'])]
class InvestorProfile extends Model
{
    /** @use HasFactory<InvestorProfileFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'shariah_only' => false,
    ];

    protected function casts(): array
    {
        return [
            'national_id_no' => 'encrypted',
            'risk_acknowledged_at' => 'datetime',
            'shariah_only' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
