<?php

namespace App\Http\Requests\Individual;

use App\Http\Requests\Kyc\Concerns\AuthorizesKycUpdate;
use App\Http\Requests\Kyc\StoreKycDocumentRequest;
use App\Http\Requests\Onboarding\FinancialProfileRequest;
use App\Models\KycDocument;

/**
 * "Apply for financing" (ACCOUNTS-1): a verified Individual's financial profile (PB-58) and their
 * salary slips for the last 3 months, which back up the declared income. Both go to an
 * administrator as one financing application; borrowing switches on when it is approved.
 *
 * PB-69: and their MMA credit report (required, a PDF), which is checked automatically against
 * the application.
 */
class FinancingApplicationRequest extends FinancialProfileRequest
{
    use AuthorizesKycUpdate;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $extensions = implode(',', KycDocument::ALLOWED_EXTENSIONS);

        return [
            ...$this->financeRules(),
            // The same checks as every KYC upload (StoreKycDocumentRequest).
            'salary_slip' => ['required', 'file', "mimes:{$extensions}", "extensions:{$extensions}", 'max:'.KycDocument::MAX_KILOBYTES],
            'credit_report' => StoreKycDocumentRequest::creditReportRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'salary_slip.required' => 'Upload your salary slips for the last 3 months.',
            'salary_slip.file' => 'Upload your salary slips for the last 3 months.',
            'salary_slip.uploaded' => 'The file could not be uploaded. '.StoreKycDocumentRequest::TOO_LARGE,
            'salary_slip.mimes' => StoreKycDocumentRequest::WRONG_TYPE,
            'salary_slip.extensions' => StoreKycDocumentRequest::WRONG_TYPE,
            'salary_slip.max' => StoreKycDocumentRequest::TOO_LARGE,
            'credit_report.required' => 'Upload your MMA credit report.',
            'credit_report.file' => 'Upload your MMA credit report.',
            'credit_report.uploaded' => 'The file could not be uploaded. '.StoreKycDocumentRequest::TOO_LARGE,
            'credit_report.mimes' => StoreKycDocumentRequest::CREDIT_REPORT_PDF,
            'credit_report.extensions' => StoreKycDocumentRequest::CREDIT_REPORT_PDF,
            'credit_report.max' => StoreKycDocumentRequest::TOO_LARGE,
        ];
    }
}
