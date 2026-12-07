<?php

namespace App\Http\Requests\Kyc;

use App\Models\KycDocument;
use App\Support\DocumentSlots;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates a KYC document upload into one of the user's slots (PB-09, PB-10; slots PB-53).
 */
class StoreKycDocumentRequest extends FormRequest
{
    public const TOO_LARGE = 'Files must be 5 MB or smaller.';

    public const WRONG_TYPE = 'Upload a PDF, JPG or PNG file.';

    /** PB-69: the credit report is read automatically, so it must be the PDF the MMA gives. */
    public const CREDIT_REPORT_PDF = 'Upload your credit report as the PDF from the MMA Credit Information System, not a photo.';

    /**
     * PB-69: the file rules for a credit report: a PDF only, 5 MB at most.
     *
     * @return list<string>
     */
    public static function creditReportRules(): array
    {
        return ['required', 'file', 'mimes:pdf', 'extensions:pdf', 'max:'.KycDocument::MAX_KILOBYTES];
    }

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
        $extensions = implode(',', KycDocument::ALLOWED_EXTENSIONS);
        // PB-69: a credit report must be a PDF (it is read automatically).
        if ($this->input('document_type') === KycDocument::TYPE_CREDIT_REPORT) {
            $extensions = 'pdf';
        }

        return [
            // Only one of the user's own slots (PB-53): an Individual can't upload a business
            // registration, and nobody can add a document that has no slot.
            'document_type' => ['required', 'string', Rule::in($this->slotTypes())],
            'file' => [
                'required',
                'file',
                // mimes: reads the file's content to work out its real type, so a .php or
                // .html file renamed to .pdf fails. extensions: the name must match too.
                "mimes:{$extensions}",
                "extensions:{$extensions}",
                // In kilobytes: 5120 KB = 5 MB.
                'max:'.KycDocument::MAX_KILOBYTES,
            ],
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
            'file.required' => 'Choose a file to upload.',
            'file.file' => 'Choose a file to upload.',
            // PHP refused the file before Laravel saw it; by far the commonest cause is that
            // it was larger than upload_max_filesize.
            'file.uploaded' => 'The file could not be uploaded. '.self::TOO_LARGE,
            'file.mimes' => $this->input('document_type') === KycDocument::TYPE_CREDIT_REPORT ? self::CREDIT_REPORT_PDF : self::WRONG_TYPE,
            'file.extensions' => $this->input('document_type') === KycDocument::TYPE_CREDIT_REPORT ? self::CREDIT_REPORT_PDF : self::WRONG_TYPE,
            'file.max' => self::TOO_LARGE,
        ];
    }
}
