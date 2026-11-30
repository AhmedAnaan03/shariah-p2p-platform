<?php

namespace App\Models;

use Database\Factories\RiskScoreFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One scoring of a financing request by the Flask risk service (PB-24, PB-25).
 *
 * A row is created as `pending` with the exact features to be sent, the moment the request is
 * submitted (or its features change before review). The queued ScoreCampaign job then fills it
 * in (`scored`) or, after its last try, marks it `failed`. Older rows are kept as history: the
 * latest row is the request's current state, and the latest `scored` row its current grade.
 */
#[Fillable([
    'input_features', 'probability_of_default', 'grade', 'flagged', 'top_factors', 'out_of_range',
    'model_version', 'error_message', 'scored_at',
])]
class RiskScore extends Model
{
    /** @use HasFactory<RiskScoreFactory> */
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_SCORED = 'scored';

    public const STATUS_FAILED = 'failed';

    public const GRADES = ['A', 'B', 'C', 'D', 'E'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => self::STATUS_PENDING,
        'attempts' => 0,
    ];

    protected function casts(): array
    {
        return [
            // JSON columns come back as PHP arrays.
            'input_features' => 'array',
            'top_factors' => 'array',
            'out_of_range' => 'array',
            'probability_of_default' => 'decimal:4',
            'flagged' => 'boolean',
            'attempts' => 'integer',
            'scored_at' => 'datetime',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function isScored(): bool
    {
        return $this->status === self::STATUS_SCORED;
    }
}
