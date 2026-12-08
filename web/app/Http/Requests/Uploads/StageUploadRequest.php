<?php

namespace App\Http\Requests\Uploads;

use App\Http\Requests\Kyc\StoreKycDocumentRequest;
use App\Models\KycDocument;
use App\Models\StagedUpload;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * PB-69 (hand-test fix): one file from an upload slot, sent the moment it is chosen. The same
 * checks as every document upload (StoreKycDocumentRequest): the file's real type read from its
 * content, the name's extension, 5 MB at most, and a PDF only for a credit report. Which forms
 * may use it is decided when a form is sent (StagedFile); here it is only the user's own file.
 */
class StageUploadRequest extends FormRequest
{
    /** Files waiting at once per user: far more than any form has slots. */
    public const MAX_WAITING = 20;

    public const TOO_MANY = 'You have too many files waiting. Send or leave the forms you started, then try again.';

    /** The slots a file can be uploaded for: every document type but "other". */
    public static function purposes(): array
    {
        return array_values(array_diff(array_keys(KycDocument::TYPE_LABELS), ['other']));
    }

    public static function pdfOnly(?string $purpose): bool
    {
        return $purpose === KycDocument::TYPE_CREDIT_REPORT;
    }

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $extensions = self::pdfOnly($this->input('purpose')) ? 'pdf' : implode(',', KycDocument::ALLOWED_EXTENSIONS);

        return [
            'purpose' => ['required', 'string', Rule::in(self::purposes())],
            'file' => ['required', 'file', "mimes:{$extensions}", "extensions:{$extensions}", 'max:'.KycDocument::MAX_KILOBYTES],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if (StagedUpload::where('user_id', $this->user()->id)->count() >= self::MAX_WAITING) {
                    $validator->errors()->add('file', self::TOO_MANY);
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $wrongType = self::pdfOnly($this->input('purpose')) ? StoreKycDocumentRequest::CREDIT_REPORT_PDF : StoreKycDocumentRequest::WRONG_TYPE;

        return [
            'purpose.*' => 'Upload into one of the document slots shown.',
            'file.required' => 'Choose a file to upload.',
            'file.file' => 'Choose a file to upload.',
            'file.uploaded' => 'The file could not be uploaded. '.StoreKycDocumentRequest::TOO_LARGE,
            'file.mimes' => $wrongType,
            'file.extensions' => $wrongType,
            'file.max' => StoreKycDocumentRequest::TOO_LARGE,
        ];
    }
}
