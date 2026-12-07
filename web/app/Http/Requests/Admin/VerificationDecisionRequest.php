<?php

namespace App\Http\Requests\Admin;

use App\Models\CreditReportCheck;
use App\Models\KycUpdate;
use App\Models\User;
use App\Support\CreditReports;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates an administrator's approve / reject decision (PB-11). The route is already behind
 * account:admin, so authorize() has nothing more to check.
 */
class VerificationDecisionRequest extends FormRequest
{
    public const DOB_NOT_CHECKED = 'Compare the date of birth with the national ID card, then tick “Date of birth matches ID” to approve.';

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
            'decision' => ['required', 'string', Rule::in(['approve', 'reject'])],
            // A reason only for a rejection, where it is required. 255 = the column size
            // (users.status_reason and kyc_documents.rejection_reason).
            'reason' => ['exclude_unless:decision,reject', 'required', 'string', 'min:10', 'max:255'],
            // PB-69: the administrator confirms the date of birth matches the national ID card:
            // always when verifying an account, and for a KYC update only when it changes the date.
            'dob_matches' => [$this->checksDateOfBirth() ? 'exclude_unless:decision,approve' : 'exclude', 'accepted'],
            // PB-69: approving while the credit report needs manual review takes a short note.
            ...CreditReports::noteRules($this->creditReportCheck()),
        ];
    }

    /**
     * The credit report check this decision covers: the account's current report when verifying
     * an account, or the report sent with a KYC update or financing application.
     */
    public function creditReportCheck(): ?CreditReportCheck
    {
        return $this->creditReportCheck ??= ($update = $this->route('kycUpdate')) instanceof KycUpdate
            ? CreditReports::checkForUpdate($update)
            : (($user = $this->route('user')) instanceof User ? CreditReports::checkForAccount($user) : null);
    }

    private ?CreditReportCheck $creditReportCheck = null;

    /**
     * Whether this decision needs the "Date of birth matches ID" tick: verifying an account, or
     * a KYC update that corrects the date of birth (the same form serves both).
     */
    public function checksDateOfBirth(): bool
    {
        $update = $this->route('kycUpdate');

        return $update instanceof KycUpdate ? array_key_exists('date_of_birth', $update->changeList()) : true;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'decision.required' => 'Choose whether to approve or reject this account.',
            'decision.string' => 'Choose whether to approve or reject this account.',
            'decision.in' => 'Choose whether to approve or reject this account.',
            'reason.required' => 'Give a reason for the rejection. The user will see it.',
            'reason.string' => 'Give a reason for the rejection. The user will see it.',
            'reason.min' => 'Write at least 10 characters so the user knows what to fix.',
            'reason.max' => 'The reason must be 255 characters or fewer.',
            'dob_matches.accepted' => self::DOB_NOT_CHECKED,
            ...CreditReports::noteMessages(),
        ];
    }
}
