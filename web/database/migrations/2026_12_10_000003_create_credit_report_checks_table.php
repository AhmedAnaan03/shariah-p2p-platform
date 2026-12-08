<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PB-69: what was read from an uploaded credit report, and the automatic checks on it. One row
 * per report (kyc_document_id is unique); "Re-run checks" updates the row, and every result is
 * in the audit log.
 *
 * Only these fields are kept, never the report's text, address or account numbers:
 *   report number and generated date (both needed for the uniqueness and freshness checks);
 *   name, date of birth and national ID, encrypted (TEXT for the ciphertext);
 *   the overview counts; per open account the product, amounts, classification, restructuring
 *   date and 24-month days past due; per closed account the classification at closure and the
 *   amount written off; the number of suits, dishonours and inquiries.
 *
 * status: checking (waiting for the risk service), clear (every check passed: "No manual review
 * needed") or review (something failed, or the report couldn't be read or checked: "Manual
 * review needed"). Nothing is ever approved automatically.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_report_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kyc_document_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->enum('status', ['checking', 'clear', 'review'])->default('checking');
            // Why the report couldn't be read: image_only, unrecognised, invalid, or unavailable
            // (the risk service didn't answer after the last try). NULL once it was read.
            $table->string('unreadable_reason', 20)->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('report_number', 40)->nullable()->index();
            $table->date('generated_on')->nullable();
            $table->text('name')->nullable();
            $table->text('date_of_birth')->nullable();
            $table->text('national_id')->nullable();
            $table->json('overview')->nullable();
            $table->json('open_accounts')->nullable();
            $table->json('closed_accounts')->nullable();
            $table->unsignedSmallInteger('suits')->nullable();
            $table->unsignedSmallInteger('dishonours')->nullable();
            $table->unsignedSmallInteger('inquiries')->nullable();
            // Each check with both values: [{key, label, passed, application, report, message}].
            $table->json('checks')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_report_checks');
    }
};
