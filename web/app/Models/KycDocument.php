<?php

namespace App\Models;

use Database\Factories\KycDocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

// Review fields (status, reviewed_by, reviewed_at, rejection_reason) are set by admin code,
// not mass-assigned from an upload form. storage_path is only ever set by KycDocumentStore,
// and so is campaign_id (set for a credit report attached to a financing request, PB-14).
// replaced_at is set by KycDocumentStore when a newer upload takes the document's slot (PB-53);
// the slots each user fills are in App\Support\DocumentSlots.
#[Fillable(['document_type', 'original_name', 'storage_path', 'mime_type', 'size_bytes'])]
// The path on the private disk never leaves the server: React gets the controller URL instead.
#[Hidden(['storage_path'])]
class KycDocument extends Model
{
    /** @use HasFactory<KycDocumentFactory> */
    use HasFactory;

    /**
     * The MMA Credit Information System report (PB-14). PB-69 made it a required slot on the
     * borrower's profile (campaign_id NULL), checked automatically when uploaded and reused by
     * each financing request (campaigns.credit_report_document_id). Reports attached to requests
     * before PB-69 keep their campaign_id and stay viewable.
     */
    public const TYPE_CREDIT_REPORT = 'credit_report';

    /**
     * The optional supporting document of a Mudarabah business report (PB-29). Like a credit
     * report it belongs to a campaign (the same CHECK), and only the business and administrators
     * can open it.
     */
    public const TYPE_BUSINESS_REPORT = 'business_report';

    /**
     * An SME's business bank statements. PB-61 attached 6 months of them to each financing
     * request (those stay with their requests); since PB-62 the SME keeps the last 3 months on
     * its profile (campaign_id NULL), renewed at each quarterly review.
     */
    public const TYPE_BANK_STATEMENT = 'bank_statement';

    /**
     * Plain-language names for the document_type enum. ('other' exists in the schema but is
     * not offered yet.)
     */
    /** PB-58: an Individual's salary slips, given with Apply for financing since ACCOUNTS-1. */
    public const TYPE_SALARY_SLIP = 'salary_slip';

    public const TYPE_LABELS = [
        'national_id' => 'National ID card',
        'business_registration' => 'Business registration certificate',
        'financial_statement' => 'Financial statement',
        'proof_of_address' => 'Proof of address',
        'other' => 'Other document',
        self::TYPE_CREDIT_REPORT => 'MMA credit report',
        'salary_slip' => 'Salary slip',
        self::TYPE_BUSINESS_REPORT => 'Business report document',
        self::TYPE_BANK_STATEMENT => 'Business bank statements',
    ];

    /**
     * Upload limits. The size is in kilobytes because that is what Laravel's `max` rule uses
     * for files: 5120 KB = 5 MB. PHP's own limits (upload_max_filesize, post_max_size) must be
     * higher than this, see web/README.md.
     */
    public const MAX_KILOBYTES = 5120;

    public const ALLOWED_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'pending',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'reviewed_at' => 'datetime',
            'replaced_at' => 'datetime',
        ];
    }

    /**
     * Whether this document still counts towards verification: waiting for review or approved.
     * A rejected document has to be replaced by a new upload in the same slot.
     */
    public function counts(): bool
    {
        return $this->status !== 'rejected';
    }

    /**
     * What a page needs to list this document. The URL points at KycDocumentController@show,
     * which checks the policy; there is no direct link to the file.
     *
     * @return array<string, mixed>
     */
    public function toListItem(): array
    {
        return [
            'id' => $this->id,
            'document_type' => $this->document_type,
            'type_label' => self::TYPE_LABELS[$this->document_type],
            'original_name' => $this->original_name,
            'size_bytes' => $this->size_bytes,
            // PB-69: "PDF", "JPG" or "PNG", from the type detected at upload.
            'file_type' => StagedUpload::typeLabel($this->mime_type),
            'status' => $this->status,
            'rejection_reason' => $this->rejection_reason,
            'uploaded_at' => $this->created_at?->toIso8601String(),
            'url' => route('documents.show', $this),
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * PB-69 (hand-test fix): a document its owner may still delete, because it was never
     * submitted. A profile document (no request, no KYC update) uploaded during account setup,
     * after the account was last sent for verification and not yet reviewed. Once the account is
     * sent, it is part of what the administrator checks; from then on it only changes through
     * Update KYC. A new file waiting in a KYC update is withdrawn by KycUpdateService instead.
     */
    public function isDraft(): bool
    {
        if ($this->campaign_id !== null || $this->kyc_update_id !== null || $this->status !== 'pending' || $this->replaced_at !== null) {
            return false;
        }
        $owner = $this->user;
        if (! $owner->canEditVerificationDetails()) {
            return false;
        }
        $sent = $owner->verification_submitted_at;

        return $sent === null || $this->created_at->greaterThan($sent);
    }

    /**
     * The financing request a credit report belongs to; null for identity documents.
     */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /**
     * PB-62: the KYC update this document was uploaded with, while it waits for approval.
     */
    public function kycUpdate(): BelongsTo
    {
        return $this->belongsTo(KycUpdate::class);
    }

    /**
     * PB-69: what was read from a credit report and the checks on it (credit reports only).
     */
    public function creditReportCheck(): HasOne
    {
        return $this->hasOne(CreditReportCheck::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
