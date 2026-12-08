<?php

namespace App\Models;

use App\Models\Concerns\HasReference;
use Database\Factories\KycUpdateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A verified user's proposed change to their KYC details (PB-62), waiting for an administrator.
 *
 * The profile and the documents in force only change when the update is approved
 * (App\Services\KycUpdateService), so a pending change is never used for scoring, the health
 * check or anything else. A rejected update leaves everything as it was.
 *
 * `proposed_changes` maps each changed field to `{old, new}`, encrypted at rest because it can hold the
 * national ID number. `document_ids` lists what was uploaded with it. Status and the review
 * fields are set by the service, never mass-assigned.
 */
#[Fillable(['kind'])]
class KycUpdate extends Model
{
    use HasReference;

    /** PB-68: e.g. KYC-7K2Q9D. */
    public const REFERENCE_PREFIX = 'KYC';

    /** @use HasFactory<KycUpdateFactory> */
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const KIND_UPDATE = 'update';

    /** An SME's quarterly "nothing has changed", which still brings new bank statements. */
    public const KIND_CONFIRMATION = 'confirmation';

    /**
     * ACCOUNTS-1: an Individual's financing application, their finances and salary slips.
     * Approving it switches borrowing on.
     */
    public const KIND_FINANCING = 'financing';

    public const KIND_LABELS = [
        self::KIND_UPDATE => 'Changed details',
        self::KIND_CONFIRMATION => 'Quarterly confirmation',
        self::KIND_FINANCING => 'Financing application',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'kind' => self::KIND_UPDATE,
        'status' => self::STATUS_PENDING,
    ];

    protected function casts(): array
    {
        return [
            // Not `changes`: Eloquent models already have a $changes property.
            'proposed_changes' => 'encrypted:array',
            'document_ids' => 'array',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /**
     * @return array<string, array{old: mixed, new: mixed}>
     */
    public function changeList(): array
    {
        return $this->proposed_changes ?? [];
    }

    /**
     * @return list<int>
     */
    public function documentIds(): array
    {
        return $this->document_ids ?? [];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** PB-69: the credit report sent with this update or financing application, while it waits. */
    public function creditReport(): HasOne
    {
        return $this->hasOne(KycDocument::class)
            ->where('document_type', KycDocument::TYPE_CREDIT_REPORT)
            ->whereNull('replaced_at');
    }
}
