<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PB-43: an administrator suspends, reinstates or closes an account.
 *
 *   suspended_at              when the account was suspended or closed (NULL: not suspended)
 *   status_before_suspension  the status to restore on reinstating (pending_verification,
 *                             verified or rejected)
 *   closed_at                 when it was closed at the user's request: a closure is a
 *                             suspension that says so (AccountClosure decides whether it can be)
 *
 * The reason the user is told stays in status_reason, as for a rejection.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('suspended_at')->nullable()->after('status_reason');
            $table->string('status_before_suspension', 30)->nullable()->after('suspended_at');
            $table->timestamp('closed_at')->nullable()->after('status_before_suspension');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['suspended_at', 'status_before_suspension', 'closed_at']);
        });
    }
};
