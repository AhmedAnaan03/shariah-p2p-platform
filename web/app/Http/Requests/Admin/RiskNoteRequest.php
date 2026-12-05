<?php

namespace App\Http\Requests\Admin;

use App\Models\RiskNote;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates an administrator's note on a campaign's risk assessment (PB-27). The route is behind
 * account:admin, so authorize() has nothing more to check. Notes are for administrators only:
 * the borrower and investors never see them.
 */
class RiskNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'min:'.RiskNote::MIN_LENGTH, 'max:'.RiskNote::MAX_LENGTH],
        ];
    }

    /**
     * Trim the note, so a note of only spaces counts as empty.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('body'))) {
            $this->merge(['body' => trim($this->input('body'))]);
        }
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'body.required' => 'Write your note before adding it.',
            'body.string' => 'Write your note before adding it.',
            'body.min' => 'Write at least '.RiskNote::MIN_LENGTH.' characters.',
            'body.max' => 'Keep the note to '.number_format(RiskNote::MAX_LENGTH).' characters or fewer.',
        ];
    }
}
