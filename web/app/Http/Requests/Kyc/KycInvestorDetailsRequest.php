<?php

namespace App\Http\Requests\Kyc;

use App\Http\Requests\Kyc\Concerns\AuthorizesKycUpdate;
use App\Http\Requests\Profile\InvestorProfileRequest;

/**
 * Update KYC, "Your details" for an investor (PB-62): phone and national ID number.
 */
class KycInvestorDetailsRequest extends InvestorProfileRequest
{
    use AuthorizesKycUpdate;
}
