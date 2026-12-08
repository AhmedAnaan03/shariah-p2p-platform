<?php

namespace App\Http\Controllers;

use App\Http\Requests\Kyc\StoreKycDocumentRequest;
use App\Http\Requests\Onboarding\AddressRequest;
use App\Http\Requests\Onboarding\FinancialProfileRequest;
use App\Http\Requests\Profile\BorrowerProfileRequest;
use App\Models\Atoll;
use App\Models\AuditLog;
use App\Models\BorrowerProfile;
use App\Models\CampaignFinancials;
use App\Models\KycDocument;
use App\Models\User;
use App\Services\KycDocumentStore;
use App\Support\CreditReports;
use App\Support\DocumentSlots;
use App\Support\InvestorDisclosure;
use App\Support\OnboardingSteps;
use App\Support\ProfilePresenter;
use App\Support\VerificationChecklist;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The onboarding wizard (PB-53): profile → address → (SMEs) finances → documents → review and
 * submit for verification.
 *
 * Mounted in both the Individual and the SME portal groups, so the account gate has already
 * run; the account type picks the steps. ACCOUNTS-1: an Individual's wizard is their identity
 * only; investing and borrowing are switched on after verification (SideController). Every save redirects to the next step
 * (or back to the same one), never out of the wizard. Earlier steps can be changed until the
 * account is verified: the form requests refuse saves once it is (canEditVerificationDetails).
 *
 * PB-62: once verified, the wizard is replaced by Update KYC (KycController), where a change
 * becomes a reviewed update and the account stays verified.
 */
class OnboardingController extends Controller
{
    /**
     * /onboarding: resume at the first step that isn't done.
     */
    public function start(Request $request): RedirectResponse
    {
        $user = self::user($request);
        if ($user->status === 'verified') {
            return to_route($user->portalPrefix().'.kyc.show');
        }
        $steps = OnboardingSteps::for($user);

        return redirect($steps->url($steps->current()));
    }

    public function show(Request $request, string $step): Response|RedirectResponse
    {
        $user = self::user($request);
        $steps = OnboardingSteps::for($user);

        abort_unless($steps->has($step), 404);

        // PB-62: a verified account changes its details in Update KYC.
        if ($user->status === 'verified') {
            return to_route($user->portalPrefix().'.kyc.show');
        }

        // A later step than the user has reached: take them to the one they are on.
        if (! $steps->canOpen($step)) {
            return redirect($steps->url($steps->current()));
        }

        return Inertia::render('Onboarding/'.Str::studly($step), [
            'wizard' => [
                'steps' => $steps->toArray(),
                'step' => $step,
                'backUrl' => ($previous = $steps->previous($step)) ? $steps->url($previous) : null,
                'nextUrl' => ($next = $steps->next($step)) && $steps->canOpen($next) ? $steps->url($next) : null,
                'locked' => $steps->isLocked($step),
                'portal' => $user->portalPrefix(),
                'accountType' => $user->account_type,
            ],
            ...match ($step) {
                OnboardingSteps::PROFILE => $this->profileProps($user),
                OnboardingSteps::ADDRESS => $this->addressProps($user),
                OnboardingSteps::FINANCES => $this->financeProps($user),
                OnboardingSteps::DOCUMENTS => $this->documentProps($user),
                OnboardingSteps::REVIEW => $this->reviewProps($user),
            },
        ]);
    }

    public function saveProfile(BorrowerProfileRequest $request): RedirectResponse
    {
        $user = self::user($request);

        // The profile's type follows the account type chosen at registration (ACCOUNTS-1).
        $user->borrowerProfile()->updateOrCreate([], [
            ...$request->profileData(),
            'borrower_type' => $user->isSme() ? 'sme' : 'individual',
        ]);

        return $this->continueFrom($user, OnboardingSteps::PROFILE, 'Your details have been saved.');
    }

    public function saveAddress(AddressRequest $request): RedirectResponse
    {
        $user = self::user($request);
        if ($redirect = $this->unlessReached($user, OnboardingSteps::ADDRESS)) {
            return $redirect;
        }

        $profile = VerificationChecklist::for($user)->profile();
        $profile->fill($request->addressData());
        $profile->save();

        return $this->continueFrom($user, OnboardingSteps::ADDRESS, 'Your address has been saved.');
    }

    /**
     * The borrower's financial profile (PB-58), and for an SME its business figures (PB-62).
     * Like every step it locks once the account is verified (FinancialProfileRequest); after
     * that the borrower changes it in Update KYC, as a reviewed update.
     */
    public function saveFinances(FinancialProfileRequest $request): RedirectResponse
    {
        $user = self::user($request);
        if ($redirect = $this->unlessReached($user, OnboardingSteps::FINANCES)) {
            return $redirect;
        }

        $profile = $user->borrowerProfile;
        $profile->fill([...$request->financialData(), ...$request->businessData()]);
        $profile->save();

        return $this->continueFrom($user, OnboardingSteps::FINANCES, 'Your financial profile has been saved.');
    }

