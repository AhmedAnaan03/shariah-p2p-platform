<?php

namespace App\Http\Requests\Admin;

use App\Models\Campaign;
use App\Models\CreditReportCheck;
use App\Services\CampaignReviewService;
use App\Support\CreditReports;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates an administrator's decision on a campaign (PB-15). Rejecting and suspending need a
 * reason, which the borrower is shown. The route is behind account:admin, so authorize() has
 * nothing more to check. Whether the decision fits the campaign's status is checked by
 * CampaignReviewService, under a row lock.
 */
class CampaignDecisionRequest extends FormRequest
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
            'decision' => ['required', 'string', Rule::in([
                CampaignReviewService::APPROVE, CampaignReviewService::REJECT, CampaignReviewService::SUSPEND,
            ])],
            // 255 = campaigns.status_reason and kyc_documents.rejection_reason.
            'reason' => ['exclude_if:decision,'.CampaignReviewService::APPROVE, 'required', 'string', 'min:10', 'max:255'],
            // PB-69: approving while the request's credit report needs manual review takes a note.
            ...CreditReports::noteRules($this->creditReportCheck(), CampaignReviewService::APPROVE),
        ];
    }

    /** The check on the credit report the request was submitted with (none before PB-69). */
    public function creditReportCheck(): ?CreditReportCheck
    {
        $campaign = $this->route('campaign');

        return $campaign instanceof Campaign ? CreditReports::checkForCampaign($campaign) : null;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'decision.required' => 'Choose a decision.',
            'decision.string' => 'Choose a decision.',
            'decision.in' => 'Choose a decision from the list.',
            'reason.required' => 'Give a reason. The borrower will see it.',
            'reason.string' => 'Give a reason. The borrower will see it.',
            'reason.min' => 'Write at least 10 characters so the borrower knows why.',
            'reason.max' => 'The reason must be 255 characters or fewer.',
            ...CreditReports::noteMessages(),
        ];
    }
}
