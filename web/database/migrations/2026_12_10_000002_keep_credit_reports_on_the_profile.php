<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PB-69: the MMA credit report becomes a document slot on the profile (campaign_id NULL),
 * uploaded once and reused by later financing requests, instead of an optional upload on each
 * request. Reports attached to requests before PB-69 keep their campaign_id and stay viewable,
 * so the campaign-link CHECK now allows a credit report either way, as it does a bank statement.
 *
 * campaigns.credit_report_document_id records which report each request was submitted with
 * (the profile's current one at the time). restrictOnDelete: a report a request used is never
 * deleted from under it.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE kyc_documents DROP CHECK kyc_documents_campaign_link_check');
        DB::statement(<<<'SQL'
            ALTER TABLE kyc_documents ADD CONSTRAINT kyc_documents_campaign_link_check CHECK (
                (document_type = 'business_report' AND campaign_id IS NOT NULL)
                OR document_type IN ('bank_statement', 'credit_report')
                OR (document_type NOT IN ('credit_report', 'business_report', 'bank_statement') AND campaign_id IS NULL)
            )
            SQL);

        Schema::table('campaigns', function (Blueprint $table) {
            $table->foreignId('credit_report_document_id')->nullable()->after('borrower_id')
                ->constrained('kyc_documents')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('credit_report_document_id');
        });

        // Profile credit reports have no request to belong to under the old rule.
        DB::table('kyc_documents')->where('document_type', 'credit_report')->whereNull('campaign_id')->delete();
        DB::statement('ALTER TABLE kyc_documents DROP CHECK kyc_documents_campaign_link_check');
        DB::statement(<<<'SQL'
            ALTER TABLE kyc_documents ADD CONSTRAINT kyc_documents_campaign_link_check CHECK (
                (document_type IN ('credit_report', 'business_report') AND campaign_id IS NOT NULL)
                OR document_type = 'bank_statement'
                OR (document_type NOT IN ('credit_report', 'business_report', 'bank_statement') AND campaign_id IS NULL)
            )
            SQL);
    }
};
