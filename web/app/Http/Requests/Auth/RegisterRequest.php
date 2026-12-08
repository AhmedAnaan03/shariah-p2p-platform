<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use App\Support\AccountType;
use App\Support\Age;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Validates the registration form (PB-06). Runs before the controller; if any rule fails,
 * Laravel redirects back with the errors and the controller never runs.
 */
class RegisterRequest extends FormRequest
{
    public const CHOOSE_TYPE = 'Choose whether you are registering as an individual or as a business (SME).';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Store emails in one form so "Aisha@Example.com" and "aisha@example.com" are the same
     * account. (TrimStrings middleware has already removed surrounding spaces.)
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower($this->input('email'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
            // ACCOUNTS-1: Individual or SME. 'admin' is deliberately missing: administrators are
            // never created through the public form.
            'account_type' => ['required', 'string', Rule::in(AccountType::SELF_REGISTER)],
            // From the landing page's "Apply for financing" (a hidden field).
            'intent' => ['nullable', 'string', Rule::in([User::INTENT_FINANCING])],
            // PB-69: the account holder (for an SME, the owner or director registering) must be
            // 18 or over today in Malé. This replaced the self-declared "I'm 18 or over" box.
            'date_of_birth' => Age::rules(),
            // PB-65: consent to the Terms of Use and Privacy Policy in force.
            'terms' => ['accepted'],
        ];
    }

    /**
     * Plain-language messages for every rule that can fail. The password-strength messages
     * come from lang/en/validation.php (password.mixed etc.).
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Enter your full name.',
            'name.string' => 'Enter your full name.',
            'name.max' => 'Your name must be 255 characters or fewer.',
            'email.required' => 'Enter your email address.',
            'email.string' => 'Enter a valid email address, like name@example.com.',
            'email.email' => 'Enter a valid email address, like name@example.com.',
            'email.max' => 'Your email address must be 255 characters or fewer.',
            'email.unique' => 'An account with this email address already exists. Sign in instead.',
            'password.required' => 'Enter a password.',
            'password.string' => 'Enter a password.',
            'password.min' => 'Your password must be at least 8 characters.',
            'password.confirmed' => 'The two passwords do not match.',
            'account_type.required' => self::CHOOSE_TYPE,
            'account_type.string' => self::CHOOSE_TYPE,
            'account_type.in' => self::CHOOSE_TYPE,
            'intent.string' => 'Something went wrong with this form. Open it again from the home page.',
            'intent.in' => 'Something went wrong with this form. Open it again from the home page.',
            ...Age::messages(),
            'terms.accepted' => 'To create an account, agree to the Terms and Privacy Policy.',
        ];
    }
}
