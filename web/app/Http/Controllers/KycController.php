<?php

namespace App\Http\Controllers;

use App\Http\Requests\Kyc\KycAddressRequest;
use App\Http\Requests\Kyc\KycBorrowerDetailsRequest;
use App\Http\Requests\Kyc\KycBusinessRequest;
use App\Http\Requests\Kyc\KycConfirmRequest;
use App\Http\Requests\Kyc\KycDocumentRequest;
use App\Http\Requests\Kyc\KycFinancesRequest;
use App\Http\Requests\Kyc\StoreKycDocumentRequest;
use App\Models\Atoll;
use App\Models\BorrowerProfile;
use App\Models\CampaignFinancials;
use App\Models\Island;
use App\Models\KycDocument;
use App\Models\KycUpdate;
use App\Models\User;
use App\Services\KycUpdateService;
use App\Support\Age;
use App\Support\CreditReports;
use App\Support\DocumentSlots;
use App\Support\InvestorDisclosure;
use App\Support\KycFields;
use App\Support\KycReview;
use App\Support\PlatformActivity;
use App\Support\ReturnUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Update KYC (PB-62): what "Account setup" becomes once an account is verified.
 *
 * The hub shows the review's due date and state, what the platform knows from the user's own
 * activity (read-only), and each section's verified details with Change. A change becomes a
 * pending update for an administrator (KycUpdateService); the verified details stay in force
 * until it is approved. "Nothing has changed — confirm my details" renews the review in one
 * click (an SME also sends its last 3 months of bank statements, which are checked first).
 *
 * Mounted in the Individual and SME groups, so the account gate has already run; every route
 * works on the signed-in user's own account, with no user id in the URL.
 */
class KycController extends Controller
{
    /** The sections with an edit page, in page order. */
    public const SECTIONS = [KycFields::DETAILS, KycFields::ADDRESS, KycFields::FINANCES, KycFields::BUSINESS, 'documents'];

    private const TITLES = [
        KycFields::DETAILS => 'Your details',
        KycFields::ADDRESS => 'Address',
        KycFields::FINANCES => 'Your finances',
        KycFields::BUSINESS => 'Your business’s figures',
        'documents' => 'Documents',
    ];

    public function show(Request $request): Response|RedirectResponse
    {
        $user = self::user($request);
        if ($redirect = self::unlessVerified($user)) {
            return $redirect;
        }
        $portal = $user->portalPrefix();
        $pending = $user->pendingKycUpdate;
        $isSme = $user->isSme();

        return Inertia::render('Kyc/Show', [
            'review' => [
                ...KycReview::toArray($user),
                'reviewedAt' => $user->kyc_reviewed_at?->toIso8601String(),
            ],
            'activity' => PlatformActivity::for($user),
            'portal' => $portal,
            'isSme' => $isSme,
            'sections' => collect(KycFields::sections($user))->map(fn ($fields, string $section) => [
                'key' => $section,
                'title' => self::TITLES[$section],
                'rows' => KycFields::rows($user, $section),
                'editUrl' => route("{$portal}.kyc.edit", $section),
            ])->values(),
            'documents' => self::documentRows($user, $pending),
            'documentsUrl' => route("{$portal}.kyc.edit", 'documents'),
            'pending' => $pending ? self::pendingProps($user, $pending) : null,
            'lastDecision' => self::lastDecision($user),
            'confirmUrl' => route("{$portal}.kyc.confirm"),
            'maxBytes' => KycDocument::MAX_KILOBYTES * 1024,
            'tooLargeMessage' => StoreKycDocumentRequest::TOO_LARGE,
        ]);
    }

