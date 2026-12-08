<?php

namespace App\Http\Requests\Concerns;

use App\Models\StagedUpload;
use App\Rules\StagedFile;
use Illuminate\Validation\ValidationException;

/**
 * PB-69 (hand-test fix): a form whose upload slots send the ids of files already uploaded
 * (FileDropzone), rather than the files. A required slot is still required here, whatever the
 * page did: an empty or unknown id is refused.
 */
trait TakesStagedFiles
{
    /** @return list<mixed> */
    protected function stagedFileRules(string $purpose, bool $required = true): array
    {
        return [$required ? 'required' : 'nullable', 'string', new StagedFile($this->user()?->id, $purpose)];
    }

    /** The upload in this field; refused if it went since validation (removed in another tab). */
    public function stagedFile(string $field, string $purpose): StagedUpload
    {
        return StagedFile::find($this->user()->id, $this->input($field), $purpose)
            ?? throw ValidationException::withMessages([$field => StagedFile::GONE]);
    }
}
