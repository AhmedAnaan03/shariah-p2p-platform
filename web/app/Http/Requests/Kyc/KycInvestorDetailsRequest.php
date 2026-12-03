<?php

namespace App\Http\Requests\Kyc;

use App\Http\Requests\Kyc\Concerns\AuthorizesKycUpdate;
use App\Http\Requests\Profile\InvestorProfileRequest;

/**
 * Update KYC, "Your details" for an investor (PB-62): phone and national ID number. The
 * Shariah-only preference the onboarding form also takes (PB-64) is not a KYC detail, so it is
 * left out here.
 */
class KycInvestorDetailsRequest extends InvestorProfileRequest
{
    use AuthorizesKycUpdate;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->personalRules();
    }
}
