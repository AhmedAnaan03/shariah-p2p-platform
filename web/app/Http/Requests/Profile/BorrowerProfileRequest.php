<?php

namespace App\Http\Requests\Profile;

use App\Http\Requests\Profile\Concerns\ValidatesPersonalDetails;
use App\Models\BorrowerProfile;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates the details step of onboarding (PB-09, PB-10): an Individual's phone and national
 * ID, and for an SME also its business details. ACCOUNTS-1: the business/individual choice was
 * removed from this form, because the account type chosen at registration decides it.
 */
class BorrowerProfileRequest extends FormRequest
{
    use ValidatesPersonalDetails;

    /**
     * Only while the account is pending or rejected; once verified the profile is locked.
     */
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
        // For an Individual the business fields are dropped before validation, so they are
        // neither checked nor saved (profileData() stores NULL for them).
        $smeOnly = $this->user()->isSme() ? 'bail' : 'exclude';

        return [
            ...$this->personalRules(),
            'business_name' => [$smeOnly, 'required', 'string', 'max:255'],
            'business_registration_no' => [$smeOnly, 'required', 'string', 'max:50', 'regex:/^[A-Za-z0-9\/-]+$/'],
            'sector' => [$smeOnly, 'required', 'string', Rule::in(array_keys(BorrowerProfile::SECTORS))],
            'years_operating' => [$smeOnly, 'required', 'integer', 'min:0', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $years = 'Enter how many whole years the business has been operating, from 0 to 100.';

        return [
            ...$this->personalMessages(),
            'business_name.required' => 'Enter your business name.',
            'business_name.string' => 'Enter your business name.',
            'business_name.max' => 'The business name must be 255 characters or fewer.',
            'business_registration_no.required' => 'Enter your business registration number.',
            'business_registration_no.string' => 'Enter your business registration number.',
            'business_registration_no.max' => 'The registration number must be 50 characters or fewer.',
            'business_registration_no.regex' => 'Use only letters, numbers, / and - in the registration number.',
            'sector.required' => 'Choose your business sector.',
            'sector.string' => 'Choose your business sector.',
            'sector.in' => 'Choose your business sector from the list.',
            'years_operating.required' => $years,
            'years_operating.integer' => $years,
            'years_operating.min' => $years,
            'years_operating.max' => $years,
        ];
    }

    /**
     * The validated values, ready to save: phone in one format, and the business fields NULL
     * for an Individual.
     *
     * @return array<string, mixed>
     */
    public function profileData(): array
    {
        $data = $this->validated();
        $data['phone'] = self::formatPhone($data['phone']);

        if (! $this->user()->isSme()) {
            $data = [...$data, ...array_fill_keys(BorrowerProfile::BUSINESS_FIELDS, null)];
        }

        return $data;
    }
}
