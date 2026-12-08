<?php

namespace App\Support;

use App\Models\KycDocument;
use App\Models\User;

/**
 * The fixed document slots each account type fills (PB-53). Every slot is required and holds
 * one current document; uploading again replaces it. A type that isn't one of the user's slots
 * can't be uploaded at all.
 *
 *   individual  national ID, proof of address (verified in onboarding); salary slip (PB-58)
 *               and MMA credit report (PB-69), given with "Apply for financing" and slots once
 *               borrowing is on (ACCOUNTS-1)
 *   SME         national ID, business registration, proof of address, financial statement,
 *               bank statements for the last 3 months (PB-62), and the owner or director's MMA
 *               credit report (PB-69), all in onboarding
 *
 * PB-69: every upload in onboarding, Update KYC and Apply for financing is required; none is
 * optional. The credit report is read and checked automatically (CreditReportChecker).
 *
 * One place, so the wizard, the upload validation, the checklist and the admin review always
 * agree on what is needed.
 */
final class DocumentSlots
{
    /** The Individual slots verified in onboarding: identity only. */
    private const IDENTITY = ['national_id', 'proof_of_address'];

    /** PB-69: what the credit report slot asks for, for an Individual. */
    public const CREDIT_REPORT_INDIVIDUAL = 'Your Self Inquiry Consumer Credit Report from the MMA Credit Information System, as the PDF it gives you (not a scan or photo). Generated in the last 30 days.';

    /** PB-69: what it asks an SME for: the owner or a director's own consumer report. */
    public const CREDIT_REPORT_SME = 'The Self Inquiry Consumer Credit Report of the business owner or the director who registered, from the MMA Credit Information System, as the PDF it gives (not a scan or photo). Generated in the last 30 days.';

    /**
     * What each slot asks for, per kind of user. The label names the document; the
     * description says exactly what to upload.
     *
     * @var array<string, array<string, array{label: string, description: string}>>
     */
    private const SLOTS = [
        AccountType::INDIVIDUAL => [
            'national_id' => ['label' => 'National ID card', 'description' => 'Both sides of your Maldivian national ID card, in one PDF or as one photo.'],
            'proof_of_address' => ['label' => 'Proof of address', 'description' => 'A utility bill, tenancy agreement or island council letter from the last 3 months, showing your name and address.'],
            // PB-58: lets the administrator check the monthly income in the financial profile.
            'salary_slip' => ['label' => 'Salary slip', 'description' => 'Your salary slips for the last 3 months, showing your monthly income before tax. One PDF can contain several months.'],
            KycDocument::TYPE_CREDIT_REPORT => ['label' => 'MMA credit report', 'description' => self::CREDIT_REPORT_INDIVIDUAL],
        ],
        AccountType::SME => [
            'national_id' => ['label' => 'National ID card', 'description' => 'Both sides of the national ID card of the business owner or a director.'],
            'business_registration' => ['label' => 'Business registration certificate', 'description' => 'The certificate from the Ministry of Economic Development, showing the registration number on your profile.'],
            'proof_of_address' => ['label' => 'Proof of business address', 'description' => 'A utility bill, tenancy agreement or council letter from the last 3 months for the business premises.'],
            'financial_statement' => ['label' => 'Financial statement', 'description' => 'Your most recent annual accounts.'],
            // PB-62: renewed at every quarterly review, for the business health check.
            'bank_statement' => ['label' => 'Business bank statements', 'description' => 'Statements for the business’s bank account covering the last 3 months. You upload new ones at each quarterly review.'],
            KycDocument::TYPE_CREDIT_REPORT => ['label' => 'Owner’s MMA credit report', 'description' => self::CREDIT_REPORT_SME],
        ],
    ];

    /**
     * The document types the user has now, in display order: an Individual's salary slip only
     * once borrowing is on.
     *
     * @return list<string>
     */
    public static function typesFor(User $user): array
    {
        if ($user->isIndividual() && ! $user->canBorrow()) {
            return self::IDENTITY;
        }

        return array_keys(self::SLOTS[$user->account_type] ?? []);
    }

    /**
     * The document types an administrator checks to verify the account (the onboarding step).
     *
     * @return list<string>
     */
    public static function verificationTypesFor(User $user): array
    {
        return $user->isIndividual() ? self::IDENTITY : array_keys(self::SLOTS[$user->account_type] ?? []);
    }

    /**
     * The slots with what each asks for and the document currently in it (or null): by default
     * every slot the user has (Update KYC), or the given types (the onboarding step). Expects the
     * user's current kycDocuments.
     *
     * @param  list<string>|null  $types
     * @return list<array<string, mixed>>
     */
    public static function forPage(User $user, ?array $types = null): array
    {
        $current = $user->kycDocuments->keyBy('document_type');

        return array_map(fn (string $type) => [
            'type' => $type,
            ...self::SLOTS[$user->account_type][$type],
            'document' => $current->get($type)?->toListItem(),
            // PB-69: the credit report is read automatically, so it must be a PDF, and its
            // owner sees only that it was received.
            'pdfOnly' => $type === KycDocument::TYPE_CREDIT_REPORT,
            'receivedLabel' => $type === KycDocument::TYPE_CREDIT_REPORT ? CreditReports::RECEIVED : null,
        ], $types ?? self::typesFor($user));
    }

    /**
     * What a slot asks for, for a form outside the documents step (Apply for financing).
     *
     * @return array{type: string, label: string, description: string}
     */
    public static function slot(string $accountType, string $type): array
    {
        return ['type' => $type, ...self::SLOTS[$accountType][$type]];
    }

    /**
     * The label of a slot for this user, falling back to the plain document type label.
     */
    public static function labelFor(User $user, string $type): string
    {
        return self::SLOTS[$user->account_type][$type]['label'] ?? KycDocument::TYPE_LABELS[$type];
    }
}
