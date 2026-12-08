<?php

namespace App\Services;

use App\Models\Campaign;
use App\Models\CreditReportCheck;
use App\Models\KycDocument;
use App\Models\KycUpdate;
use App\Models\StagedUpload;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Writes and reads KYC files on the private 'kyc' disk (PB-09). The only class that touches
 * the files themselves, so every file is encrypted on the way in and decrypted on the way out.
 * Credit reports attached to a financing request (PB-14) are stored the same way.
 *
 * PB-69 (hand-test fix): a file chosen in a form is uploaded at once as a StagedUpload (stage()),
 * and the form's submission turns it into a document (store() with the StagedUpload): the same
 * encrypted file, moved to no new place, so nothing is copied and nothing left behind. A staged
 * upload removed or never submitted is deleted with its file (discardStaged()), and a document
 * that was never submitted can be deleted outright (destroy()), with its credit report check.
 */
class KycDocumentStore
{
    public const DISK = 'kyc';

    /**
     * Save an uploaded (already validated) file for its owner and record it. $campaign is the
     * financing request a credit report belongs to; identity documents have none. $update is
     * the KYC update a verified user's new document waits with (PB-62): it isn't the current
     * document until that update is approved.
     */
    public function store(User $owner, UploadedFile|StagedUpload $file, string $documentType, ?Campaign $campaign = null, ?KycUpdate $update = null): KycDocument
    {
        if ($file instanceof StagedUpload) {
            return $this->claim($owner, $file, $documentType, $campaign, $update);
        }

        // The name on disk is random, never the uploader's file name: it can't be guessed,
        // can't contain "../" and can't overwrite another file. guessExtension() and
        // getMimeType() read the file's actual content, not the name or the browser's claim.
        $path = $owner->id.'/'.Str::random(40).'.'.$file->guessExtension();

        // Encrypted with APP_KEY (AES-256) before it touches the disk, so a copied disk or
        // backup is unreadable without the key. Same protection as national_id_no in MySQL.
        $this->disk()->put($path, Crypt::encryptString($file->get()));

        try {
            $document = new KycDocument([
                'document_type' => $documentType,
                'original_name' => self::displayName($file->getClientOriginalName()),
                'storage_path' => $path,
                'mime_type' => $file->getMimeType(),
                'size_bytes' => $file->getSize(),
            ]);
            $document->user()->associate($owner);
            $document->campaign()->associate($campaign);
            $document->kycUpdate()->associate($update);
            $document->save();

            // PB-69: a credit report on the profile is read and checked in the background
            // (after this upload has committed). One attached to a request before PB-69 isn't.
            if ($documentType === KycDocument::TYPE_CREDIT_REPORT && $campaign === null) {
                CreditReportChecks::begin($document);
            }

            return $document;
        } catch (Throwable $e) {
            // No row means no way to reach the file, so don't leave it behind.
            $this->disk()->delete($path);

            throw $e;
        }
    }

    /**
     * PB-69: a file chosen in a form, uploaded before the form is sent. Stored exactly where and
     * as a document is (the owner's folder, a random name, encrypted), so sending the form only
     * moves the row: the staged_uploads row says it isn't a document yet.
     */
    public function stage(User $owner, UploadedFile $file, string $purpose): StagedUpload
    {
        $path = $owner->id.'/'.Str::random(40).'.'.$file->guessExtension();
        $this->disk()->put($path, Crypt::encryptString($file->get()));

        try {
            $upload = new StagedUpload([
                'purpose' => $purpose,
                'original_name' => self::displayName($file->getClientOriginalName()),
                'storage_path' => $path,
                'mime_type' => $file->getMimeType(),
                'size_bytes' => $file->getSize(),
            ]);
            $upload->user()->associate($owner);
            $upload->save();

            return $upload;
        } catch (Throwable $e) {
            $this->disk()->delete($path);

            throw $e;
        }
    }

    /** The decrypted bytes of a staged upload. Callers must have checked it is the user's. */
    public function stagedContents(StagedUpload $upload): string
    {
        return Crypt::decryptString($this->disk()->get($upload->storage_path));
    }

    /** Remove a staged upload: its row, and its file once that is committed. */
    public function discardStaged(StagedUpload $upload): void
    {
        $path = $upload->storage_path;
        $upload->delete();
        DB::afterCommit(fn () => $this->disk()->delete($path));
    }

