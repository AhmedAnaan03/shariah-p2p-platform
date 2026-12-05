<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PB-43: suspending an account needs a reason, which the user is shown when they try to sign in.
 * The route is behind account:admin, so authorize() has nothing more to check. 255 = the size of
 * users.status_reason, where the reason is kept.
 */
class SuspendUserRequest extends FormRequest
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
            'reason' => ['required', 'string', 'min:10', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Give a reason for the suspension. The user sees it when they try to sign in.',
            'reason.string' => 'Give a reason for the suspension. The user sees it when they try to sign in.',
            'reason.min' => 'Write at least 10 characters so the user knows why.',
            'reason.max' => 'The reason must be 255 characters or fewer.',
        ];
    }
}
