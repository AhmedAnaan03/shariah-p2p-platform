<?php

namespace App\Http\Requests\Kyc;

use App\Http\Requests\Kyc\Concerns\AuthorizesKycUpdate;
use App\Http\Requests\Onboarding\FinancialProfileRequest;

/**
 * Update KYC, "Your finances" (PB-62): the financial profile alone. An SME's business figures
 * are their own section (KycBusinessRequest).
 */
class KycFinancesRequest extends FinancialProfileRequest
{
    use AuthorizesKycUpdate;

    public function rules(): array
    {
        return $this->financeRules();
    }
}
