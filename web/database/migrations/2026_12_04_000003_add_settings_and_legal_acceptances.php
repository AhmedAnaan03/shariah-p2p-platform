<?php

use App\Support\Legal\LegalAcceptances;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PB-65: the Settings page's stored choices, and a record of which legal documents each user
 * accepted.
 *
 * users:
 *   reduce_motion             system (follow the device), on or off; overrides the OS everywhere
 *   sidebar                   the rail's default on desktop: collapsed or expanded
 *   notification_preferences  email on or off per notification category (JSON; NULL = all on)
 *
 * legal_acceptances: one row per user, document and version, with when it was accepted, from
 * which IP address (proof of consent; the Privacy Policy says so and how long it is kept), and how
 * the row came to be: at registration, at Start investing, or backfilled by this migration for
 * accounts that existed before consent was recorded (`backfill`, which is not a consent given
 * through the form, and is shown as such).
 *
 * The backfill gives every existing user the current Terms and Privacy Policy, and an Individual
 * who already invests the Risk Disclosure, dated when the account was created (or investing was
 * switched on). Safe on a populated database: it only adds rows, and rolling back drops the table
 * and the three columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('reduce_motion', ['system', 'on', 'off'])->default('system')->after('theme_system_at_choice');
            $table->enum('sidebar', ['collapsed', 'expanded'])->default('collapsed')->after('reduce_motion');
            $table->json('notification_preferences')->nullable()->after('sidebar');
        });

        Schema::create('legal_acceptances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->enum('document', ['terms', 'privacy', 'risk_disclosure']);
            $table->string('version', 10);
            $table->timestamp('accepted_at');
            $table->string('ip_address', 45)->nullable();
            $table->enum('source', ['registration', 'start_investing', 'backfill']);
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['user_id', 'document', 'version']);
        });

        LegalAcceptances::backfill();
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_acceptances');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['reduce_motion', 'sidebar', 'notification_preferences']);
        });
    }
};
