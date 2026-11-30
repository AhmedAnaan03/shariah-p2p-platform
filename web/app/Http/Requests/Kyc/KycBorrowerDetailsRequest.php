<?php

namespace App\Http\Requests\Kyc;

use App\Http\Requests\Kyc\Concerns\AuthorizesKycUpdate;
use App\Http\Requests\Profile\BorrowerProfileRequest;

/**
 * Update KYC, "Your details" for a borrower (PB-62): the onboarding rules, but the borrower
 * type stays as verified. Switching between individual and SME changes the documents, the
 * figures and the checks, so it isn't a detail update.
 */
class KycBorrowerDetailsRequest extends BorrowerProfileRequest
{
    use AuthorizesKycUpdate;

    protected function prepareForValidation(): void
    {
        $this->merge(['borrower_type' => $this->user()->borrowerProfile?->borrower_type]);
    }
}
