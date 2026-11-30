<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PB-62: documents uploaded with a KYC update, and bank statements on the SME profile.
 *
 * - kyc_update_id: set while a document waits for its update to be approved. It is not the
 *   current document yet, so current_slot leaves it out, and the verified one stays current.
 *   Approval clears it (the update keeps the id in document_ids) and replaces the old one; a
 *   rejected document keeps it, so it never becomes current.
 * - Bank statements: since PB-62 an SME keeps its last 3 months' statements on its profile
 *   (campaign_id NULL), while PB-61's statements stay with the requests they were sent with. So
 *   the campaign-link CHECK now allows a bank statement either way.
 */
return new class extends Migration
{
    private const LINKED = "'credit_report', 'business_report'";

    public function up(): void
    {
        $this->dropCurrentSlot();
        Schema::table('kyc_documents', function (Blueprint $table) {
            $table->foreignId('kyc_update_id')->nullable()->after('campaign_id')->constrained()->restrictOnDelete();
        });
        $this->addCurrentSlot('replaced_at IS NULL AND campaign_id IS NULL AND kyc_update_id IS NULL');

        DB::statement('ALTER TABLE kyc_documents DROP CHECK kyc_documents_campaign_link_check');
        DB::statement(<<<'SQL'
            ALTER TABLE kyc_documents ADD CONSTRAINT kyc_documents_campaign_link_check CHECK (
                (document_type IN ('credit_report', 'business_report') AND campaign_id IS NOT NULL)
                OR document_type = 'bank_statement'
                OR (document_type NOT IN ('credit_report', 'business_report', 'bank_statement') AND campaign_id IS NULL)
            )
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE kyc_documents DROP CHECK kyc_documents_campaign_link_check');
        DB::statement(<<<'SQL'
            ALTER TABLE kyc_documents ADD CONSTRAINT kyc_documents_campaign_link_check CHECK (
                (document_type IN ('credit_report', 'business_report', 'bank_statement') AND campaign_id IS NOT NULL)
                OR (document_type NOT IN ('credit_report', 'business_report', 'bank_statement') AND campaign_id IS NULL)
            )
            SQL);

        $this->dropCurrentSlot();
        Schema::table('kyc_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('kyc_update_id');
        });
        $this->addCurrentSlot('replaced_at IS NULL AND campaign_id IS NULL');
    }

    private function dropCurrentSlot(): void
    {
        // The unique index starts with user_id, so MySQL may be using it for the user_id foreign
        // key; give the key its own index first (as PB-53's rollback does).
        $needsIndex = ! Schema::hasIndex('kyc_documents', 'kyc_documents_user_id_foreign');
        Schema::table('kyc_documents', function (Blueprint $table) use ($needsIndex) {
            if ($needsIndex) {
                $table->index('user_id', 'kyc_documents_user_id_foreign');
            }
            $table->dropUnique('kyc_documents_one_per_slot');
            $table->dropColumn('current_slot');
        });
    }

    private function addCurrentSlot(string $condition): void
    {
        DB::statement(<<<SQL
            ALTER TABLE kyc_documents
            ADD COLUMN current_slot VARCHAR(30)
                GENERATED ALWAYS AS (IF({$condition}, document_type, NULL)) STORED
                AFTER replaced_at
            SQL);
        Schema::table('kyc_documents', function (Blueprint $table) {
            $table->unique(['user_id', 'current_slot'], 'kyc_documents_one_per_slot');
        });
    }
};
