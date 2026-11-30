<?php

namespace App\Http\Requests\Kyc;

use App\Http\Requests\Kyc\Concerns\AuthorizesKycUpdate;
use App\Http\Requests\Profile\Concerns\ValidatesBusinessFigures;
use App\Models\BorrowerProfile;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Update KYC, "Your business's figures" for an SME (PB-62).
 */
class KycBusinessRequest extends FormRequest
{
    use AuthorizesKycUpdate {
        authorize as private verified;
    }
    use ValidatesBusinessFigures;

    public function authorize(): bool
    {
        return $this->verified() && (bool) $this->user()->borrowerProfile?->isSme();
    }

    protected function prepareForValidation(): void
    {
        $this->stripBusinessFigureSeparators();
    }

    public function rules(): array
    {
        return $this->businessFigureRules();
    }

    public function messages(): array
    {
        return $this->businessFigureMessages();
    }

    /**
     * @return array<string, mixed>
     */
    public function businessData(): array
    {
        return $this->safe()->only(BorrowerProfile::BUSINESS_FIGURE_FIELDS);
    }
}
