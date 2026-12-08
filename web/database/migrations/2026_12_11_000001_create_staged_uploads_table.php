<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PB-69 (hand-test fix): a file chosen in a form is uploaded at once and waits here until the
 * form is submitted, which turns it into a kyc_documents row (the same encrypted file, not a
 * copy). A file removed before then is deleted with its row; one never submitted (an abandoned
 * form) is deleted by `uploads:prune` after 24 hours. The id is a ULID: the form sends it back,
 * so it must not be guessable or count the platform's uploads.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staged_uploads', function (Blueprint $table) {
            $table->ulid('id')->primary();
            // Restrict, like every foreign key here: users are never deleted, only suspended.
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            // The slot it was uploaded for (a kyc_documents.document_type): decides the file
            // rules, and the form only accepts an upload made for its own slot.
            $table->string('purpose', 40);
            $table->string('original_name');
            $table->string('storage_path');
            $table->string('mime_type', 100);
            $table->unsignedInteger('size_bytes');
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staged_uploads');
    }
};
