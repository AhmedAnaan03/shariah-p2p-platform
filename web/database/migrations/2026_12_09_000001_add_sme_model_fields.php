<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PB-67: SME requests are scored by the business-loan model (PB-66), which needs two answers
 * the platform didn't collect, and each score records which model family made it.
 *
 *  - borrower_profiles.employees, is_franchise: an SME's number of employees and whether it is
 *    part of a franchise, declared with its business figures (onboarding, Update KYC). NULL for
 *    an individual, and for an SME that registered before PB-67 until it adds them (a new
 *    financing request is refused until then, CampaignPolicy).
 *  - campaign_business_details.employees, is_franchise: the snapshot taken at submission, like
 *    the other business figures, so a request is scored on what was true when it was made.
 *    NULL on requests submitted before PB-67.
 *  - risk_scores.model_family: "individual" (the LendingClub model) or "sme" (the business-loan
 *    model). Every score before PB-67 was made by the LendingClub model, so existing rows are
 *    "individual". The page wording follows the family, not the account type: an SME request
 *    approved on a LendingClub score keeps that score and its "Owner risk" label.
 *  - risk_scores.indicative: the reasons an SME grade is only indicative, as the service gave
 *    them (an amount below the training range, a sector not assessed). NULL for individual scores.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('borrower_profiles', function (Blueprint $table) {
            $table->unsignedSmallInteger('employees')->nullable()->after('monthly_business_commitments');
            $table->boolean('is_franchise')->nullable()->after('employees');
        });
        DB::statement('ALTER TABLE borrower_profiles ADD CONSTRAINT borrower_profiles_employees_check CHECK (employees IS NULL OR employees <= 1000)');

        Schema::table('campaign_business_details', function (Blueprint $table) {
            $table->unsignedSmallInteger('employees')->nullable()->after('sector');
            $table->boolean('is_franchise')->nullable()->after('employees');
        });

        Schema::table('risk_scores', function (Blueprint $table) {
            $table->string('model_family', 20)->default('individual')->after('model_version');
            $table->json('indicative')->nullable()->after('out_of_range');
        });
        DB::statement("ALTER TABLE risk_scores ADD CONSTRAINT risk_scores_model_family_check CHECK (model_family IN ('individual', 'sme'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE risk_scores DROP CHECK risk_scores_model_family_check');
        Schema::table('risk_scores', function (Blueprint $table) {
            $table->dropColumn(['model_family', 'indicative']);
        });
        Schema::table('campaign_business_details', function (Blueprint $table) {
            $table->dropColumn(['employees', 'is_franchise']);
        });
        DB::statement('ALTER TABLE borrower_profiles DROP CHECK borrower_profiles_employees_check');
        Schema::table('borrower_profiles', function (Blueprint $table) {
            $table->dropColumn(['employees', 'is_franchise']);
        });
    }
};
