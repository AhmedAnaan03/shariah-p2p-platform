<?php

namespace App\Http\Requests\Campaign;

use App\Http\Requests\Kyc\StoreKycDocumentRequest;
use App\Models\Campaign;
use App\Models\KycDocument;
use App\Models\ShariahRuleVersion;
use App\Services\ShariahCompliance;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validates a new financing request (PB-13) and its optional MMA credit report (PB-14). The
 * financial information the risk model uses comes from the borrower's verified financial profile
 * since PB-58 (FinancialProfileRequest), copied into the request when it is submitted, and an
 * SME's business figures from its verified business profile since PB-62.
 *
 * Contract terms are two-way, like the CHECK constraints on campaigns: each term is required
 * for its own contract and prohibited for the other two. So a Murabahah or Mudarabah request
 * that also sends a rate is refused here, before the database would refuse it.
 *
 * PB-32: a Shariah contract must also be allowed by the Shariah rules in force when the request
 * is sent (ShariahRuleVersion::refusalFor). CampaignSubmissionService checks again inside its
 * transaction, in case an administrator saved new rules in between.
 *
 * PB-30: these are the compliance engine's creation checks (ShariahCompliance). Each one a
 * request fails is logged as a `shariah.violation` once validation has run (after()).
 */
class StoreCampaignRequest extends FormRequest
{
    /** PB-65: why conventional financing is not offered in Shariah mode (the form says the same). */
    public const CONVENTIONAL_NEEDS_TOGGLE = 'Shariah mode offers only Murabahah and Mudarabah. To request conventional financing, turn Shariah mode off with the switch at the top of the page.';

    /**
     * Only a verified borrower (CampaignPolicy::create); anyone else gets 403 with the reason.
     */
    public function authorize(): bool
    {
        Gate::authorize('create', Campaign::class);

        return true;
    }

    /** The Shariah rules read for this request, so the check and its log use the same version. */
    private ?ShariahRuleVersion $shariahRules = null;

