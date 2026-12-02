<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PB-32: the Shariah rules an administrator configures, one row per version.
 *
 * The table is append-only, like audit_logs: saving new rules inserts the next version and never
 * changes an old one, so every version that was ever in force can be read back. The rules in
 * force are the row with the highest version.
 *
 * - prohibited_sectors: BorrowerProfile::SECTORS keys whose SMEs can't make a Murabahah or
 *   Mudarabah request. Conventional requests and individuals are not affected.
 * - allowed_contracts: the Shariah contracts new requests may use, a non-empty subset of
 *   Campaign::SHARIAH_CONTRACTS. A CHECK keeps at least one allowed.
 * - created_by: the administrator who saved it; NULL for version 1, which this migration inserts
 *   so a fresh database (and every test) always has rules without running a seeder.
 *
 * campaigns.shariah_rule_version_id records which version a Shariah request was checked against
 * when it was submitted (NULL for conventional requests and for requests made before PB-32).
 */
return new class extends Migration
{
    /** Version 1: every Shariah contract allowed, the three new non-compliant sectors prohibited. */
    private const V1_SECTORS = ['alcohol_tobacco', 'conventional_finance', 'gambling_adult_entertainment'];

    private const V1_CONTRACTS = ['murabahah', 'mudarabah'];

    public function up(): void
    {
        Schema::create('shariah_rule_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('version')->unique();
            $table->json('prohibited_sectors');
            $table->json('allowed_contracts');
            $table->text('reason');
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            // Append-only: a NOT NULL created_at and no updated_at.
            $table->timestamp('created_at')->useCurrent();
        });

        DB::statement('ALTER TABLE shariah_rule_versions ADD CONSTRAINT shariah_rule_versions_version_check CHECK (version >= 1)');
        DB::statement('ALTER TABLE shariah_rule_versions ADD CONSTRAINT shariah_rule_versions_contracts_check CHECK (JSON_LENGTH(allowed_contracts) >= 1)');

        DB::table('shariah_rule_versions')->insert([
            'version' => 1,
            'prohibited_sectors' => json_encode(self::V1_SECTORS),
            'allowed_contracts' => json_encode(self::V1_CONTRACTS),
            'reason' => 'Initial rules: Murabahah and Mudarabah allowed; alcohol and tobacco, conventional banking and insurance, and gambling and adult entertainment prohibited.',
            'created_by' => null,
            'created_at' => now(),
        ]);

        Schema::table('campaigns', function (Blueprint $table) {
            $table->foreignId('shariah_rule_version_id')->nullable()->after('investor_profit_share_percent')
                ->constrained('shariah_rule_versions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('shariah_rule_version_id');
        });
        Schema::dropIfExists('shariah_rule_versions');
    }
};
