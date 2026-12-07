<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PB-69: date of birth, asked at registration (the 18+ check) and compared with the credit
 * report.
 *
 * - date_of_birth: on the user rather than the profile, because it is given at sign-up, before
 *   any profile exists (a profile is what marks the onboarding "Your details" step done).
 *   Encrypted like the national ID number (the `encrypted` cast), so TEXT: the ciphertext is far
 *   longer than a date. Nullable for accounts made before PB-69, which are asked for it, and for
 *   administrators, who are exempt.
 * - age_restricted_at: set when a date of birth added later shows the account holder is under
 *   18. The account can't pledge or submit requests, and administrators see it flagged.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('date_of_birth')->nullable()->after('email');
            $table->timestamp('age_restricted_at')->nullable()->after('date_of_birth');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['date_of_birth', 'age_restricted_at']);
        });
    }
};