    /**
     * PB-30: log every Shariah violation this request carries, whether or not other fields also
     * failed. Nothing has been saved, so the borrower is the audit entry's subject.
     *
     * @return list<Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            $rate = $this->input('interest_rate_percent');
            $violations = ShariahCompliance::creationViolations(
                $this->user(),
                is_string($this->input('contract_type')) ? $this->input('contract_type') : null,
                $rate !== null && $rate !== '',
                $this->shariahRules ??= ShariahRuleVersion::current(),
            );
            foreach ($violations as $violation) {
                ShariahCompliance::log($violation, $this->user());
            }
        }];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $extensions = implode(',', KycDocument::ALLOWED_EXTENSIONS);

        return [
            // The request (PB-13)
            'title' => ['required', 'string', 'min:5', 'max:150'],
            'purpose' => ['required', 'string', Rule::in(array_keys(Campaign::PURPOSES))],
            'description' => ['required', 'string', 'min:30', 'max:5000'],
            'business_background' => ['nullable', 'string', 'max:5000'],
            'amount_requested' => ['required', 'numeric', 'decimal:0,2', 'min:'.Campaign::MIN_AMOUNT, 'max:'.Campaign::MAX_AMOUNT],
            'tenure_months' => ['required', 'integer', Rule::in(Campaign::TENURES)],
            'contract_type' => [
                'required', 'string', Rule::in([Campaign::CONTRACT_CONVENTIONAL, ...Campaign::SHARIAH_CONTRACTS]),
                // PB-32: the Shariah rules in force now. A Murabahah or Mudarabah switched off, or
                // an SME in a prohibited sector, is refused with the reason.
                function (string $attribute, mixed $value, Closure $fail) {
                    // PB-65: Shariah mode offers only Murabahah and Mudarabah. The form leaves the
                    // conventional card out; this covers a request sent some other way.
                    if ($value === Campaign::CONTRACT_CONVENTIONAL && $this->user()->shariahMode()) {
                        $fail(self::CONVENTIONAL_NEEDS_TOGGLE);

                        return;
                    }
                    $refusal = ShariahCompliance::contractRefusal($this->user(), (string) $value, $this->shariahRules ??= ShariahRuleVersion::current());
                    if ($refusal !== null) {
                        $fail($refusal->getMessage());
                    }
                },
            ],

            // Contract terms: required for their own contract, prohibited for the others.
            'interest_rate_percent' => [
                'required_if:contract_type,'.Campaign::CONTRACT_CONVENTIONAL,
                'prohibited_unless:contract_type,'.Campaign::CONTRACT_CONVENTIONAL,
                'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:'.Campaign::MAX_INTEREST_RATE,
            ],
            'markup_amount' => [
                'required_if:contract_type,'.Campaign::CONTRACT_MURABAHAH,
                'prohibited_unless:contract_type,'.Campaign::CONTRACT_MURABAHAH,
                'nullable', 'numeric', 'decimal:0,2', 'min:0', 'lte:amount_requested',
            ],
            'asset_description' => [
                'required_if:contract_type,'.Campaign::CONTRACT_MURABAHAH,
                'prohibited_unless:contract_type,'.Campaign::CONTRACT_MURABAHAH,
                'nullable', 'string', 'min:5', 'max:255',
            ],
            'investor_profit_share_percent' => [
                'required_if:contract_type,'.Campaign::CONTRACT_MUDARABAH,
                'prohibited_unless:contract_type,'.Campaign::CONTRACT_MUDARABAH,
                'nullable', 'numeric', 'decimal:0,2', 'min:'.Campaign::MIN_PROFIT_SHARE, 'max:'.Campaign::MAX_PROFIT_SHARE,
            ],

            // Optional MMA credit report: the same checks as a KYC upload (PB-09).
            'credit_report' => ['nullable', 'file', "mimes:{$extensions}", "extensions:{$extensions}", 'max:'.KycDocument::MAX_KILOBYTES],

            // PB-62: no business figures or bank statements here any more. An SME's come from its
            // verified business profile (Update KYC), so anything else sent is ignored.
        ];
    }

    /**
     * Every message says what is wrong and how to fix it. None mentions interest: the
     * interest-rate field's messages only appear for a conventional request.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        $amount = fn (int $value) => 'MVR '.number_format($value);

        return [
            'title.required' => 'Give your request a title.',
            'title.min' => 'Make the title at least 5 characters.',
            'title.max' => 'Keep the title to 150 characters or fewer.',
            'purpose.required' => 'Choose what the financing is for.',
            'purpose.in' => 'Choose what the financing is for from the list.',
            'description.required' => 'Describe what the money will be used for.',
            'description.min' => 'Write at least 30 characters so investors understand the request.',
            'description.max' => 'Keep the description to 5,000 characters or fewer.',
            'business_background.max' => 'Keep the background to 5,000 characters or fewer.',

            'amount_requested.required' => 'Enter the amount you need.',
            'amount_requested.numeric' => 'Enter the amount as a number, like 120000.',
            'amount_requested.decimal' => 'Enter the amount with at most 2 decimal places.',
            'amount_requested.min' => 'The amount must be at least '.$amount(Campaign::MIN_AMOUNT).'.',
            'amount_requested.max' => 'The amount must be '.$amount(Campaign::MAX_AMOUNT).' or less.',
            'tenure_months.required' => 'Choose how many months you need to repay.',
            'tenure_months.integer' => 'Choose a tenure from the list.',
            'tenure_months.in' => 'Choose a tenure from the list.',
            'contract_type.required' => 'Choose a contract type.',
            'contract_type.in' => 'Choose a contract type from the list.',

            'interest_rate_percent.required_if' => 'Enter the yearly interest rate you are offering.',
            'interest_rate_percent.prohibited_unless' => ShariahCompliance::RATE_MESSAGE,
            'interest_rate_percent.numeric' => 'Enter the rate as a number, like 8.5.',
            'interest_rate_percent.decimal' => 'Enter the rate with at most 2 decimal places.',
            'interest_rate_percent.min' => 'The rate can\'t be negative.',
            'interest_rate_percent.max' => 'The rate must be '.Campaign::MAX_INTEREST_RATE.'% or less.',

            'markup_amount.required_if' => 'Enter the fixed markup added to the asset cost.',
            'markup_amount.prohibited_unless' => 'A markup only applies to a Murabahah contract.',
            'markup_amount.numeric' => 'Enter the markup as a number, like 9000.',
            'markup_amount.decimal' => 'Enter the markup with at most 2 decimal places.',
            'markup_amount.min' => 'The markup can\'t be negative.',
            'markup_amount.lte' => 'The markup can\'t be more than the asset cost.',
            'asset_description.required_if' => 'Describe the asset being bought, like "Refrigerated delivery van".',
            'asset_description.prohibited_unless' => 'An asset description only applies to a Murabahah contract.',
            'asset_description.min' => 'Describe the asset in at least 5 characters.',
            'asset_description.max' => 'Keep the asset description to 255 characters or fewer.',

            'investor_profit_share_percent.required_if' => 'Enter the share of the profit that goes to investors.',
            'investor_profit_share_percent.prohibited_unless' => 'A profit share only applies to a Mudarabah contract.',
            'investor_profit_share_percent.numeric' => 'Enter the profit share as a number, like 60.',
            'investor_profit_share_percent.decimal' => 'Enter the profit share with at most 2 decimal places.',
            'investor_profit_share_percent.min' => 'The investors\' share must be between '.Campaign::MIN_PROFIT_SHARE.'% and '.Campaign::MAX_PROFIT_SHARE.'%, so both sides share the profit.',
            'investor_profit_share_percent.max' => 'The investors\' share must be between '.Campaign::MIN_PROFIT_SHARE.'% and '.Campaign::MAX_PROFIT_SHARE.'%, so both sides share the profit.',

            'credit_report.file' => 'Choose a file to upload.',
            'credit_report.uploaded' => 'The file could not be uploaded. '.StoreKycDocumentRequest::TOO_LARGE,
            'credit_report.mimes' => StoreKycDocumentRequest::WRONG_TYPE,
            'credit_report.extensions' => StoreKycDocumentRequest::WRONG_TYPE,
            'credit_report.max' => StoreKycDocumentRequest::TOO_LARGE,

        ];
    }
}