    public function edit(Request $request, string $section): Response|RedirectResponse
    {
        $user = self::user($request);
        if ($redirect = self::unlessVerified($user)) {
            return $redirect;
        }
        abort_unless($section === 'documents' || array_key_exists($section, KycFields::sections($user)), 404);
        $portal = $user->portalPrefix();
        $pending = $user->pendingKycUpdate;

        return Inertia::render('Kyc/Edit', [
            'section' => $section,
            'title' => self::TITLES[$section],
            'portal' => $portal,
            'isSme' => $user->isSme(),
            // The form starts from what the user has already proposed, if anything, so editing
            // again continues the same update rather than starting over.
            'values' => $section === 'documents' ? null : self::formValues($user, $section, $pending),
            'pendingFields' => array_keys($pending?->changeList() ?? []),
            'saveUrl' => route("{$portal}.kyc.update", $section),
            'backUrl' => ($returnTo = ReturnUrl::sanitize($request->query(ReturnUrl::PARAM))) ?? route("{$portal}.kyc.show"),
            // Opened from the financing request form (PB-54): a way back there.
            'backLabel' => $returnTo ? 'Back to your financing request' : 'Back to Update KYC',
            ...match ($section) {
                KycFields::DETAILS => ['sectors' => self::options(BorrowerProfile::SECTORS), 'latestBirthDate' => Age::latestAdultBirthDate()],
                KycFields::ADDRESS => ['atolls' => Atoll::options()],
                KycFields::FINANCES => [
                    // PB-17: what investors will see on the campaign page, and what they never see.
                    'investorDisclosure' => InvestorDisclosure::forBorrower($user->isSme()),
                    'housing' => self::options(CampaignFinancials::HOUSING),
                    'employmentYears' => array_map(
                        fn (int $years) => ['value' => (string) $years, 'label' => CampaignFinancials::employmentLabel($years)],
                        range(0, CampaignFinancials::MAX_EMPLOYMENT_YEARS),
                    ),
                ],
                'documents' => [
                    'slots' => self::documentRows($user, $pending),
                    'uploadUrl' => route("{$portal}.kyc.documents.upload"),
                    'maxBytes' => KycDocument::MAX_KILOBYTES * 1024,
                    'tooLargeMessage' => StoreKycDocumentRequest::TOO_LARGE,
                ],
                default => [],
            },
        ]);
    }

    public function update(Request $request, string $section, KycUpdateService $kyc): RedirectResponse
    {
        $user = self::user($request);
        abort_unless(array_key_exists($section, KycFields::sections($user)), 404);

        // Resolving a form request from the container runs its authorisation and validation.
        $values = match ($section) {
            KycFields::DETAILS => app(KycBorrowerDetailsRequest::class)->profileData(),
            KycFields::ADDRESS => app(KycAddressRequest::class)->addressData(),
            KycFields::FINANCES => app(KycFinancesRequest::class)->financialData(),
            KycFields::BUSINESS => app(KycBusinessRequest::class)->businessData(),
        };

        $result = $kyc->propose($user, $section, $values);

        $message = match (true) {
            $result['reviewed'] !== [] => 'Your changes have been sent for review. Your verified details stay in force until an administrator approves them.',
            $result['immediate'] !== [] => 'Your phone number has been updated.',
            $result['update'] === null => 'Nothing to review: these are your verified details.',
            default => 'Your changes have been saved.',
        };

        return to_route($user->portalPrefix().'.kyc.show')->with('status', $message);
    }

    public function uploadDocument(KycDocumentRequest $request, KycUpdateService $kyc): RedirectResponse
    {
        $user = self::user($request);
        $type = $request->validated('document_type');
        $kyc->addDocument($user, $request->stagedFile('upload', $type), $type);

        return to_route($user->portalPrefix().'.kyc.edit', 'documents')
            ->with('status', ($type === KycDocument::TYPE_CREDIT_REPORT ? CreditReports::RECEIVED : DocumentSlots::labelFor($user, $type).' uploaded').'. It is checked with your other changes; your verified document stays in force until then.');
    }

    /**
     * PB-69: Remove on a new file waiting in the KYC update, before an administrator decides it.
     */
    public function removeDocument(Request $request, KycDocument $document, KycUpdateService $kyc): RedirectResponse
    {
        $user = self::user($request);
        abort_unless($document->user_id === $user->id, 404);
        $kyc->withdrawDocument($user, $document);

        return to_route($user->portalPrefix().'.kyc.edit', 'documents');
    }

