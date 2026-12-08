<?php

namespace App\Support;

use App\Models\BorrowerProfile;
use App\Models\User;

/**
 * An account's profile as label/value pairs (PB-11; shared with the wizard's review step by
 * PB-53), so the user reviews exactly what the administrator will check. ACCOUNTS-1: an
 * Individual's identity, and their finances once they have given them (Apply for financing);
 * an SME's identity, business details and finances.
 *
 * Includes the decrypted national ID number: only the owner and administrators reach the pages
 * that call this.
 */
final class ProfilePresenter
{
    /**
     * @return list<array{label: string, value: mixed, mono?: bool}>|null null if there is no profile yet.
     */
    public static function details(User $user): ?array
    {
        $profile = VerificationChecklist::for($user)->profile();

        if ($profile === null) {
            return null;
        }

        $profile->loadMissing('island.atoll');

        $details = [
            ['label' => 'Phone', 'value' => $profile->phone, 'mono' => true],
            ['label' => 'National ID card number', 'value' => $profile->national_id_no, 'mono' => true],
            // PB-69: next to the ID number, so the administrator compares both with the ID card.
            ['label' => 'Date of birth', 'value' => Age::display($user->date_of_birth) ?? 'Not given yet', 'mono' => $user->date_of_birth !== null],
            ['label' => 'Address', 'value' => $profile->hasCompleteAddress() ? $profile->addressLine() : 'Not completed yet', 'mono' => false],
        ];

        $details = [
            ['label' => 'Account', 'value' => AccountType::label($user->account_type), 'mono' => false],
            ...$details,
            ...($profile->isSme() ? [
                ['label' => 'Business name', 'value' => $profile->business_name, 'mono' => false],
                ['label' => 'Business registration number', 'value' => $profile->business_registration_no, 'mono' => true],
                ['label' => 'Sector', 'value' => BorrowerProfile::SECTORS[$profile->sector] ?? $profile->sector, 'mono' => false],
                ['label' => 'Years operating', 'value' => $profile->years_operating, 'mono' => true],
                // PB-67: scored by the business-loan model, so the administrator checks them too.
                ['label' => 'Number of employees', 'value' => $profile->employees === null ? 'Not given yet' : KycFields::employeesLabel($profile->employees), 'mono' => $profile->employees !== null],
                ['label' => 'Part of a franchise', 'value' => $profile->is_franchise === null ? 'Not given yet' : ($profile->is_franchise ? 'Yes' : 'No'), 'mono' => false],
            ] : []),
            // The financial profile (PB-58), checked with the salary slip or financial statement
            // and, for the credit history, the MMA credit report. An Individual has none until
            // they apply for financing, so nothing is shown for it before then.
            ...match (true) {
                $profile->hasFinancialProfile() => [...CampaignPresenter::finances($profile), ...CampaignPresenter::creditHistory($profile)],
                $user->isSme() => [['label' => 'Financial profile', 'value' => 'Not completed yet', 'mono' => false]],
                default => [],
            },
        ];

        return $details;
    }
}
