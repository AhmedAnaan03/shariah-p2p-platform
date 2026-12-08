<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * PB-69: what was read from one uploaded credit report, and the automatic checks on it
 * (App\Services\CreditReportChecker). Only the whitelisted fields are kept; name, date of birth
 * and national ID are encrypted. Nothing here approves anything: the status only tells the
 * administrator whether every check passed ("No manual review needed") or not ("Manual review
 * needed").
 *
 * Every column is set by the checker, never from a request, so nothing is mass-assignable.
 */
class CreditReportCheck extends Model
{
    public const STATUS_CHECKING = 'checking';

    public const STATUS_CLEAR = 'clear';

    public const STATUS_REVIEW = 'review';

    public const LABELS = [
        self::STATUS_CHECKING => 'Checking',
        self::STATUS_CLEAR => 'No manual review needed',
        self::STATUS_REVIEW => 'Manual review needed',
    ];

    /** The risk service didn't answer after the last try (the report itself may be fine). */
    public const UNAVAILABLE = 'unavailable';

    protected $guarded = ['*'];

    protected $hidden = ['name', 'date_of_birth', 'national_id'];

    protected function casts(): array
    {
        return [
            'generated_on' => 'date:Y-m-d',
            'name' => 'encrypted',
            'date_of_birth' => 'encrypted',
            'national_id' => 'encrypted',
            'overview' => 'array',
            'open_accounts' => 'array',
            'closed_accounts' => 'array',
            'checks' => 'encrypted:array',
            'checked_at' => 'datetime',
            'attempts' => 'integer',
            'suits' => 'integer',
            'dishonours' => 'integer',
            'inquiries' => 'integer',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(KycDocument::class, 'kyc_document_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return self::LABELS[$this->status];
    }

    /** @return list<array<string, mixed>> the checks that failed */
    public function failures(): array
    {
        return array_values(array_filter($this->checks ?? [], fn (array $check) => ! $check['passed']));
    }
}
