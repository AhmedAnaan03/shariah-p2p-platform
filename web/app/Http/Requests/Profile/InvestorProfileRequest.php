<?php

namespace App\Http\Requests\Profile;

use App\Http\Requests\Profile\Concerns\ValidatesPersonalDetails;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the investor profile form (PB-10): the same personal details as a borrower, plus
 * the Shariah-only preference (PB-31's investor_profiles.shariah_only). The onboarding step shows
 * it as a checkbox since PB-64, pre-ticked when the visitor chose Shariah on the landing page.
 * After onboarding it is changed with the top bar's switch instead.
 */
class InvestorProfileRequest extends FormRequest
{
    use ValidatesPersonalDetails;

    public function authorize(): bool
    {
        return $this->user()->canEditVerificationDetails();
    }

    protected function failedAuthorization(): void
    {
        throw new AuthorizationException('Your account has been verified, so your profile can no longer be changed.');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [...$this->personalRules(), 'shariah_only' => ['sometimes', 'boolean']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [...$this->personalMessages(), 'shariah_only.boolean' => 'Shariah-only can only be on or off.'];
    }

    /**
     * @return array<string, mixed>
     */
    public function profileData(): array
    {
        $data = $this->validated();
        $data['phone'] = self::formatPhone($data['phone']);

        if (array_key_exists('shariah_only', $data)) {
            $data['shariah_only'] = $this->boolean('shariah_only');
        }

        return $data;
    }
}
