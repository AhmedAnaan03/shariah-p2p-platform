<?php

namespace App\Http\Requests\Kyc;

use App\Http\Requests\Kyc\Concerns\AuthorizesKycUpdate;
use App\Http\Requests\Onboarding\AddressRequest;

/**
 * Update KYC, the address (PB-62): the onboarding rules for a verified account.
 */
class KycAddressRequest extends AddressRequest
{
    use AuthorizesKycUpdate;
}