    /**
     * Upload into one slot, or replace what is in it. Stays on the documents step.
     */
    public function uploadDocument(StoreKycDocumentRequest $request, KycDocumentStore $store): RedirectResponse
    {
        $user = self::user($request);
        if ($redirect = $this->unlessReached($user, OnboardingSteps::DOCUMENTS)) {
            return $redirect;
        }

        $type = $request->validated('document_type');
        $replacing = $user->kycDocuments()->where('document_type', $type)->exists();
        $store->storeInSlot($user, $request->stagedFile('upload', $type), $type);
        $label = DocumentSlots::labelFor($user, $type);

        // PB-69: a borrower is only told the credit report arrived, never how its checks went.
        $message = $type === KycDocument::TYPE_CREDIT_REPORT ? CreditReports::RECEIVED.'.' : ($replacing ? "{$label} replaced." : "{$label} uploaded.");

        return redirect(OnboardingSteps::for($user)->url(OnboardingSteps::DOCUMENTS))->with('status', $message);
    }

    /**
     * PB-69: Remove on a document uploaded during account setup and not yet sent for
     * verification. It is deleted (file, row and credit report check) and the slot is empty
     * again; a sent document can only be replaced.
     */
    public function removeDocument(Request $request, KycDocument $document, KycDocumentStore $store): RedirectResponse
    {
        $user = self::user($request);
        abort_unless($document->user_id === $user->id, 404);
        if ($redirect = $this->unlessReached($user, OnboardingSteps::DOCUMENTS)) {
            return $redirect;
        }
        if (! $document->isDraft()) {
            throw ValidationException::withMessages(['upload' => 'This document was sent for verification, so it can only be replaced.']);
        }
        $store->destroy($document);

        return redirect(OnboardingSteps::for($user)->url(OnboardingSteps::DOCUMENTS));
    }

    /**
     * "Continue" on the documents step: only once every slot is filled.
     */
    public function saveDocuments(Request $request): RedirectResponse
    {
        $user = self::user($request);
        if ($redirect = $this->unlessReached($user, OnboardingSteps::DOCUMENTS)) {
            return $redirect;
        }

        $missing = VerificationChecklist::for($user)->missingDocumentTypes();
        if ($missing !== []) {
            throw ValidationException::withMessages([
                'documents' => 'Upload every document before you continue. Still needed: '
                    .implode(', ', array_map(fn ($type) => DocumentSlots::labelFor($user, $type), $missing)).'.',
            ]);
        }

        return $this->continueFrom($user, OnboardingSteps::DOCUMENTS);
    }

    /**
     * Review and submit: sends a complete account to the admin queue.
     */
    public function submit(Request $request): RedirectResponse
    {
        $user = self::user($request);
        abort_unless($user->canEditVerificationDetails(), 403, 'Your account has been verified, so there is nothing to submit.');

        $steps = OnboardingSteps::for($user);
        if (! VerificationChecklist::for($user)->isComplete()) {
            return redirect($steps->url($steps->current()))
                ->withErrors(['submit' => 'Finish this step before you submit your account for verification.']);
        }

        $wasRejected = $user->status === 'rejected';
        DB::transaction(function () use ($user, $wasRejected) {
            $user->submitForVerification();
            AuditLog::record('user.submitted_for_verification', $user, ['resubmitted_after_rejection' => $wasRejected]);
        });

        return redirect($steps->url(OnboardingSteps::REVIEW))
            ->with('status', 'Submitted. An administrator will check your details and documents, usually within two working days.');
    }

    /**
     * After a save: on to the next step, or the same one if it was the last.
     */
    private function continueFrom(User $user, string $step, ?string $message = null): RedirectResponse
    {
        // The step just saved changed the profile or documents, so read them again.
        $steps = OnboardingSteps::for($user->unsetRelations());
        $next = $steps->next($step);
        $redirect = redirect($steps->url($next !== null && $steps->canOpen($next) ? $next : $steps->current()));

        return $message ? $redirect->with('status', $message) : $redirect;
    }

    /**
     * A save for a step the user can't open yet (e.g. an address before the profile exists)
     * goes back to the step they are on instead.
     */
    private function unlessReached(User $user, string $step): ?RedirectResponse
    {
        $steps = OnboardingSteps::for($user);

        return $steps->canOpen($step) ? null : redirect($steps->url($steps->current()));
    }

