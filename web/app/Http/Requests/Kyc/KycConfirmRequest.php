<?php

namespace App\Http\Requests\Kyc;

use App\Http\Requests\Kyc\Concerns\AuthorizesKycUpdate;
use App\Models\KycDocument;

/**
 * "Nothing has changed — confirm my details" (PB-62). An SME also uploads its bank statements
 * for the last 3 months, which an administrator checks before the review renews; everyone
 * else sends nothing.
 */
class KycConfirmRequest extends StoreKycDocumentRequest
{
    use AuthorizesKycUpdate;

    public function rules(): array
    {
        if (! $this->user()->borrowerProfile?->isSme()) {
            return [];
        }
        $extensions = implode(',', KycDocument::ALLOWED_EXTENSIONS);

        return [
            'file' => ['required', 'file', "mimes:{$extensions}", "extensions:{$extensions}", 'max:'.KycDocument::MAX_KILOBYTES],
        ];
    }

    public function messages(): array
    {
        return [
            ...parent::messages(),
            'file.required' => 'Upload your business bank statements for the last 3 months to confirm your details.',
        ];
    }
}
