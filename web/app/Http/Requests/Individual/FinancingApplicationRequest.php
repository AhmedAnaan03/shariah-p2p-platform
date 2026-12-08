<?php

namespace App\Http\Requests\Individual;

use App\Http\Requests\Concerns\TakesStagedFiles;
use App\Http\Requests\Kyc\Concerns\AuthorizesKycUpdate;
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
    use TakesStagedFiles;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->financeRules(),
            // PB-69: the ids of the files uploaded from their slots (FileDropzone), checked
            // there with the same rules as every KYC upload; a credit report a PDF only.
            'salary_slip' => $this->stagedFileRules(KycDocument::TYPE_SALARY_SLIP),
            'credit_report' => $this->stagedFileRules(KycDocument::TYPE_CREDIT_REPORT),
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
            'salary_slip.string' => 'Upload your salary slips for the last 3 months.',
            'credit_report.required' => 'Upload your MMA credit report.',
            'credit_report.string' => 'Upload your MMA credit report.',
        ];
    }
}
