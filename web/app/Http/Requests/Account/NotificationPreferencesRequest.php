<?php

namespace App\Http\Requests\Account;

use App\Support\NotificationPreferences;
use Illuminate\Foundation\Http\FormRequest;

/**
 * PB-65: Settings, Notifications: email on or off for one or more categories. Unknown categories
 * are refused, so nothing but the five switches can be stored.
 */
class NotificationPreferencesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // 'auth' is the gate; it only changes the user's own settings.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = ['email' => ['required', 'array', 'min:1']];
        foreach (array_keys(NotificationPreferences::CATEGORIES) as $category) {
            $rules["email.{$category}"] = ['sometimes', 'boolean'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['email.required' => 'Choose which emails you want.', 'email.array' => 'Choose which emails you want.', 'email.min' => 'Choose which emails you want.'];
    }

    public function after(): array
    {
        return [function ($validator) {
            $unknown = array_diff(array_keys((array) $this->input('email', [])), array_keys(NotificationPreferences::CATEGORIES));
            if ($unknown !== []) {
                $validator->errors()->add('email', 'Choose from the email types listed.');
            }
        }];
    }

    /**
     * @return array<string, bool>
     */
    public function preferences(): array
    {
        return array_map(fn ($value) => (bool) $value, $this->validated('email'));
    }
}
