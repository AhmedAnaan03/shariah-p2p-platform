<?php

namespace Tests\Feature\Onboarding;

use App\Http\Requests\Uploads\StageUploadRequest;
use App\Models\BorrowerProfile;
use App\Models\KycDocument;
use App\Models\StagedUpload;
use App\Models\User;
use App\Services\KycDocumentStore;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesOnboardedUsers;
use Tests\Concerns\MakesKycFiles;
use Tests\TestCase;

/**
 * PB-53: fixed document slots per kind of user. Each slot shows what it needs, holds one
 * current document, can be replaced, and nothing outside the slots can be uploaded. The
 * existing privacy and encryption still apply (KycDocumentUploadTest, KycDocumentAccessTest).
 */
class DocumentSlotsTest extends TestCase
{
    use CreatesOnboardedUsers, MakesKycFiles, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(KycDocumentStore::DISK);
    }

    /**
     * ACCOUNTS-1: 'individual' (identity only, whichever sides they will use) or 'sme'.
     */
    private function userAtDocuments(string $kind): User
    {
        if ($kind === 'sme') {
            $user = User::factory()->sme()->create();
            BorrowerProfile::factory()->for($user)->create();

            return $user;
        }

        $user = User::factory()->individual()->create();
        BorrowerProfile::factory()->individual()->withoutFinances()->for($user)->create();

        return $user;
    }

    private function upload(User $user, string $type, ?string $name = null)
    {
        $portal = $user->portalPrefix();

        // PB-69: the file uploads when chosen, then the slot saves it by its id.
        $this->actingAs($user);
        // A type that is no slot at all uploads as a national ID, so it is the slot that refuses it.
        $purpose = in_array($type, StageUploadRequest::purposes(), true) ? $type : 'national_id';
        $upload = $this->staged($this->pdfFile($name ?? "{$type}.pdf"), $purpose);

        return $this->from("/{$portal}/onboarding/documents")
            ->post("/{$portal}/onboarding/documents", ['document_type' => $type, 'upload' => $upload]);
    }

    /**
     * [kind of user, URL prefix, slots in order, first slot's label]
     *
     * @return array<string, array{0: string, 1: string, 2: list<string>, 3: string}>
     */
    public static function slotsByKind(): array
    {
        return [
            // The salary slip comes with Apply for financing, after verification (ACCOUNTS-1).
            'Individual' => ['individual', 'individual', ['national_id', 'proof_of_address'], 'National ID card'],
            // PB-69: and the owner or director's MMA credit report.
            'SME' => ['sme', 'borrower', ['national_id', 'business_registration', 'proof_of_address', 'financial_statement', 'bank_statement', 'credit_report'], 'National ID card'],
        ];
    }

    #[DataProvider('slotsByKind')]
    public function test_each_kind_of_user_gets_its_own_fixed_slots_with_what_each_needs(string $kind, string $prefix, array $types, string $firstLabel): void
    {
        $user = $this->userAtDocuments($kind);

        $this->actingAs($user)->get("/{$prefix}/onboarding/documents")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Onboarding/Documents')
                ->where('slots', fn ($slots) => collect($slots)->pluck('type')->all() === $types)
                ->where('slots.0.label', $firstLabel)
                ->where('slots', fn ($slots) => collect($slots)->every(fn ($slot) => $slot['description'] !== '' && $slot['document'] === null))
            );
    }

    public function test_an_sme_slot_says_what_the_business_must_upload(): void
    {
        $this->actingAs($this->userAtDocuments('sme'))->get('/borrower/onboarding/documents')
            ->assertInertia(fn (Assert $page) => $page
                ->where('slots.1.label', 'Business registration certificate')
                ->where('slots.2.label', 'Proof of business address')
                ->where('slots.3.label', 'Financial statement')
            );
    }

    /**
     * Uploads outside the user's slots: [kind of user, document type].
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function extraUploads(): array
    {
        return [
            'individual uploads a business registration' => ['individual', 'business_registration'],
            'individual uploads a financial statement' => ['individual', 'financial_statement'],
            'individual uploads a salary slip in onboarding' => ['individual', 'salary_slip'],
            "anyone uploads 'other'" => ['sme', 'other'],
            // PB-69: an SME gives its credit report in onboarding; an Individual with Apply for financing.
            'individual uploads a credit report in onboarding' => ['individual', 'credit_report'],
            'an unknown type' => ['individual', 'passport'],
        ];
    }

    #[DataProvider('extraUploads')]
    public function test_no_upload_is_possible_outside_the_slots(string $kind, string $type): void
    {
        $user = $this->userAtDocuments($kind);

        $this->upload($user, $type)
            ->assertSessionHasErrors(['document_type' => 'Upload into one of the document slots shown. Other documents are not needed.']);

        $this->assertSame(0, KycDocument::count());
        // The file waits as an unsent upload (deleted after 24 hours), never as a document.
        $this->assertSame(StagedUpload::pluck('storage_path')->all(), Storage::disk(KycDocumentStore::DISK)->allFiles());
    }

    public function test_a_filled_slot_shows_its_file_with_a_link_to_view_it(): void
    {
        $user = $this->userAtDocuments('individual');
        $this->upload($user, 'national_id', 'my-id.pdf')
            ->assertRedirect('/individual/onboarding/documents')
            ->assertSessionHas('status', 'National ID card uploaded.');

        $document = KycDocument::sole();
        $this->actingAs($user)->get('/individual/onboarding/documents')
            ->assertInertia(fn (Assert $page) => $page
                ->where('slots.0.document.id', $document->id)
                ->where('slots.0.document.original_name', 'my-id.pdf')
                ->where('slots.0.document.url', route('documents.show', $document))
                ->missing('slots.0.document.storage_path')
            );
        $this->actingAs($user)->get(route('documents.show', $document))->assertOk();
    }

    public function test_replace_puts_the_new_file_in_the_slot_and_deletes_a_draft(): void
    {
        $user = $this->userAtDocuments('individual');
        $this->upload($user, 'national_id', 'blurred.pdf');
        $old = KycDocument::sole();

        $this->upload($user, 'national_id', 'sharp.pdf')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'National ID card replaced.');

        // PB-69: never sent for verification, so nothing of it is kept.
        $this->assertNull(KycDocument::find($old->id), 'A draft that was replaced is deleted.');
        Storage::disk(KycDocumentStore::DISK)->assertMissing($old->storage_path);
        $this->assertSame(1, KycDocument::where('user_id', $user->id)->count());

        $current = $user->fresh()->kycDocuments;
        $this->assertCount(1, $current);
        $this->assertSame('sharp.pdf', $current->sole()->original_name);
        $this->assertSame('pending', $current->sole()->status);
    }

    public function test_a_document_sent_for_verification_is_kept_when_replaced(): void
    {
        $user = $this->userAtDocuments('individual');
        $this->upload($user, 'national_id', 'blurred.pdf');
        $old = KycDocument::sole();
        $user->forceFill(['verification_submitted_at' => now()->addSecond()])->save();
        $this->travel(5)->seconds();

        $this->upload($user, 'national_id', 'sharp.pdf')->assertSessionHasNoErrors();

        $old->refresh();
        $this->assertNotNull($old->replaced_at, 'A sent document is marked replaced, not deleted, for the record.');
        Storage::disk(KycDocumentStore::DISK)->assertExists($old->storage_path);
        $this->assertSame('sharp.pdf', $user->fresh()->kycDocuments->sole()->original_name);
    }

    public function test_a_rejected_document_can_be_replaced(): void
    {
        $user = $this->onboardedBorrower(['status' => 'rejected']);
        $user->kycDocuments()->where('document_type', 'national_id')->update(['status' => 'rejected', 'rejection_reason' => 'Blurred.']);

        $this->upload($user, 'national_id', 'new-id.pdf')->assertSessionHasNoErrors();

        $current = $user->fresh()->kycDocuments->firstWhere('document_type', 'national_id');
        $this->assertSame('new-id.pdf', $current->original_name);
        $this->assertSame('pending', $current->status);
    }

    public function test_the_replacement_is_encrypted_on_disk_like_every_upload(): void
    {
        $user = $this->userAtDocuments('individual');
        $this->upload($user, 'proof_of_address');
        $this->upload($user, 'proof_of_address');

        foreach (KycDocument::all() as $document) {
            $onDisk = Storage::disk(KycDocumentStore::DISK)->get($document->storage_path);
            $this->assertStringNotContainsString('%PDF', $onDisk);
            $this->assertStringStartsWith('%PDF', Crypt::decryptString($onDisk));
        }
    }

    public function test_the_database_refuses_two_current_documents_in_one_slot(): void
    {
        $user = $this->userAtDocuments('individual');
        KycDocument::factory()->for($user)->ofType('national_id')->create();

        $this->expectException(QueryException::class);
        KycDocument::factory()->for($user)->ofType('national_id')->create();
    }

    public function test_replaced_documents_and_credit_reports_do_not_take_a_slot(): void
    {
        $user = $this->userAtDocuments('individual');
        KycDocument::factory()->for($user)->ofType('national_id')->create(['replaced_at' => now()->subDay()]);
        KycDocument::factory()->for($user)->ofType('national_id')->create(['replaced_at' => now()->subHour()]);
        KycDocument::factory()->for($user)->ofType('national_id')->create();

        $this->assertSame(3, KycDocument::where('user_id', $user->id)->count());
        $this->assertCount(1, $user->fresh()->kycDocuments);
    }

    public function test_continue_needs_every_slot_filled(): void
    {
        $user = $this->userAtDocuments('individual');
        $this->upload($user, 'national_id');

        $this->actingAs($user)->from('/individual/onboarding/documents')->put('/individual/onboarding/documents')
            ->assertRedirect('/individual/onboarding/documents')
            ->assertSessionHasErrors(['documents' => 'Upload every document before you continue. Still needed: Proof of address.']);

        $this->upload($user, 'proof_of_address');
        $this->actingAs($user)->put('/individual/onboarding/documents')->assertRedirect('/individual/onboarding/review');
    }

    public function test_an_sme_that_has_not_declared_its_business_figures_goes_back_to_the_finance_step(): void
    {
        // ACCOUNTS-1: the type can no longer be switched in the wizard (it is the account type),
        // but an SME without its business figures still can't pass the finance step (PB-62).
        $user = $this->onboardedBorrower(submitted: false, sme: true);
        $user->borrowerProfile->update(array_fill_keys(BorrowerProfile::BUSINESS_FIGURE_FIELDS, null));

        $this->actingAs($user)->get('/borrower/onboarding')->assertRedirect('/borrower/onboarding/finances');
        $user->borrowerProfile->update(['monthly_profit' => 20_000, 'revenue_latest_year' => 500_000, 'revenue_previous_year' => 450_000, 'monthly_business_commitments' => 0, 'employees' => 4, 'is_franchise' => false]);

        $this->actingAs($user)->get('/borrower/onboarding')->assertRedirect('/borrower/onboarding/review');
        $this->actingAs($user)->get('/borrower/onboarding/documents')
            ->assertInertia(fn (Assert $page) => $page->has('slots', 6));
    }
}
