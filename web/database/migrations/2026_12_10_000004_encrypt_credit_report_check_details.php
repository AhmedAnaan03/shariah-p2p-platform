<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PB-69: each check's detail quotes both values where they differ ("Date of birth: application
 * 12-Mar-1990, report 21-Mar-1990"), so the checks are personal data like the name, date of birth
 * and national ID beside them, and are encrypted the same way. An encrypted value isn't JSON, so
 * the column becomes TEXT.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('credit_report_checks', function (Blueprint $table) {
            $table->text('checks')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('credit_report_checks', function (Blueprint $table) {
            $table->json('checks')->nullable()->change();
        });
    }
};
