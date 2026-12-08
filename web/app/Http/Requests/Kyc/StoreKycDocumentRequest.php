<?php

namespace App\Http\Requests\Kyc;

use App\Http\Requests\Concerns\TakesStagedFiles;
use App\Support\DocumentSlots;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates a KYC document upload into one of the user's slots (PB-09, PB-10; slots PB-53).
 * PB-69 (hand-test fix): the file itself was checked when it was uploaded (StageUploadRequest,
 * the same rules); the slot sends the upload's id, which must be the user's own, made for
 * this slot.
 */
class StoreKycDocumentRequest extends FormRequest
{
    use TakesStagedFiles;

    public const TOO_LARGE = 'Files must be 5 MB or smaller.';

    public const WRONG_TYPE = 'Upload a PDF, JPG or PNG file.';

    /** PB-69: the credit report is read automatically, so it must be the PDF the MMA gives. */
    public const CREDIT_REPORT_PDF = 'Upload your credit report as the PDF from the MMA Credit Information System, not a photo.';

    /**
     * Only while the account is pending or rejected; once verified the documents are locked.
     */
    public function authorize(): bool
    {
        return $this->user()->canEditVerificationDetails();
    }

    protected function failedAuthorization(): void
    {
        throw new AuthorizationException('Your account has been verified, so your documents can no longer be changed.');
    }

    /**
     * The slots this form fills: in onboarding, the ones verification checks (ACCOUNTS-1: an
     * Individual's identity documents only; the salary slip comes with Apply for financing).
     *
     * @return list<string>
     */
    protected function slotTypes(): array
    {
        return DocumentSlots::verificationTypesFor($this->user());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Only one of the user's own slots (PB-53): an Individual can't upload a business
            // registration, and nobody can add a document that has no slot.
            'document_type' => ['required', 'string', Rule::in($this->slotTypes())],
            'upload' => $this->stagedFileRules((string) $this->input('document_type')),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'document_type.required' => 'Choose which document you are uploading.',
            'document_type.string' => 'Choose which document you are uploading.',
            'document_type.in' => 'Upload into one of the document slots shown. Other documents are not needed.',
            'upload.required' => 'Choose a file to upload.',
            'upload.string' => 'Choose a file to upload.',
        ];
    }
}
