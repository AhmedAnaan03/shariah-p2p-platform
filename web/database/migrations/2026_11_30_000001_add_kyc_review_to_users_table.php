<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PB-62: when each verified account's details were last verified or confirmed, and which
 * periodic-review reminders have gone out since then.
 *
 * - kyc_reviewed_at: set when an administrator verifies the account, approves a KYC update, or
 *   the user confirms nothing has changed. The review is due config('kyc.review_days') later.
 * - kyc_due_soon_notified_at, kyc_overdue_notified_at: so `kyc:remind` sends each reminder once
 *   per review period. Both are cleared whenever kyc_reviewed_at is renewed.
 *
 * Existing verified accounts get the date of their last verification decision (the audit log's
 * user.verified entry), or the account's last update if there is none, so nobody is overdue the
 * moment this runs unless they really are.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('kyc_reviewed_at')->nullable()->after('verification_submitted_at');
            $table->timestamp('kyc_due_soon_notified_at')->nullable()->after('kyc_reviewed_at');
            $table->timestamp('kyc_overdue_notified_at')->nullable()->after('kyc_due_soon_notified_at');
        });

        DB::statement(<<<'SQL'
            UPDATE users
            SET kyc_reviewed_at = COALESCE(
                (SELECT MAX(a.created_at) FROM audit_logs a
                  WHERE a.action = 'user.verified' AND a.subject_type = 'App\\Models\\User' AND a.subject_id = users.id),
                users.updated_at,
                NOW()
            )
            WHERE status = 'verified'
            SQL);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['kyc_reviewed_at', 'kyc_due_soon_notified_at', 'kyc_overdue_notified_at']);
        });
    }
};
