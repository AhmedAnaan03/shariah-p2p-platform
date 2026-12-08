<?php

namespace Tests\Feature\Kyc;

use App\Http\Requests\Uploads\StageUploadRequest;
use App\Models\BorrowerProfile;
use App\Models\KycDocument;
use App\Models\StagedUpload;
use App\Models\User;
use App\Services\KycDocumentStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MakesKycFiles;
use Tests\TestCase;

/**
 * PB-09: documents upload to private storage; file type and size are validated. Since PB-53
 * uploads go into the onboarding wizard's document slots (DocumentSlotsTest covers the slots).
 * PB-69 (hand-test fix): the file is uploaded the moment it is chosen (POST /uploads, where the
 * type and size are checked), and the slot then saves it by its id; both steps run here.
 */
class KycDocumentUploadTest extends TestCase
{
    use MakesKycFiles, RefreshDatabase;

    private const TOO_LARGE = 'Files must be 5 MB or smaller.';

    private const WRONG_TYPE = 'Upload a PDF, JPG or PNG file.';

    protected function setUp(): void
    {
        parent::setUp();

        // A throwaway disk for each test, so real KYC files are never touched.
        Storage::fake(KycDocumentStore::DISK);
    }

    /**
     * An Individual who has reached the documents step: details and address saved.
     */
    private function borrower(): User
    {
        $borrower = User::factory()->individual()->create();
        BorrowerProfile::factory()->individual()->withoutFinances()->for($borrower)->create();

        return $borrower;
    }

    /**
     * Choose a file for a slot: it uploads, then the slot saves it. A file refused at upload
     * answers there (JSON, as the page reads it); otherwise the slot's answer. A slot name that
     * isn't one uploads as a national ID, so it is the slot that refuses it.
     */
    private function upload(User $user, ?UploadedFile $file, string $type = 'national_id')
    {
        $this->actingAs($user);
        $fields = ['document_type' => $type];
        if ($file !== null) {
            $purpose = in_array($type, StageUploadRequest::purposes(), true) ? $type : 'national_id';
            $staged = $this->postJson('/uploads', ['purpose' => $purpose, 'file' => $file]);
            if ($staged->status() !== 201) {
                return $staged;
            }
            $fields['upload'] = $staged->json('id');
        }

        return $this->from('/individual/onboarding/documents')->post('/individual/onboarding/documents', $fields);
    }

