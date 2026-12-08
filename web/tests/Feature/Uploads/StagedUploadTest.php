<?php

namespace Tests\Feature\Uploads;

use App\Http\Requests\Kyc\StoreKycDocumentRequest;
use App\Http\Requests\Uploads\StageUploadRequest;
use App\Jobs\CheckCreditReport;
use App\Models\BorrowerProfile;
use App\Models\CreditReportCheck;
use App\Models\KycDocument;
use App\Models\KycUpdate;
use App\Models\StagedUpload;
use App\Models\User;
use App\Rules\StagedFile;
use App\Services\KycDocumentStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MakesKycFiles;
use Tests\TestCase;

/**
 * PB-69 (hand-test fix): one upload behaviour everywhere. A chosen file is uploaded at once
 * (POST /uploads) and waits as a StagedUpload; its owner can view and remove it; the form's
 * submission turns it into a document. A removed or replaced file leaves nothing behind (no file,
 * no credit report check), and a file whose form was never sent is deleted after 24 hours.
 */
class StagedUploadTest extends TestCase
{
    use MakesKycFiles, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(KycDocumentStore::DISK);
        // The checks' job talks to the risk service; here only their rows matter.
        Queue::fake();
    }

    private function disk()
    {
        return Storage::disk(KycDocumentStore::DISK);
    }

    /** A verified Individual who can apply for financing. */
    private function applicant(): User
    {
        $user = User::factory()->investor()->verified()->create();
        BorrowerProfile::factory()->individual()->withoutFinances()->for($user)->create();

        return $user;
    }

    private function application(array $files): array
    {
        return ['monthly_income' => '32000', 'monthly_debt_repayments' => '1000', 'employment_years' => '6', 'housing' => 'rent',
            'open_credit_lines' => '2', 'late_payments_2y' => '0', 'public_records' => '0', ...$files];
    }

    /** An SME at the documents step of account setup (its slots include the credit report). */
    private function smeInSetup(): User
    {
        $user = User::factory()->sme()->create();
        BorrowerProfile::factory()->for($user)->create();

        return $user;
    }

    // ---- Uploading -----------------------------------------------------------------------------

    public function test_tc_69_u01_choosing_a_file_uploads_it_at_once_encrypted(): void
    {
        $user = $this->applicant();

        $response = $this->actingAs($user)->postJson('/uploads', ['purpose' => 'salary_slip', 'file' => $this->pdfFile('slips.pdf')])
            ->assertCreated()
            ->assertJsonStructure(['id', 'name', 'size', 'type', 'url'])
            ->assertJson(['name' => 'slips.pdf', 'type' => 'PDF']);

        $upload = StagedUpload::sole();
        $this->assertSame($response->json('id'), $upload->id);
        $this->assertSame([$user->id, 'salary_slip', 'application/pdf'], [$upload->user_id, $upload->purpose, $upload->mime_type]);
        $this->assertStringStartsWith('%PDF', Crypt::decryptString($this->disk()->get($upload->storage_path)));
        $this->assertStringNotContainsString('%PDF', $this->disk()->get($upload->storage_path));
        $this->assertSame(0, KycDocument::count(), 'Not a document until the form is sent.');
        $this->assertArrayNotHasKey('storage_path', $response->json());
    }

    /**
     * Blank and invalid uploads: [purpose, file maker and arguments, field, message].
     *
     * @return array<string, array{0: string, 1: ?array, 2: string, 3: string}>
     */
    public static function refusedUploads(): array
    {
        return [
            'TC-69-U02 no file' => ['salary_slip', null, 'file', 'Choose a file to upload.'],
            'TC-69-U03 one byte over 5 MB' => ['salary_slip', ['pdfFile', 'big.pdf', 5 * 1024 * 1024 + 1], 'file', StoreKycDocumentRequest::TOO_LARGE],
            'TC-69-U04 a Word document' => ['salary_slip', ['fileWithContent', 'slips.docx', "PK\x03\x04 word"], 'file', StoreKycDocumentRequest::WRONG_TYPE],
            'TC-69-U05 PHP code named .pdf' => ['national_id', ['fileWithContent', 'id.pdf', '<?php echo 1;'], 'file', StoreKycDocumentRequest::WRONG_TYPE],
            'TC-69-U06 a credit report as a photo' => ['credit_report', ['jpgFile', 'report.jpg'], 'file', StoreKycDocumentRequest::CREDIT_REPORT_PDF],
            'TC-69-U07 a slot that does not exist' => ['passport', ['pdfFile'], 'purpose', 'Upload into one of the document slots shown.'],
            'TC-69-U08 no slot' => ['', ['pdfFile'], 'purpose', 'Upload into one of the document slots shown.'],
        ];
    }

    #[DataProvider('refusedUploads')]
    public function test_a_refused_upload_stores_nothing(string $purpose, ?array $file, string $field, string $message): void
    {
        $data = ['purpose' => $purpose];
        if ($file !== null) {
            $data['file'] = $this->{$file[0]}(...array_slice($file, 1));
        }

        $this->actingAs($this->applicant())->postJson('/uploads', $data)->assertUnprocessable()->assertJsonValidationErrors([$field => $message]);

        $this->assertSame(0, StagedUpload::count());
        $this->assertSame([], $this->disk()->allFiles());
    }

    public function test_tc_69_u09_a_guest_cannot_upload_view_or_remove(): void
    {
        $upload = $this->actingAs($this->applicant())->postJson('/uploads', ['purpose' => 'salary_slip', 'file' => $this->pdfFile()])->json('id');
        auth()->logout();

        $this->post('/uploads', ['purpose' => 'salary_slip', 'file' => $this->pdfFile()])->assertRedirect('/login');
        $this->get("/uploads/{$upload}")->assertRedirect('/login');
        $this->delete("/uploads/{$upload}")->assertRedirect('/login');
        $this->assertSame(1, StagedUpload::count());
    }

    public function test_tc_69_u10_only_its_owner_can_view_or_remove_an_upload(): void
    {
        $owner = $this->applicant();
        $id = $this->actingAs($owner)->postJson('/uploads', ['purpose' => 'salary_slip', 'file' => $this->pdfFile('slips.pdf')])->json('id');

        $this->actingAs($owner)->get("/uploads/{$id}")->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private');

        foreach ([User::factory()->investor()->verified()->create(), User::factory()->admin()->create()] as $other) {
            $this->actingAs($other)->get("/uploads/{$id}")->assertNotFound();
            $this->actingAs($other)->delete("/uploads/{$id}")->assertNotFound();
        }
        $this->assertSame(1, StagedUpload::count());
    }

    public function test_tc_69_u11_remove_deletes_the_file_from_storage(): void
    {
        $user = $this->applicant();
        $id = $this->actingAs($user)->postJson('/uploads', ['purpose' => 'credit_report', 'file' => $this->pdfFile('SAMPLE-credit-report.pdf')])->json('id');
        $path = StagedUpload::sole()->storage_path;

        $this->actingAs($user)->deleteJson("/uploads/{$id}")->assertNoContent();

        $this->assertSame(0, StagedUpload::count());
        $this->disk()->assertMissing($path);
        $this->assertSame(0, CreditReportCheck::count());
    }

    public function test_tc_69_u12_at_most_20_files_wait_at_once(): void
    {
        $user = $this->applicant();
        StagedUpload::query()->insert(collect(range(1, StageUploadRequest::MAX_WAITING))->map(fn ($n) => [
            'id' => (string) str()->ulid(), 'user_id' => $user->id, 'purpose' => 'salary_slip', 'original_name' => "{$n}.pdf",
            'storage_path' => "{$user->id}/{$n}.pdf", 'mime_type' => 'application/pdf', 'size_bytes' => 10, 'created_at' => now(), 'updated_at' => now(),
        ])->all());

        $this->actingAs($user)->postJson('/uploads', ['purpose' => 'salary_slip', 'file' => $this->pdfFile()])
            ->assertJsonValidationErrors(['file' => StageUploadRequest::TOO_MANY]);
    }

    // ---- Sending the form ------------------------------------------------------------------------

    public function test_tc_69_u13_only_the_credit_report_in_the_slot_when_the_form_is_sent_is_checked(): void
    {
        $user = $this->applicant();
        $this->actingAs($user);
        $slip = $this->staged($this->pdfFile('slips.pdf'), 'salary_slip');
        // The first report is replaced before the form is sent: the page deletes it once the
        // new one is up, as Replace does.
        $first = $this->staged($this->pdfFile('SAMPLE-old-report.pdf'), 'credit_report');
        $second = $this->staged($this->pdfFile('SAMPLE-new-report.pdf'), 'credit_report');
        $this->deleteJson("/uploads/{$first}")->assertNoContent();
        $this->assertSame(0, CreditReportCheck::count(), 'Nothing is checked before the form is sent.');

        $this->post('/individual/apply-for-financing', $this->application(['salary_slip' => $slip, 'credit_report' => $second]))->assertSessionHasNoErrors();

        $report = KycDocument::where('document_type', 'credit_report')->sole();
        $this->assertSame('SAMPLE-new-report.pdf', $report->original_name);
        $this->assertSame($report->id, CreditReportCheck::sole()->kyc_document_id, 'One check, on the file that was sent.');
        Queue::assertPushed(CheckCreditReport::class, 1);
        // No orphans: exactly the two documents' files are on disk, and no upload is waiting.
        $this->assertSame(0, StagedUpload::count());
        $this->assertEqualsCanonicalizing(KycDocument::pluck('storage_path')->all(), $this->disk()->allFiles());
    }

    public function test_tc_69_u14_a_required_slot_is_still_required_by_the_server(): void
    {
        $user = $this->applicant();
        $this->actingAs($user);

        $this->post('/individual/apply-for-financing', $this->application(['salary_slip' => '', 'credit_report' => null]))
            ->assertSessionHasErrors(['salary_slip' => 'Upload your salary slips for the last 3 months.', 'credit_report' => 'Upload your MMA credit report.']);
        $this->assertSame(0, KycUpdate::count());
    }

    /**
     * An id the form must not take: [whose upload, uploaded for, what happened to it].
     *
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function refusedIds(): array
    {
        return [
            "TC-69-U15 another user's upload" => ['other', 'credit_report', 'kept'],
            'TC-69-U16 an upload for another slot' => ['own', 'salary_slip', 'kept'],
            'TC-69-U17 an upload that was removed' => ['own', 'credit_report', 'removed'],
            'TC-69-U18 an upload older than 24 hours, deleted' => ['own', 'credit_report', 'pruned'],
            'TC-69-U19 not an id at all' => ['none', 'credit_report', 'kept'],
        ];
    }

    #[DataProvider('refusedIds')]
    public function test_the_form_takes_only_the_users_own_upload_for_that_slot(string $whose, string $purpose, string $fate): void
    {
        $user = $this->applicant();
        $uploader = $whose === 'other' ? $this->applicant() : $user;
        $this->actingAs($uploader);
        $report = $whose === 'none' ? '../../etc/passwd' : $this->staged($this->pdfFile('SAMPLE-credit-report.pdf'), $purpose);
        if ($fate === 'removed') {
            $this->deleteJson("/uploads/{$report}");
        }
        if ($fate === 'pruned') {
            $this->travel(25)->hours();
            $this->artisan('uploads:prune')->assertSuccessful();
        }

        $this->actingAs($user);
        $slip = $this->staged($this->pdfFile('slips.pdf'), 'salary_slip');
        $this->post('/individual/apply-for-financing', $this->application(['salary_slip' => $slip, 'credit_report' => $report]))
            ->assertSessionHasErrors(['credit_report' => StagedFile::GONE]);

        $this->assertSame(0, KycDocument::count());
        $this->assertSame(0, CreditReportCheck::count());
    }

    // ---- Account setup: documents not yet sent for verification ---------------------------------

    public function test_tc_69_u20_replacing_a_credit_report_in_setup_leaves_no_file_or_check_behind(): void
    {
        $user = $this->smeInSetup();
        $this->actingAs($user);
        foreach (['SAMPLE-first.pdf', 'SAMPLE-second.pdf'] as $name) {
            $this->post('/borrower/onboarding/documents', ['document_type' => 'credit_report', 'upload' => $this->staged($this->pdfFile($name), 'credit_report')])
                ->assertSessionHasNoErrors();
        }

        $report = KycDocument::where('document_type', 'credit_report')->sole();
        $this->assertSame('SAMPLE-second.pdf', $report->original_name);
        $this->assertSame($report->id, CreditReportCheck::sole()->kyc_document_id, "The first report's check went with it.");
        $this->assertSame([$report->storage_path], $this->disk()->allFiles());
    }

    public function test_tc_69_u21_remove_in_setup_deletes_the_document_its_check_and_its_file(): void
    {
        $user = $this->smeInSetup();
        $this->actingAs($user);
        $this->post('/borrower/onboarding/documents', ['document_type' => 'credit_report', 'upload' => $this->staged($this->pdfFile('SAMPLE-report.pdf'), 'credit_report')]);
        $report = KycDocument::sole();

        // Someone else can't, and gets no hint it exists.
        $this->actingAs($this->smeInSetup())->delete("/borrower/onboarding/documents/{$report->id}")->assertNotFound();

        $this->actingAs($user)->delete("/borrower/onboarding/documents/{$report->id}")->assertRedirect('/borrower/onboarding/documents');

        $this->assertSame(0, KycDocument::count());
        $this->assertSame(0, CreditReportCheck::count());
        $this->assertSame([], $this->disk()->allFiles());
        $this->assertNull(CreditReportCheck::find($report->id));
    }

    public function test_tc_69_u22_a_document_sent_for_verification_can_be_replaced_but_not_removed(): void
    {
        $user = $this->smeInSetup();
        $this->actingAs($user);
        $this->post('/borrower/onboarding/documents', ['document_type' => 'national_id', 'upload' => $this->staged($this->pdfFile('id.pdf'), 'national_id')]);
        $document = KycDocument::sole();
        $user->forceFill(['verification_submitted_at' => now()->addSecond()])->save();
        $this->travel(5)->seconds();

        $this->delete("/borrower/onboarding/documents/{$document->id}")
            ->assertSessionHasErrors(['upload' => 'This document was sent for verification, so it can only be replaced.']);

        $this->assertModelExists($document);
        $this->disk()->assertExists($document->storage_path);
    }

    public function test_tc_69_u23_a_verified_accounts_documents_are_locked(): void
    {
        $user = User::factory()->sme()->verified()->create();
        BorrowerProfile::factory()->for($user)->create();
        $document = KycDocument::factory()->for($user)->ofType('national_id')->create(['status' => 'approved']);

        $this->actingAs($user)->delete("/borrower/onboarding/documents/{$document->id}")->assertRedirect();
        $this->assertModelExists($document);
    }

    // ---- Update KYC: a new file waiting for review -----------------------------------------------

    public function test_tc_69_u24_a_waiting_file_in_update_kyc_can_be_removed_until_it_is_decided(): void
    {
        $user = User::factory()->borrower()->verified()->create();
        BorrowerProfile::factory()->individual()->for($user)->create();
        $verified = KycDocument::factory()->for($user)->ofType('proof_of_address')->create(['status' => 'approved']);
        $this->actingAs($user);
        $this->post('/individual/kyc/documents', ['document_type' => 'proof_of_address', 'upload' => $this->staged($this->pdfFile('new-bill.pdf'), 'proof_of_address')])
            ->assertSessionHasNoErrors();
        $waiting = KycDocument::where('kyc_update_id', KycUpdate::sole()->id)->sole();

        $this->delete("/individual/kyc/documents/{$waiting->id}")->assertRedirect('/individual/kyc/documents');

        $this->assertNull(KycDocument::find($waiting->id));
        $this->disk()->assertMissing($waiting->storage_path);
        $this->assertSame(0, KycUpdate::count(), 'With nothing left to review, the update is withdrawn.');
        $this->assertModelExists($verified);
        $this->assertDatabaseHas('audit_logs', ['action' => 'kyc.document_withdrawn']);
    }

    public function test_tc_69_u25_a_financing_applications_files_cannot_be_removed(): void
    {
        $user = $this->applicant();
        $this->actingAs($user);
        $this->post('/individual/apply-for-financing', $this->application([
            'salary_slip' => $this->staged($this->pdfFile('slips.pdf'), 'salary_slip'),
            'credit_report' => $this->staged($this->pdfFile('SAMPLE-credit-report.pdf'), 'credit_report'),
        ]))->assertSessionHasNoErrors();
        $report = KycDocument::where('document_type', 'credit_report')->sole();

        $this->delete("/individual/kyc/documents/{$report->id}")->assertSessionHasErrors('upload');

        $this->assertModelExists($report);
        $this->assertSame(1, CreditReportCheck::count());
    }

    // ---- Abandoned forms -------------------------------------------------------------------------

    public function test_tc_69_u26_files_from_forms_never_sent_are_deleted_after_24_hours(): void
    {
        $user = $this->applicant();
        $this->actingAs($user);
        $old = $this->staged($this->pdfFile('old.pdf'), 'salary_slip');
        $oldPath = StagedUpload::find($old)->storage_path;
        $this->travel(23)->hours();
        $recent = $this->staged($this->pdfFile('recent.pdf'), 'salary_slip');
        $this->travel(2)->hours();

        $this->artisan('uploads:prune')->expectsOutput('Unsent uploads deleted: 1.')->assertSuccessful();

        $this->assertNull(StagedUpload::find($old));
        $this->disk()->assertMissing($oldPath);
        $this->assertNotNull(StagedUpload::find($recent), 'Uploaded 2 hours ago: kept.');
        $this->disk()->assertExists(StagedUpload::find($recent)->storage_path);
    }

    public function test_tc_69_u27_a_check_queued_for_a_removed_report_is_dropped(): void
    {
        $this->assertTrue((new \ReflectionClass(CheckCreditReport::class))->getDefaultProperties()['deleteWhenMissingModels']);
    }

    public function test_tc_69_u28_a_document_made_from_an_upload_shares_its_file_and_a_failed_send_keeps_it(): void
    {
        $user = $this->applicant();
        $this->actingAs($user);
        $id = $this->staged($this->pdfFile('slips.pdf'), 'salary_slip');
        $upload = StagedUpload::find($id);

        // The send fails after the document was made (the transaction is rolled back): the
        // upload is back and its file is still there, to send again.
        try {
            \DB::transaction(function () use ($user, $upload) {
                app(KycDocumentStore::class)->store($user, $upload, KycDocument::TYPE_SALARY_SLIP);
                throw new \RuntimeException('Something failed after the document was made.');
            });
        } catch (\RuntimeException) {
        }
        $document = new KycDocument(['storage_path' => $upload->storage_path]);
        app(KycDocumentStore::class)->discard($document);

        $this->assertNotNull(StagedUpload::find($id));
        $this->disk()->assertExists($upload->storage_path);
        $this->assertSame(0, KycDocument::count());
    }

    public function test_tc_69_u29_an_upload_becomes_only_its_owners_document_of_its_type(): void
    {
        $owner = $this->applicant();
        $upload = StagedUpload::find($this->actingAs($owner)->staged($this->pdfFile(), 'salary_slip'));

        $this->expectException(\LogicException::class);
        app(KycDocumentStore::class)->store($this->applicant(), $upload, KycDocument::TYPE_SALARY_SLIP);
    }

    public function test_uploads_are_throttled_per_user(): void
    {
        $this->actingAs($this->applicant());
        for ($i = 0; $i < 30; $i++) {
            $this->postJson('/uploads', ['purpose' => 'salary_slip']);
        }
        $this->postJson('/uploads', ['purpose' => 'salary_slip'])->assertTooManyRequests();
    }
}
