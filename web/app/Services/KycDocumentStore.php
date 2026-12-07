<?php

namespace App\Services;

use App\Models\Campaign;
use App\Models\KycDocument;
use App\Models\KycUpdate;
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
    public function store(User $owner, UploadedFile $file, string $documentType, ?Campaign $campaign = null, ?KycUpdate $update = null): KycDocument
    {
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
     * Put an uploaded (already validated) identity document in its slot (PB-53). If the slot
     * already holds a document, that one is marked replaced: its row and encrypted file stay,
     * for the record, but only the new one counts.
     *
     * One transaction, with the user's row locked, so two uploads at the same moment can't
     * both become the current document (the unique index on current_slot would refuse the
     * second anyway). If anything fails, the old document is current again and the new file
     * is removed by store().
     */
    public function storeInSlot(User $owner, UploadedFile $file, string $documentType): KycDocument
    {
        return DB::transaction(function () use ($owner, $file, $documentType) {
            User::whereKey($owner->id)->lockForUpdate()->first();

            $owner->kycDocuments()->where('document_type', $documentType)->update(['replaced_at' => now()]);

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
