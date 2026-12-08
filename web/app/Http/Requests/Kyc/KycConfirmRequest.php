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

        // PB-69: the id of the bank statements uploaded from the slot (FileDropzone).
        return ['file' => $this->stagedFileRules(KycDocument::TYPE_BANK_STATEMENT)];
    }

    public function messages(): array
    {
        return [
            'file.required' => 'Upload your business bank statements for the last 3 months to confirm your details.',
            'file.string' => 'Upload your business bank statements for the last 3 months to confirm your details.',
        ];
    }
}
