<?php

use App\Support\ReferenceBackfill;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PB-68: a reference number on every record a person might quote (App\Support\Reference).
 *
 *   ref           USR users, CMP campaigns, PLG pledges, INS repayment_schedules,
 *                 RPT business_reports, KYC kyc_updates, NTE risk_notes, AUD audit_logs,
 *                 VER verification_decisions (new: before this, a verification decision was only
 *                 an audit entry)
 *   transfer_ref  TXN: replaces the ledger transfer's UUID, on both legs and in investor_payouts
 *   subject_ref   on audit_logs: the reference of the record acted on
 *
 * Columns are added empty, ReferenceBackfill fills existing rows (only those without one, so
 * it is safe to run again), then they become required and unique. Every step checks first,
 * so running this migration again after a partial run is safe too.
 */
return new class extends Migration
{
    private const REF_TABLES = ['users', 'campaigns', 'pledges', 'repayment_schedules', 'business_reports', 'kyc_updates', 'risk_notes', 'audit_logs'];

    public function up(): void
    {
        foreach (self::REF_TABLES as $table) {
            if (! Schema::hasColumn($table, 'ref')) {
                Schema::table($table, fn (Blueprint $t) => $t->char('ref', 10)->nullable()->after('id'));
            }
        }

        if (! Schema::hasColumn('audit_logs', 'subject_ref')) {
            Schema::table('audit_logs', function (Blueprint $table) {
                $table->char('subject_ref', 10)->nullable()->after('subject_id');
                $table->index('subject_ref');
            });
        }

        if (! Schema::hasTable('verification_decisions')) {
            Schema::create('verification_decisions', function (Blueprint $table) {
                $table->id();
                $table->char('ref', 10)->nullable();
                $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
                // NULL only for a decision rebuilt from an audit entry with no actor.
                $table->foreignId('admin_id')->nullable()->constrained('users')->restrictOnDelete();
                $table->enum('decision', ['approved', 'rejected']);
                $table->string('reason', 255)->nullable();
                // The audit entry written with it (and the one a backfilled row was rebuilt from).
                $table->foreignId('audit_log_id')->nullable()->unique()->constrained('audit_logs')->restrictOnDelete();
                $table->timestamp('created_at')->useCurrent();
                $table->index(['user_id', 'created_at']);
            });
        }

        // A TXN reference is 10 characters; the UUID column held 36.
        Schema::table('wallet_transactions', fn (Blueprint $t) => $t->string('transfer_ref', 36)->change());
        Schema::table('investor_payouts', fn (Blueprint $t) => $t->string('transfer_ref', 36)->nullable()->change());

        ReferenceBackfill::run();

        foreach ([...self::REF_TABLES, 'verification_decisions'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->char('ref', 10)->nullable(false)->change());
            if (! Schema::hasIndex($table, "{$table}_ref_unique")) {
                Schema::table($table, fn (Blueprint $t) => $t->unique('ref'));
            }
        }

        Schema::table('wallet_transactions', fn (Blueprint $t) => $t->char('transfer_ref', 10)->change());
        Schema::table('investor_payouts', fn (Blueprint $t) => $t->char('transfer_ref', 10)->nullable()->change());
        // One debit and one credit per transfer: the pair shares its TXN reference.
        if (! Schema::hasIndex('wallet_transactions', 'wallet_transactions_transfer_ref_direction_unique')) {
            Schema::table('wallet_transactions', fn (Blueprint $t) => $t->unique(['transfer_ref', 'direction']));
        }
    }

    public function down(): void
    {
        Schema::table('wallet_transactions', fn (Blueprint $t) => $t->dropUnique(['transfer_ref', 'direction']));
        Schema::dropIfExists('verification_decisions');
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex(['subject_ref']);
            $table->dropColumn('subject_ref');
        });
        foreach (self::REF_TABLES as $table) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->dropUnique("{$table}_ref_unique");
                $t->dropColumn('ref');
            });
        }
        // Transfer references stay TXN values; the columns keep their width.
    }
};
