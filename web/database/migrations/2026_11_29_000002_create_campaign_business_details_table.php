<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PB-61: what an SME declares about its business on a financing request, for the rule-based
 * business health check (App\Services\BusinessHealthCheck). One row per SME request, written
 * in the same transaction as the request.
 *
 * Years trading and sector are copied from the verified profile at submission rather than
 * asked again, and kept here so a later profile change can't alter what was assessed: the same
 * snapshot rule as campaign_financials (PB-58).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_business_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->unique()->constrained()->restrictOnDelete();
            // Average monthly profit can be a loss, so it may be negative.
            $table->decimal('monthly_profit', 14, 2);
            // Revenue for the last full year and the year before, for the trend check.
            $table->decimal('revenue_latest_year', 14, 2);
            $table->decimal('revenue_previous_year', 14, 2);
            // Monthly payments on the business's existing financing (0 when there is none).
            $table->decimal('monthly_business_commitments', 14, 2);
            // Snapshots of borrower_profiles.years_operating and .sector.
            $table->unsignedTinyInteger('years_trading');
            $table->string('sector', 40);
            $table->timestamps();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE campaign_business_details ADD CONSTRAINT campaign_business_details_amounts_check
                CHECK (revenue_latest_year >= 0 AND revenue_previous_year >= 0 AND monthly_business_commitments >= 0)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_business_details');
    }
};
