<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PB-62: a verified user's proposed change to their KYC details, waiting for an administrator.
 * The profile itself only changes when an update is approved, so the verified data stays in
 * force (and is what scoring and the health check use) until then.
 *
 * - proposed_changes: {field: {old, new}} for every field the user changed. Encrypted (it can hold the
 *   national ID number, which the profile itself stores encrypted).
 * - document_ids: the documents uploaded with this update, kept for the record after approval
 *   makes them the current ones.
 * - kind: `update`, or `confirmation` for an SME's quarterly "nothing has changed", which still
 *   carries new bank statements and so still needs a review.
 * - pending_user_id: a generated column holding user_id while the update is pending, with a
 *   unique index, so MySQL itself refuses a second pending update for the same user.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kyc_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->enum('kind', ['update', 'confirmation'])->default('update');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->text('proposed_changes')->nullable();
            $table->json('document_ids')->nullable();
            $table->timestamp('submitted_at');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('reason')->nullable();
            $table->timestamps();

            $table->index(['status', 'submitted_at']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE kyc_updates
            ADD COLUMN pending_user_id BIGINT UNSIGNED
                GENERATED ALWAYS AS (IF(status = 'pending', user_id, NULL)) STORED
                AFTER status
            SQL);
        Schema::table('kyc_updates', function (Blueprint $table) {
            $table->unique('pending_user_id', 'kyc_updates_one_pending_per_user');
        });
        DB::statement(<<<'SQL'
            ALTER TABLE kyc_updates ADD CONSTRAINT kyc_updates_decision_check CHECK (
                (status = 'pending' AND reviewed_at IS NULL AND reviewed_by IS NULL)
                OR (status = 'approved' AND reviewed_at IS NOT NULL)
                OR (status = 'rejected' AND reviewed_at IS NOT NULL AND reason IS NOT NULL)
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('kyc_updates');
    }
};
