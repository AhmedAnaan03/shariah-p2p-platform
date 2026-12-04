<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ACCOUNTS-2: the end of roles. Since ACCOUNTS-1 nothing reads users.role_id: the account type
 * (individual, sme, admin) picks the portal and the capabilities (investing_enabled_at,
 * borrowing_enabled_at) decide what a user may do. So the column and the roles table go.
 *
 * Safe on a populated database: nothing is lost that can't be worked out again, because every
 * user's role follows from their account type and capabilities. down() rebuilds the table, its
 * three rows and the column, and fills each user's role the way ACCOUNTS-1's rollback does
 * (admin; SME → borrower; an Individual who borrows or has requests → borrower, else investor).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('role_id');
        });

        Schema::dropIfExists('roles');
    }

    public function down(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 20)->unique();
            $table->string('label', 50);
            $table->timestamps();
        });
        $now = now();
        DB::table('roles')->insert([
            ['name' => 'borrower', 'label' => 'Borrower / SME', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'investor', 'label' => 'Investor', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'admin', 'label' => 'Administrator', 'created_at' => $now, 'updated_at' => $now],
        ]);

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('role_id')->nullable()->after('id')->constrained('roles')->restrictOnDelete();
        });

        DB::transaction(function () {
            $roles = DB::table('roles')->pluck('id', 'name');
            DB::table('users')->orderBy('id')->chunkById(200, function ($users) use ($roles) {
                foreach ($users as $user) {
                    $role = match ($user->account_type) {
                        'admin' => 'admin',
                        'sme' => 'borrower',
                        default => $user->borrowing_enabled_at !== null || DB::table('campaigns')->where('borrower_id', $user->id)->exists()
                            ? 'borrower' : 'investor',
                    };
                    DB::table('users')->where('id', $user->id)->update(['role_id' => $roles[$role]]);
                }
            });
        });
    }
};
