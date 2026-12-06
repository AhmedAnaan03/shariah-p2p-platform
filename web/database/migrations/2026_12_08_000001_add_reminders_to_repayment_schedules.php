<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PB-39: when each payment reminder went out, so `repayments:remind` sends each one once.
 *
 *  - due_soon_reminded_at: a conventional or Murabahah instalment is due within 3 days;
 *  - due_reminded_at: the instalment is late, or a Mudarabah period's report can now be submitted
 *    (a Mudarabah is never late: its reminder only says the report is open).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('repayment_schedules', function (Blueprint $table) {
            $table->timestamp('due_soon_reminded_at')->nullable()->after('paid_at');
            $table->timestamp('due_reminded_at')->nullable()->after('due_soon_reminded_at');
        });
    }

    public function down(): void
    {
        Schema::table('repayment_schedules', function (Blueprint $table) {
            $table->dropColumn(['due_soon_reminded_at', 'due_reminded_at']);
        });
    }
};
