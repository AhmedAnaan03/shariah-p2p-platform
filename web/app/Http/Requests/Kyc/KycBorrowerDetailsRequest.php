<?php

namespace App\Http\Requests\Kyc;

use App\Http\Requests\Kyc\Concerns\AuthorizesKycUpdate;
use App\Http\Requests\Profile\BorrowerProfileRequest;
use App\Support\Age;

/**
 * Update KYC, "Your details" (PB-62): the onboarding rules for a verified account. ACCOUNTS-1:
 * for an Individual and an SME alike (the account type decides whether the business details
 * are asked for, and it can't be changed here).
 *
 * PB-69: date of birth is corrected here and nowhere else (it is set at registration), and a
 * change is checked for 18+ again. Like every change but the phone, it waits for an
 * administrator, whose before-and-after table shows it.
 */
class KycBorrowerDetailsRequest extends BorrowerProfileRequest
{
    use AuthorizesKycUpdate;

    public function rules(): array
    {
        // 'sometimes': the form always sends it; a request without it leaves it unchanged.
        return [...parent::rules(), 'date_of_birth' => ['sometimes', ...Age::rules()]];
    }

    public function messages(): array
    {
        return [...parent::messages(), ...Age::messages()];
    }
}
