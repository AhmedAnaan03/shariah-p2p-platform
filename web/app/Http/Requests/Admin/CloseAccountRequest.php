<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PB-43: an account is closed only at the user's request, so the administrator records how the
 * user asked (an email on 3 Dec, from the registered address). It goes into the audit entry.
 */
class CloseAccountRequest extends FormRequest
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
            'request' => ['required', 'string', 'min:10', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'request.required' => 'Say how the user asked to close their account, for the record.',
            'request.string' => 'Say how the user asked to close their account, for the record.',
            'request.min' => 'Write at least 10 characters, for example “Email from the registered address on 3 Dec”.',
            'request.max' => 'Keep it to 255 characters or fewer.',
        ];
    }
}