    /**
     * Delete a document that was never submitted (a draft in onboarding, or a new file still
     * waiting in a KYC update): its credit report check, its row and its file. Nothing refers
     * to such a document; if anything does (a request, a business report), the database
     * refuses and nothing is deleted.
     */
    public function destroy(KycDocument $document): void
    {
        $path = $document->storage_path;

        DB::transaction(function () use ($document, $path) {
            CreditReportCheck::where('kyc_document_id', $document->id)->delete();
            $document->delete();
            DB::afterCommit(fn () => $this->disk()->delete($path));
        });
    }

    /**
     * The form was sent: the staged upload becomes the document. The file stays where it is;
     * the staged row goes in the same transaction, so if anything fails the upload is still
     * there to submit again. A credit report on the profile starts its checks now: only the
     * file the form was sent with is checked.
     */
    private function claim(User $owner, StagedUpload $upload, string $documentType, ?Campaign $campaign, ?KycUpdate $update): KycDocument
    {
        // StagedFile has checked both; this is the last line of defence.
        if ($upload->user_id !== $owner->id || $upload->purpose !== $documentType) {
            throw new \LogicException('A staged upload can only become a document of its owner, of the type it was uploaded for.');
        }

        return DB::transaction(function () use ($owner, $upload, $documentType, $campaign, $update) {
            $document = new KycDocument([
                'document_type' => $documentType,
                'original_name' => $upload->original_name,
                'storage_path' => $upload->storage_path,
                'mime_type' => $upload->mime_type,
                'size_bytes' => $upload->size_bytes,
            ]);
            $document->user()->associate($owner);
            $document->campaign()->associate($campaign);
            $document->kycUpdate()->associate($update);
            $document->save();
            $upload->delete();

            if ($documentType === KycDocument::TYPE_CREDIT_REPORT && $campaign === null) {
                CreditReportChecks::begin($document);
            }

            return $document;
        });
    }

    /**
     * Put an uploaded (already validated) identity document in its slot (PB-53). If the slot
     * already holds a document, that one is marked replaced: its row and encrypted file stay,
     * for the record, but only the new one counts.
     *
     * One transaction, with the user's row locked, so two uploads at the same moment can't
     * both become the current document (the unique index on current_slot would refuse the
     * second anyway). If anything fails, the old document is current again and the new file
     * is removed by store().
     */
    public function storeInSlot(User $owner, UploadedFile|StagedUpload $file, string $documentType): KycDocument
    {
        return DB::transaction(function () use ($owner, $file, $documentType) {
            User::whereKey($owner->id)->lockForUpdate()->first();

            // PB-69: a draft (never submitted for verification) is deleted, with its file and
            // credit report check; a submitted one stays, marked replaced, for the record.
            $current = $owner->kycDocuments()->where('document_type', $documentType)->whereNull('replaced_at')->get();
            foreach ($current as $document) {
                $document->isDraft() ? $this->destroy($document) : $document->forceFill(['replaced_at' => now()])->save();
            }

            return $this->store($owner, $file, $documentType);
        });
    }

    /**
     * The decrypted bytes of a document. Callers must have checked KycDocumentPolicy first.
     */
    public function contents(KycDocument $document): string
    {
        return Crypt::decryptString($this->disk()->get($document->storage_path));
    }

    /**
     * Delete a document's file, for a submission that was rolled back after the file was
     * written (CampaignSubmissionService). The row is already gone with the transaction.
     */
    public function discard(KycDocument $document): void
    {
        // PB-69: a document made from a staged upload shares its file; the rollback has put the
        // staged upload back, so the file is still needed.
        if (StagedUpload::where('storage_path', $document->storage_path)->exists()) {
            return;
        }
        $this->disk()->delete($document->storage_path);
    }

    public function exists(KycDocument $document): bool
    {
        return $this->disk()->exists($document->storage_path);
    }

    /**
     * The uploader's file name, kept only as a label: path separators and control characters
     * removed, at most 255 characters (the column size).
     */
    public static function displayName(string $name): string
    {
        $clean = trim(preg_replace('/[\x00-\x1F\x7F\/\\\\]/u', '', $name) ?? '');

        return mb_substr($clean === '' ? 'document' : $clean, 0, 255);
    }

    private function disk(): Filesystem
    {
        return Storage::disk(self::DISK);
    }
}
