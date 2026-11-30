<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PB-62: an SME's business figures move from each financing request (PB-61) to its business
 * profile, where they are declared once, checked by an administrator, and kept current through
 * Update KYC. NULL for an individual, and for an SME until it declares them.
 *
 * Existing SMEs start with the figures from their most recent request, so nobody has to type
 * them in again. Rolling back drops the columns; each request keeps its own snapshot.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('borrower_profiles', function (Blueprint $table) {
            // Average monthly profit can be a loss, so it may be negative.
            $table->decimal('monthly_profit', 14, 2)->nullable()->after('public_records');
            $table->decimal('revenue_latest_year', 14, 2)->nullable()->after('monthly_profit');
            $table->decimal('revenue_previous_year', 14, 2)->nullable()->after('revenue_latest_year');
            // Monthly payments on the business's financing outside this platform.
            $table->decimal('monthly_business_commitments', 14, 2)->nullable()->after('revenue_previous_year');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE borrower_profiles ADD CONSTRAINT borrower_profiles_business_figures_check
                CHECK ((revenue_latest_year IS NULL OR revenue_latest_year >= 0)
                   AND (revenue_previous_year IS NULL OR revenue_previous_year >= 0)
                   AND (monthly_business_commitments IS NULL OR monthly_business_commitments >= 0))
            SQL);

        DB::statement(<<<'SQL'
            UPDATE borrower_profiles p
            JOIN campaigns c ON c.borrower_id = p.user_id
            JOIN campaign_business_details d ON d.campaign_id = c.id
            SET p.monthly_profit = d.monthly_profit,
                p.revenue_latest_year = d.revenue_latest_year,
                p.revenue_previous_year = d.revenue_previous_year,
                p.monthly_business_commitments = d.monthly_business_commitments
            WHERE p.borrower_type = 'sme'
              AND d.id = (SELECT MAX(d2.id) FROM campaign_business_details d2
                          JOIN campaigns c2 ON c2.id = d2.campaign_id WHERE c2.borrower_id = p.user_id)
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE borrower_profiles DROP CHECK borrower_profiles_business_figures_check');
        Schema::table('borrower_profiles', function (Blueprint $table) {
            $table->dropColumn(['monthly_profit', 'revenue_latest_year', 'revenue_previous_year', 'monthly_business_commitments']);
        });
    }
};
