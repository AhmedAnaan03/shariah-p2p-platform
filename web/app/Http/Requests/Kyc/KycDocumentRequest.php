<?php

namespace App\Http\Requests\Kyc;

use App\Http\Requests\Kyc\Concerns\AuthorizesKycUpdate;

/**
 * Update KYC, a new document for one of the user's slots (PB-62): the onboarding upload rules
 * for a verified account. The document waits with the KYC update; the verified one stays
 * current until an administrator approves it.
 */
class KycDocumentRequest extends StoreKycDocumentRequest
{
    use AuthorizesKycUpdate;
}
