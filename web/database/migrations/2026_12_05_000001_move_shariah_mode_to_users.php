<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PB-65: Shariah mode becomes one setting per user, changed only by the toggle (it reverses
 * ACCOUNTS-1's per-side rule; docs/decisions.md, 5 Dec 2026).
 *
 * users.shariah_mode replaces investor_profiles.shariah_only, which only an Individual who
 * invests had (an SME, or an Individual who only borrows, had no setting: their pages followed
 * their latest request). Each existing user keeps the mode they last saw on most pages:
 *
 *   - an Individual with an investor profile: their Shariah-only choice;
 *   - everyone else who borrows: whether their latest request is a Murabahah or Mudarabah;
 *   - administrators: off (their pages are always conventional, whatever the column says).
 *
 * After this, nothing works the mode out from requests: only the toggle changes it. Rolling back
 * copies an investor's setting back onto the profile.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('shariah_mode')->default(false)->after('borrowing_enabled_at');
        });

        DB::table('users')->whereIn('id', DB::table('investor_profiles')->where('shariah_only', true)->select('user_id'))
            ->update(['shariah_mode' => true]);

        $latestShariah = DB::table('campaigns as c')
            ->whereNotIn('c.borrower_id', DB::table('investor_profiles')->select('user_id'))
            ->whereRaw('c.id = (select max(c2.id) from campaigns c2 where c2.borrower_id = c.borrower_id)')
            ->whereIn('c.contract_type', ['murabahah', 'mudarabah'])
            ->pluck('c.borrower_id');
        DB::table('users')->whereIn('id', $latestShariah)->update(['shariah_mode' => true]);

        Schema::table('investor_profiles', function (Blueprint $table) {
            $table->dropColumn('shariah_only');
        });
    }

    public function down(): void
    {
        Schema::table('investor_profiles', function (Blueprint $table) {
            $table->boolean('shariah_only')->default(false)->after('risk_acknowledged_at');
        });

        DB::table('investor_profiles')->whereIn('user_id', DB::table('users')->where('shariah_mode', true)->select('id'))
            ->update(['shariah_only' => true]);

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('shariah_mode');
        });
    }
};
