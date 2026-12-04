<?php

namespace App\Http\Requests\Individual;

use App\Http\Requests\Kyc\Concerns\AuthorizesKycUpdate;
use Illuminate\Foundation\Http\FormRequest;

/**
 * "Start investing" (ACCOUNTS-1): the Individual ticks one box to accept the risk acknowledgement
 * (PB-10) and chooses whether to see only Shariah contracts (PB-31). Only a verified account can
 * start (the same rule as Update KYC: AuthorizesKycUpdate).
 */
class StartInvestingRequest extends FormRequest
{
    use AuthorizesKycUpdate;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // 'accepted' passes only for yes / on / 1 / true: an unticked or missing box fails.
        return [
            'accepted' => ['accepted'],
            'shariah_only' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'accepted.accepted' => 'Tick the box to confirm you have read and understood the risks.',
            'shariah_only.boolean' => 'Shariah-only can only be on or off.',
        ];
    }
}
