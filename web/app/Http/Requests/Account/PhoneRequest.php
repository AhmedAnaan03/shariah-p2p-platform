<?php

namespace App\Http\Requests\Account;

use App\Http\Requests\Kyc\Concerns\AuthorizesKycUpdate;
use App\Http\Requests\Profile\Concerns\ValidatesPersonalDetails;
use Illuminate\Foundation\Http\FormRequest;

/**
 * PB-65: the phone number in Settings, Account. The same rule and format as onboarding and Update
 * KYC, and like Update KYC it is for verified accounts (before verification, account setup edits
 * the profile). It takes effect at once (KycFields::IMMEDIATE).
 */
class PhoneRequest extends FormRequest
{
    use AuthorizesKycUpdate, ValidatesPersonalDetails;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['phone' => $this->personalRules()['phone']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_intersect_key($this->personalMessages(), array_flip(['phone.required', 'phone.string', 'phone.regex']));
    }

    /** The validated number, stored the same way everywhere: "+960 7771234". */
    public function phone(): string
    {
        return self::formatPhone($this->validated('phone'));
    }
}
