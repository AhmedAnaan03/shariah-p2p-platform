<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * PB-61: an SME attaches its bank statements for the last 6 months to each financing request.
 * Stored like every other document (encrypted, private disk, KycDocumentStore), and like a
 * credit report it always belongs to a request, so the campaign-link CHECK now covers it too.
 *
 * Rolling back with bank statements stored fails (MySQL refuses to drop an enum value rows
 * still use), which is the safe outcome: it never deletes a document.
 */
return new class extends Migration
{
    private const TYPES_BEFORE = "'national_id','business_registration','financial_statement','proof_of_address','other','credit_report','salary_slip','business_report'";

    public function up(): void
    {
        DB::statement('ALTER TABLE kyc_documents DROP CHECK kyc_documents_campaign_link_check');
        DB::statement('ALTER TABLE kyc_documents MODIFY document_type ENUM('.self::TYPES_BEFORE.",'bank_statement') NOT NULL");
        DB::statement(<<<'SQL'
            ALTER TABLE kyc_documents ADD CONSTRAINT kyc_documents_campaign_link_check CHECK (
                (document_type IN ('credit_report', 'business_report', 'bank_statement') AND campaign_id IS NOT NULL)
                OR (document_type NOT IN ('credit_report', 'business_report', 'bank_statement') AND campaign_id IS NULL)
            )
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE kyc_documents DROP CHECK kyc_documents_campaign_link_check');
        DB::statement('ALTER TABLE kyc_documents MODIFY document_type ENUM('.self::TYPES_BEFORE.') NOT NULL');
        DB::statement(<<<'SQL'
            ALTER TABLE kyc_documents ADD CONSTRAINT kyc_documents_campaign_link_check CHECK (
                (document_type IN ('credit_report', 'business_report') AND campaign_id IS NOT NULL)
                OR (document_type NOT IN ('credit_report', 'business_report') AND campaign_id IS NULL)
            )
            SQL);
    }
};
