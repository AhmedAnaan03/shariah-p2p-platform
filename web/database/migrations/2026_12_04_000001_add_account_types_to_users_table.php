<?php

use App\Support\LegacyAccounts;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ACCOUNTS-1: account types and capabilities replace the single role.
 *
 *   users.account_type          individual, sme or admin
 *   users.investing_enabled_at  when investing was switched on (NULL: off)
 *   users.borrowing_enabled_at  when borrowing was switched on (NULL: off)
 *   users.signup_intent         "financing" when an Individual came from "Apply for financing"
 *   kyc_updates.kind            gains `financing`: an Individual's financing application (their
 *                               finances and salary slips), which switches borrowing on when approved
 *
 * Every existing user is mapped by LegacyAccounts::map() (see there for the table). Investors'
 * identity (phone, national ID, address) is copied into a new borrower_profiles row, because an
 * Individual's identity now lives there whichever sides they use (docs/decisions.md, 4 Dec). The
 * old identity columns on investor_profiles become nullable and are no longer read; nothing is
 * deleted. role_id becomes nullable and is no longer read either; ACCOUNTS-2 drops it.
 *
 * Safe on a populated database: the copy works in chunks inside one transaction, only fills
 * users whose account_type is still empty (running it again changes nothing), and the encrypted
 * national ID is copied as ciphertext (both tables use the same cast and key). Rolling back
 * restores role_id from the account and puts the identity back on investor_profiles.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('account_type', ['individual', 'sme', 'admin'])->nullable()->after('role_id');
            $table->timestamp('investing_enabled_at')->nullable()->after('account_type');
            $table->timestamp('borrowing_enabled_at')->nullable()->after('investing_enabled_at');
            $table->string('signup_intent', 20)->nullable()->after('borrowing_enabled_at');
        });

        Schema::table('kyc_updates', function (Blueprint $table) {
            $table->enum('kind', ['update', 'confirmation', 'financing'])->default('update')->change();
        });

        Schema::table('investor_profiles', function (Blueprint $table) {
            $table->string('phone', 20)->nullable()->change();
            $table->text('national_id_no')->nullable()->change();
        });

        DB::transaction(function () {
            $verifiedAt = DB::table('audit_logs')->where('action', 'user.verified')->where('subject_type', 'App\Models\User')
                ->groupBy('subject_id')->selectRaw('subject_id, MAX(created_at) AS verified_at')->pluck('verified_at', 'subject_id');

            DB::table('users')
                ->join('roles', 'roles.id', '=', 'users.role_id')
                ->leftJoin('borrower_profiles', 'borrower_profiles.user_id', '=', 'users.id')
                ->leftJoin('investor_profiles', 'investor_profiles.user_id', '=', 'users.id')
                ->whereNull('users.account_type')
                ->select([
                    'users.id', 'users.status', 'users.created_at', 'users.kyc_reviewed_at', 'roles.name as role',
                    'borrower_profiles.id as borrower_profile_id', 'borrower_profiles.borrower_type',
                    'investor_profiles.id as investor_profile_id', 'investor_profiles.risk_acknowledged_at',
                ])
                ->chunkById(200, function ($users) use ($verifiedAt) {
                    foreach ($users as $user) {
                        DB::table('users')->where('id', $user->id)->update(LegacyAccounts::map(
                            $user->role,
                            $user->borrower_type,
                            $user->status,
                            $user->risk_acknowledged_at,
                            $verifiedAt[$user->id] ?? null,
                            $user->kyc_reviewed_at,
                            (string) $user->created_at,
                        ));

                        if ($user->role === 'investor' && $user->investor_profile_id !== null && $user->borrower_profile_id === null) {
                            self::copyIdentityToBorrowerProfile($user->investor_profile_id);
                        }
                    }
                }, 'users.id', 'id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->enum('account_type', ['individual', 'sme', 'admin'])->nullable(false)->change();
            $table->foreignId('role_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            $roles = DB::table('roles')->pluck('id', 'name');

            DB::table('users')->orderBy('id')->chunkById(200, function ($users) use ($roles) {
                foreach ($users as $user) {
                    // The old app had one role, so an Individual using both sides becomes a
                    // borrower (their requests need the borrower portal), and one using neither
                    // an investor, which is what most Individuals were.
                    $role = match ($user->account_type) {
                        'admin' => 'admin',
                        'sme' => 'borrower',
                        default => $user->borrowing_enabled_at !== null || DB::table('campaigns')->where('borrower_id', $user->id)->exists()
                            ? 'borrower' : 'investor',
                    };
                    DB::table('users')->where('id', $user->id)->update(['role_id' => $roles[$role]]);
                }
            });

            // Every investor profile gets its identity back from the borrower profile.
            DB::table('investor_profiles')->whereNull('phone')->orderBy('id')->chunkById(200, function ($profiles) {
                foreach ($profiles as $profile) {
                    $identity = DB::table('borrower_profiles')->where('user_id', $profile->user_id)
                        ->first(['phone', 'national_id_no', 'address_house', 'address_road', 'island_id', 'postcode']);
                    if ($identity !== null) {
                        DB::table('investor_profiles')->where('id', $profile->id)->update((array) $identity);
                    }
                }
            });
            // An investor profile with no identity anywhere couldn't exist in the old app.
            DB::table('investor_profiles')->whereNull('phone')->delete();
        });

        // A financing application rolls back as the update it is made of.
        DB::table('kyc_updates')->where('kind', 'financing')->update(['kind' => 'update']);
        Schema::table('kyc_updates', function (Blueprint $table) {
            $table->enum('kind', ['update', 'confirmation'])->default('update')->change();
        });

        Schema::table('investor_profiles', function (Blueprint $table) {
            $table->string('phone', 20)->nullable(false)->change();
            $table->text('national_id_no')->nullable(false)->change();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('role_id')->nullable(false)->change();
            $table->dropColumn(['account_type', 'investing_enabled_at', 'borrowing_enabled_at', 'signup_intent']);
        });
    }

    /**
     * An investor's identity, copied from investor_profiles into a new individual borrower
     * profile, with no finances (those come with "Apply for financing").
     */
    private static function copyIdentityToBorrowerProfile(int $investorProfileId): void
    {
        $profile = DB::table('investor_profiles')->where('id', $investorProfileId)->first();

        DB::table('borrower_profiles')->insert([
            'user_id' => $profile->user_id,
            'borrower_type' => 'individual',
            'phone' => $profile->phone,
            'national_id_no' => $profile->national_id_no,
            'address_house' => $profile->address_house,
            'address_road' => $profile->address_road,
            'island_id' => $profile->island_id,
            'postcode' => $profile->postcode,
            'created_at' => $profile->created_at,
            'updated_at' => now(),
        ]);
    }
};
