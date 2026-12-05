<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * PB-65: a new legal document version is accepted on the "We've updated our documents" screen
 * (RequireCurrentLegalAcceptance), recorded with the source `update`.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE legal_acceptances MODIFY source ENUM('registration', 'start_investing', 'update', 'backfill') NOT NULL");
    }

    public function down(): void
    {
        DB::table('legal_acceptances')->where('source', 'update')->delete();
        DB::statement("ALTER TABLE legal_acceptances MODIFY source ENUM('registration', 'start_investing', 'backfill') NOT NULL");
    }
};
