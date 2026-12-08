<?php

namespace App\Rules;

use App\Models\StagedUpload;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * PB-69 (hand-test fix): a form field holding the id of a file uploaded from its slot. It must be
 * the signed-in user's own upload, made for this slot (its purpose): an upload for another slot,
 * another user's, or one that was removed or has expired is refused, and the slot is empty again.
 *
 *   'salary_slip' => ['required', 'string', new StagedFile($user, KycDocument::TYPE_SALARY_SLIP)]
 *
 * The form then turns it into a document with StagedFile::find(), inside its own transaction.
 */
class StagedFile implements ValidationRule
{
    public const GONE = 'This file is no longer uploaded. Choose it again.';

    public function __construct(private readonly ?int $userId, private readonly string $purpose) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || self::find($this->userId, $value, $this->purpose) === null) {
            $fail(self::GONE);
        }
    }

    /** The user's upload with this id, made for this slot; null if there is none. */
    public static function find(?int $userId, ?string $id, string $purpose): ?StagedUpload
    {
        if ($userId === null || $id === null || ! preg_match('/^[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}$/', $id)) {
            return null;
        }

        return StagedUpload::whereKey($id)->where('user_id', $userId)->where('purpose', $purpose)->first();
    }
}