    /**
     * @return array<string, mixed>
     */
    private function profileProps(User $user): array
    {
        return [
            // The owner sees their own ID number to edit it, so it is made visible here only.
            'profile' => $user->borrowerProfile?->makeVisible('national_id_no')->only([
                'phone', 'national_id_no', 'business_name', 'business_registration_no',
                'sector', 'years_operating',
            ]),
            // PB-69: set at registration and shown here, read-only (corrected in Update KYC).
            'dateOfBirth' => $user->date_of_birth,
            'isSme' => $user->isSme(),
            'sectors' => self::options(BorrowerProfile::SECTORS),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function addressProps(User $user): array
    {
        $profile = VerificationChecklist::for($user)->profile();
        $profile->loadMissing('island');

        return [
            'address' => [
                'address_house' => $profile->address_house ?? '',
                'address_road' => $profile->address_road ?? '',
                'atoll_id' => $profile->island ? (string) $profile->island->atoll_id : '',
                'island_id' => $profile->island_id ? (string) $profile->island_id : '',
                'postcode' => $profile->postcode ?? '',
            ],
            'atolls' => Atoll::options(),
        ];
    }

    /**
     * PB-69: a document not yet sent for verification can be removed (Remove in its slot).
     *
     * @param  list<array<string, mixed>>  $slots
     * @return list<array<string, mixed>>
     */
    private static function removableSlots(User $user, array $slots): array
    {
        $documents = $user->kycDocuments->keyBy('id');

        return array_map(function (array $slot) use ($documents, $user) {
            $document = $slot['document'] ? $documents->get($slot['document']['id']) : null;
            if ($document?->isDraft()) {
                $slot['document']['removeUrl'] = route($user->portalPrefix().'.onboarding.documents.remove', $document);
            }

            return $slot;
        }, $slots);
    }

    /**
     * @return array<string, mixed>
     */
    private function financeProps(User $user): array
    {
        $profile = $user->borrowerProfile;

        return [
            'finances' => array_map(
                fn ($value) => $value === null ? '' : (string) $value,
                [...$profile->financialProfile(), ...($profile->isSme() ? $profile->businessFigures() : [])],
            ),
            'isSme' => $profile->isSme(),
            'housing' => self::options(CampaignFinancials::HOUSING),
            'employmentYears' => array_map(
                fn (int $years) => ['value' => (string) $years, 'label' => CampaignFinancials::employmentLabel($years)],
                range(0, CampaignFinancials::MAX_EMPLOYMENT_YEARS),
            ),
            'maxCount' => CampaignFinancials::MAX_COUNT,
            // PB-17: what investors will see on the campaign page, and what they never see.
            'investorDisclosure' => InvestorDisclosure::forBorrower($profile->isSme()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function documentProps(User $user): array
    {
        $portal = $user->portalPrefix();

        return [
            'slots' => self::removableSlots($user, DocumentSlots::forPage($user, DocumentSlots::verificationTypesFor($user))),
            'uploadUrl' => route("{$portal}.onboarding.documents.upload"),
            'continueUrl' => route("{$portal}.onboarding.documents.save"),
            'maxBytes' => KycDocument::MAX_KILOBYTES * 1024,
            'tooLargeMessage' => StoreKycDocumentRequest::TOO_LARGE,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function reviewProps(User $user): array
    {
        $checklist = VerificationChecklist::for($user);
        $steps = OnboardingSteps::for($user);

        return [
            'details' => ProfilePresenter::details($user),
            'documents' => $user->kycDocuments->map(fn (KycDocument $document) => [
                ...$document->toListItem(),
                'type_label' => DocumentSlots::labelFor($user, $document->document_type),
            ])->values(),
            'complete' => $checklist->isComplete(),
            'submittedAt' => $user->verification_submitted_at?->toIso8601String(),
            'status' => $user->status,
            'editLinks' => collect($steps->steps())
                ->reject(fn ($step) => $step === OnboardingSteps::REVIEW)
                ->mapWithKeys(fn ($step) => [$step => $steps->url($step)]),
            'submitUrl' => route("{$user->portalPrefix()}.onboarding.submit"),
        ];
    }

    /**
     * The signed-in user with no relations cached. Earlier code in the request (the shared
     * Inertia props) may already have loaded the profile or documents, and a step must see what
     * is in the database now.
     */
    private static function user(Request $request): User
    {
        return $request->user()->unsetRelations();
    }

    /**
     * ['key' => 'Label'] → [{ value, label }] for the Select and RadioCards components.
     *
     * @param  array<string, string>  $labels
     * @return list<array{value: string, label: string}>
     */
    private static function options(array $labels): array
    {
        return array_map(fn ($value, $label) => ['value' => $value, 'label' => $label], array_keys($labels), $labels);
    }
}
