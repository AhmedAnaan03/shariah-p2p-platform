<?php

namespace App\Http\Requests\Account;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * PB-65: Settings, Appearance. Each field is optional, so one control saves on its own: the theme
 * (light, dark, or system to follow the device, with the device's setting at the time), Reduce
 * motion, and the rail's default on desktop.
 */
class AppearanceRequest extends FormRequest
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
        return [
            'theme' => ['sometimes', 'string', Rule::in([...User::THEMES, 'system'])],
            'system' => ['required_with:theme', 'string', Rule::in(User::THEMES)],
            'reduce_motion' => ['sometimes', 'string', Rule::in(User::REDUCE_MOTION)],
            'sidebar' => ['sometimes', 'string', Rule::in(User::SIDEBAR)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'theme.in' => 'Choose light, dark or system.',
            'theme.string' => 'Choose light, dark or system.',
            'system.required_with' => 'Send the device\'s own setting, light or dark.',
            'system.in' => 'Send the device\'s own setting, light or dark.',
            'system.string' => 'Send the device\'s own setting, light or dark.',
            'reduce_motion.in' => 'Choose system, on or off.',
            'reduce_motion.string' => 'Choose system, on or off.',
            'sidebar.in' => 'Choose expanded or collapsed.',
            'sidebar.string' => 'Choose expanded or collapsed.',
        ];
    }
}
