<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the Shariah mode toggle (PB-65): the top bar's switch and the one in Settings. It
 * only ever changes the signed-in user's own setting.
 */
class ShariahModeRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Administrators have no toggle: their pages are always conventional.
        return ! $this->user()->isAdmin();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // 'boolean' accepts true/false, 1/0 and "1"/"0" and nothing else.
            'shariah_mode' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'shariah_mode.required' => 'Choose whether Shariah mode is on or off.',
            'shariah_mode.boolean' => 'Shariah mode can only be on or off.',
        ];
    }
}
