<?php

namespace App\Http\Requests\Admin;

use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\ShariahRuleVersion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validates new Shariah rules (PB-32). The route is behind account:admin, so authorize() has
 * nothing more to check.
 *
 * - prohibited_sectors: any of BorrowerProfile::SECTORS, or none (`present` so an empty list
 *   is still sent on purpose).
 * - allowed_contracts: Murabahah, Mudarabah or both. At least one always stays allowed, and the
 *   database refuses an empty list too (shariah_rule_versions_contracts_check).
 * - reason: why the rules changed, kept with the version and in the audit log.
 * - Saving the same rules again is refused: a version records a change.
 */
class ShariahRulesRequest extends FormRequest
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
            'prohibited_sectors' => ['present', 'array'],
            'prohibited_sectors.*' => ['string', 'distinct', Rule::in(array_keys(BorrowerProfile::SECTORS))],
            'allowed_contracts' => ['required', 'array', 'min:1'],
            'allowed_contracts.*' => ['string', 'distinct', Rule::in(Campaign::SHARIAH_CONTRACTS)],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                // Only once the rule fields themselves are valid; a blank reason doesn't stop
                // this check, so both messages show at once.
                $ruleErrors = array_filter(array_keys($validator->errors()->messages()), fn (string $key) => ! str_starts_with($key, 'reason'));
                if ($ruleErrors !== []) {
                    return;
                }

                $current = ShariahRuleVersion::current();
                $sameSectors = self::sameSet($this->input('prohibited_sectors', []), $current->prohibited_sectors);
                $sameContracts = self::sameSet($this->input('allowed_contracts', []), $current->allowed_contracts);
                if ($sameSectors && $sameContracts) {
                    $validator->errors()->add('rules', 'Nothing has changed from version '.$current->version.'. Change a sector or a contract before saving.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'prohibited_sectors.present' => 'Choose the prohibited sectors, or none.',
            'prohibited_sectors.array' => 'Choose the prohibited sectors from the list.',
            'prohibited_sectors.*.string' => 'Choose the prohibited sectors from the list.',
            'prohibited_sectors.*.distinct' => 'Choose each sector only once.',
            'prohibited_sectors.*.in' => 'Choose the prohibited sectors from the list.',
            'allowed_contracts.required' => 'Keep at least one Shariah contract allowed, or Shariah requests can’t be made at all.',
            'allowed_contracts.array' => 'Choose the allowed contracts from the list.',
            'allowed_contracts.min' => 'Keep at least one Shariah contract allowed, or Shariah requests can’t be made at all.',
            'allowed_contracts.*.string' => 'Choose Murabahah, Mudarabah or both.',
            'allowed_contracts.*.distinct' => 'Choose each contract only once.',
            'allowed_contracts.*.in' => 'Choose Murabahah, Mudarabah or both.',
            'reason.required' => 'Say why the rules are changing. It is kept with this version.',
            'reason.string' => 'Say why the rules are changing. It is kept with this version.',
            'reason.min' => 'Write at least 10 characters so the reason is clear in the history.',
            'reason.max' => 'Keep the reason to 500 characters or fewer.',
        ];
    }

    /**
     * @param  list<string>  $stored
     */
    private static function sameSet(mixed $given, array $stored): bool
    {
        $given = is_array($given) ? array_values(array_unique($given)) : [];
        sort($given);
        sort($stored);

        return $given === $stored;
    }
}
