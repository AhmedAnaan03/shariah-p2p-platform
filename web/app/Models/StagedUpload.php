<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * PB-69 (hand-test fix): a file uploaded from a form that hasn't been submitted yet. Its owner
 * can view it and remove it; submitting the form makes it a KycDocument (StagedUploads::claim);
 * after 24 hours unsubmitted it is deleted (uploads:prune). The file is encrypted on the kyc disk
 * like every document.
 *
 * @property string $id
 * @property int $user_id
 * @property string $purpose
 * @property string $original_name
 * @property string $storage_path
 * @property string $mime_type
 * @property int $size_bytes
 */
#[Hidden(['storage_path'])]
class StagedUpload extends Model
{
    use HasUlids;

    /** How long an unsubmitted upload is kept. */
    public const KEEP_HOURS = 24;

    protected $fillable = ['purpose', 'original_name', 'storage_path', 'mime_type', 'size_bytes'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * What the upload component shows: the same shape as an uploaded document's file.
     *
     * @return array<string, mixed>
     */
    public function toFile(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->original_name,
            'size' => $this->size_bytes,
            'type' => self::typeLabel($this->mime_type),
            'url' => route('uploads.show', $this),
        ];
    }

    /** "PDF", "JPG" or "PNG", from the type the server detected. */
    public static function typeLabel(string $mime): string
    {
        return match ($mime) {
            'application/pdf' => 'PDF',
            'image/jpeg' => 'JPG',
            'image/png' => 'PNG',
            default => strtoupper(explode('/', $mime)[1] ?? 'File'),
        };
    }
}
