<?php

namespace App\Http\Requests\Kyc;

use App\Http\Requests\Kyc\Concerns\AuthorizesKycUpdate;
use App\Http\Requests\Profile\BorrowerProfileRequest;

/**
 * Update KYC, "Your details" (PB-62): the onboarding rules for a verified account. ACCOUNTS-1:
 * for an Individual and an SME alike (the account type decides whether the business details
 * are asked for, and it can't be changed here).
 */
class KycBorrowerDetailsRequest extends BorrowerProfileRequest
{
    use AuthorizesKycUpdate;
}
