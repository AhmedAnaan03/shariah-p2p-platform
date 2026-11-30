<?php

namespace App\Http\Requests\Kyc\Concerns;

use Illuminate\Auth\Access\AuthorizationException;

/**
 * Update KYC (PB-62) is for verified accounts only. Before verification the onboarding wizard
 * edits the profile directly; a suspended account can't change anything.
 */
trait AuthorizesKycUpdate
{
    public function authorize(): bool
    {
        return $this->user()->status === 'verified';
    }

    protected function failedAuthorization(): void
    {
        throw new AuthorizationException($this->user()->status === 'suspended'
            ? 'Your account is suspended, so your details can’t be changed.'
            : 'Update KYC opens once your account is verified. Until then, change your details in account setup.');
    }
}