    public function confirm(KycConfirmRequest $request, KycUpdateService $kyc): RedirectResponse
    {
        $user = self::user($request);
        $update = $kyc->confirm($user, $user->borrowerProfile?->isSme() ? $request->stagedFile('file', KycDocument::TYPE_BANK_STATEMENT) : null);

        return to_route($user->portalPrefix().'.kyc.show')->with('status', $update === null
            ? 'Thank you. Your details are confirmed, and your next review is due on '.KycReview::dueDate($user->fresh())->format('j F Y').'.'
            : 'Thank you. Your bank statements have been sent for review; your review renews once an administrator approves them.');
    }

    /**
     * Update KYC is for verified accounts; anyone else is still in account setup.
     */
    private static function unlessVerified(User $user): ?RedirectResponse
    {
        return $user->status === 'verified' ? null : to_route($user->portalPrefix().'.onboarding');
    }

    /**
     * @return array<string, string>
     */
    private static function formValues(User $user, string $section, ?KycUpdate $pending): array
    {
        $profile = KycFields::profile($user);
        $changes = $pending?->changeList() ?? [];
        $values = [];
        foreach (KycFields::sections($user)[$section] as $field) {
            $value = array_key_exists($field, $changes) ? $changes[$field]['new'] : KycFields::current($user, $field, $profile);
            $values[$field] = $value === null ? '' : (string) $value;
        }
        if ($section === KycFields::ADDRESS) {
            $islandId = $values['island_id'] ?? '';
            $values['atoll_id'] = $islandId === '' ? '' : (string) Island::find((int) $islandId)?->atoll_id;
        }

        return $values;
    }

    /**
     * @return array<string, mixed>
     */
    private static function pendingProps(User $user, KycUpdate $pending): array
    {
        return [
            'kind' => $pending->kind,
            'submittedAt' => $pending->submitted_at->toIso8601String(),
            'changes' => collect($pending->changeList())->map(fn (array $change, string $field) => [
                'label' => KycFields::label($field),
                'old' => KycFields::display($field, $change['old']),
                'new' => KycFields::display($field, $change['new']),
                'mono' => KycFields::isMono($field),
            ])->values(),
            'documents' => KycDocument::whereIn('id', $pending->documentIds())->whereNull('replaced_at')->get()
                ->map(fn (KycDocument $document) => [
                    ...$document->toListItem(),
                    'type_label' => DocumentSlots::labelFor($user, $document->document_type),
                ])->values(),
        ];
    }

    /**
     * Each slot with its verified document and, if one is waiting with the update, the new one.
     *
     * @return list<array<string, mixed>>
     */
    private static function documentRows(User $user, ?KycUpdate $pending): array
    {
        $waiting = $pending
            ? KycDocument::where('kyc_update_id', $pending->id)->whereNull('replaced_at')->get()->keyBy('document_type')
            : collect();

        // PB-69: a new file in an update of changed details can be removed until it is decided.
        $removable = $pending?->kind === KycUpdate::KIND_UPDATE;

        return array_map(function (array $slot) use ($waiting, $removable, $user) {
            $document = $waiting->get($slot['type']);
            $item = $document?->toListItem();
            if ($item !== null && $removable) {
                $item['removeUrl'] = route($user->portalPrefix().'.kyc.documents.remove', $document);
            }

            return [...$slot, 'pendingDocument' => $item];
        }, DocumentSlots::forPage($user));
    }

    /**
     * The latest decided update, if it was decided in the last 30 days, so a rejection's reason
     * is shown where the user will look for it.
     *
     * @return array<string, mixed>|null
     */
    private static function lastDecision(User $user): ?array
    {
        $last = $user->kycUpdates()->where('status', '!=', KycUpdate::STATUS_PENDING)
            ->where('reviewed_at', '>=', now()->subDays(30))->first();

        return $last ? [
            'status' => $last->status,
            'reason' => $last->reason,
            'reviewedAt' => $last->reviewed_at->toIso8601String(),
        ] : null;
    }

    private static function user(Request $request): User
    {
        return $request->user()->unsetRelations()->load(['borrowerProfile', 'investorProfile', 'kycDocuments', 'pendingKycUpdate']);
    }

    /**
     * @param  array<string, string>  $labels
     * @return list<array{value: string, label: string}>
     */
    private static function options(array $labels): array
    {
        return array_map(fn ($value, $label) => ['value' => $value, 'label' => $label], array_keys($labels), $labels);
    }
}
