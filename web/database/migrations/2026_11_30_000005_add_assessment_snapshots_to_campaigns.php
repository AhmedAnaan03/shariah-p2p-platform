<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PB-62: everything a request was assessed with is saved with it, so a past assessment never
 * changes.
 *
 * - campaign_financials.platform_monthly_commitments: the borrower's monthly commitments on this
 *   platform when the request was made, worked out from their schedules. The model's existing
 *   repayments (dti) are the declared outside repayments plus these, never the new request's
 *   own payment, as LendingClub's dti excluded the loan applied for.
 * - campaign_business_details: the platform commitments and the new request's monthly payment
 *   that the health check used, the bank statement it counted, and its result. PB-61 worked the
 *   result out again on every view; rows from before this keep doing that (result NULL).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaign_financials', function (Blueprint $table) {
            $table->decimal('platform_monthly_commitments', 14, 2)->default(0)->after('monthly_debt_repayments');
        });

        Schema::table('campaign_business_details', function (Blueprint $table) {
            $table->decimal('platform_monthly_commitments', 14, 2)->nullable()->after('monthly_business_commitments');
            $table->decimal('monthly_payment', 14, 2)->nullable()->after('platform_monthly_commitments');
            $table->foreignId('bank_statement_id')->nullable()->after('sector')->constrained('kyc_documents')->restrictOnDelete();
            $table->json('result')->nullable()->after('bank_statement_id');
            $table->timestamp('assessed_at')->nullable()->after('result');
        });
    }

    public function down(): void
    {
        Schema::table('campaign_business_details', function (Blueprint $table) {
            $table->dropConstrainedForeignId('bank_statement_id');
            $table->dropColumn(['platform_monthly_commitments', 'monthly_payment', 'result', 'assessed_at']);
        });
        Schema::table('campaign_financials', function (Blueprint $table) {
            $table->dropColumn('platform_monthly_commitments');
        });
    }
};