    /** Refused with this sentence: at upload (JSON) or by the slot (back to the step). */
    private function assertRefused($response, string $field, string $message): void
    {
        if ($response->status() === 422) {
            $response->assertJsonValidationErrors([$field => $message]);

            return;
        }
        $response->assertRedirect('/individual/onboarding/documents')->assertSessionHasErrors([$field => $message]);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function validFiles(): array
    {
        return [
            'PDF' => ['pdfFile', 'application/pdf', 'pdf'],
            'PNG' => ['pngFile', 'image/png', 'png'],
            'JPG' => ['jpgFile', 'image/jpeg', 'jpg'],
        ];
    }

    #[DataProvider('validFiles')]
    public function test_a_pdf_jpg_or_png_is_stored_on_the_private_disk(string $maker, string $mime, string $extension): void
    {
        $borrower = $this->borrower();
        $file = $this->{$maker}();

        $this->upload($borrower, $file)
            ->assertRedirect('/individual/onboarding/documents')
            ->assertSessionHas('status');

        $document = KycDocument::sole();
        $this->assertSame($borrower->id, $document->user_id);
        $this->assertSame('national_id', $document->document_type);
        $this->assertSame('pending', $document->status);
        $this->assertSame($mime, $document->mime_type, 'The type is detected from the content.');
        $this->assertSame($file->getSize(), $document->size_bytes);
        $this->assertSame($file->getClientOriginalName(), $document->original_name);

        // Random name in the owner's folder, with the extension of the real type.
        $this->assertMatchesRegularExpression("#^{$borrower->id}/[A-Za-z0-9]{40}\\.{$extension}$#", $document->storage_path);
        Storage::disk(KycDocumentStore::DISK)->assertExists($document->storage_path);
    }

    public function test_the_file_is_encrypted_on_disk(): void
    {
        $borrower = $this->borrower();
        $file = $this->pdfFile();
        $original = $file->getContent();

        $this->upload($borrower, $file);

        $onDisk = Storage::disk(KycDocumentStore::DISK)->get(KycDocument::sole()->storage_path);
        $this->assertNotSame($original, $onDisk);
        $this->assertStringNotContainsString('%PDF', $onDisk, 'The PDF header must not be readable on disk.');
        $this->assertSame($original, Crypt::decryptString($onDisk), 'Decrypting with APP_KEY gives back the original.');
    }

    public function test_the_disk_has_no_public_url_and_is_not_served(): void
    {
        $config = config('filesystems.disks.kyc');

        $this->assertArrayNotHasKey('url', $config);
        $this->assertFalse($config['serve']);
        $this->assertSame('private', $config['visibility']);
        $this->assertStringStartsNotWith(public_path(), $config['root']);
        $this->assertFalse(config('filesystems.disks.local.serve'), "Laravel's storage/{path} route must stay off.");
    }

    public function test_an_upload_exactly_5_mb_is_accepted(): void
    {
        $borrower = $this->borrower();

        $this->upload($borrower, $this->pdfFile('statement.pdf', 5 * 1024 * 1024))->assertSessionHasNoErrors();

        $this->assertSame(1, KycDocument::count());
    }

    /**
     * Blank and invalid uploads: [file maker and arguments, document type, field, message].
     *
     * @return array<string, array{0: ?array, 1: string, 2: string, 3: string}>
     */
    public static function invalidUploads(): array
    {
        return [
            'no file' => [null, 'national_id', 'upload', 'Choose a file to upload.'],
            'one byte over 5 MB' => [['pdfFile', 'big.pdf', 5 * 1024 * 1024 + 1], 'national_id', 'file', self::TOO_LARGE],
            'Word document' => [['fileWithContent', 'id.docx', "PK\x03\x04 word document"], 'national_id', 'file', self::WRONG_TYPE],
            'plain text' => [['fileWithContent', 'notes.txt', 'my id number is A123456'], 'national_id', 'file', self::WRONG_TYPE],
            'PHP code renamed to .pdf' => [['fileWithContent', 'id-card.pdf', "<?php system(\$_GET['c']);"], 'national_id', 'file', self::WRONG_TYPE],
            'HTML with script renamed to .png' => [['fileWithContent', 'id-card.png', '<!doctype html><script>alert(1)</script>'], 'national_id', 'file', self::WRONG_TYPE],
            'real PDF named .exe' => [['pdfFile', 'id-card.exe'], 'national_id', 'file', self::WRONG_TYPE],
            'blank document type' => [['pdfFile'], '', 'document_type', 'Choose which document you are uploading.'],
            'document type not on the list' => [['pdfFile'], 'passport', 'document_type', 'Upload into one of the document slots shown. Other documents are not needed.'],
            "'other' is not offered" => [['pdfFile'], 'other', 'document_type', 'Upload into one of the document slots shown. Other documents are not needed.'],
        ];
    }

    #[DataProvider('invalidUploads')]
    public function test_invalid_uploads_are_rejected_and_nothing_is_stored(?array $file, string $type, string $field, string $message): void
    {
        $borrower = $this->borrower();
        $upload = $file ? $this->{$file[0]}(...array_slice($file, 1)) : null;

        $this->assertRefused($this->upload($borrower, $upload, $type), $field, $message);

        $this->assertSame(0, KycDocument::count());
        // A file refused at upload is never stored; one the slot refused waits as an unsent
        // upload (deleted after 24 hours), never as a document.
        $this->assertSame(StagedUpload::pluck('storage_path')->all(), Storage::disk(KycDocumentStore::DISK)->allFiles());
        if ($field === 'file') {
            $this->assertSame([], Storage::disk(KycDocumentStore::DISK)->allFiles());
        }
    }

    public function test_a_file_php_refused_as_too_large_gets_the_size_message(): void
    {
        // What Laravel receives when the file is bigger than upload_max_filesize (10M).
        $borrower = $this->borrower();
        $refused = $this->fileWithContent('scan.pdf', '', UPLOAD_ERR_INI_SIZE);

        $this->assertRefused($this->upload($borrower, $refused), 'file', 'The file could not be uploaded. Files must be 5 MB or smaller.');
    }

    public function test_folder_parts_and_control_characters_are_removed_from_the_original_name(): void
    {
        $borrower = $this->borrower();

        $this->upload($borrower, $this->pdfFile("..\\..\\id\x07card.pdf"))->assertSessionHasNoErrors();

        $this->assertSame('idcard.pdf', KycDocument::sole()->original_name);
        $this->assertStringNotContainsString('..', KycDocument::sole()->storage_path);
    }

    public function test_a_verified_borrowers_documents_are_locked(): void
    {
        $borrower = $this->borrower();
        $borrower->forceFill(['status' => 'verified', 'kyc_reviewed_at' => now()])->save();

        $this->upload($borrower, $this->pdfFile())->assertForbidden();

        $this->assertSame(0, KycDocument::count());
    }

    public function test_a_rejected_borrower_who_uploads_stays_rejected_until_they_submit_again(): void
    {
        $borrower = $this->borrower();
        $borrower->forceFill(['status' => 'rejected', 'status_reason' => 'ID is blurred.'])->save();

        $this->upload($borrower, $this->pngFile())->assertSessionHasNoErrors();

        $this->assertSame('rejected', $borrower->fresh()->status);
    }

    public function test_the_documents_step_shows_own_documents_in_their_slots_without_their_storage_path(): void
    {
        $borrower = $this->borrower();
        $this->upload($borrower, $this->pdfFile());
        KycDocument::factory()->create(); // someone else's

        $this->actingAs($borrower)->get('/individual/onboarding/documents')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Onboarding/Documents')
                ->has('slots', 2)
                ->has('slots.0.document', fn (Assert $document) => $document
                    ->where('type_label', 'National ID card')
                    ->where('status', 'pending')
                    ->where('url', route('documents.show', KycDocument::where('user_id', $borrower->id)->sole()))
                    ->missing('storage_path')
                    ->etc()
                )
                ->where('slots.1.document', null)
                ->where('uploadUrl', route('individual.onboarding.documents.upload'))
                ->where('maxBytes', 5 * 1024 * 1024)
            );
    }

    public function test_only_an_individual_can_use_the_individual_upload(): void
    {
        foreach (['sme', 'admin'] as $state) {
            $user = User::factory()->{$state}()->create();

            $this->actingAs($user);
            $this->post('/individual/onboarding/documents', ['document_type' => 'national_id', 'upload' => $this->staged($this->pdfFile(), 'national_id')])
                ->assertForbidden();
        }
        $this->actingAs(User::factory()->admin()->create())->get('/individual/onboarding/documents')->assertForbidden();

        $this->assertSame(0, KycDocument::count());
    }
}
