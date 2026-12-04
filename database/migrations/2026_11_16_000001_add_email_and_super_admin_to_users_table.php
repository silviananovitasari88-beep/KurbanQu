<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'email')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('email')->nullable()->after('username');
            });
        }

        // Pastikan role super_admin terdaftar
        $superAdmin = DB::table('users')->where('role', 'super_admin')->first();
        if (!$superAdmin) {
            DB::table('users')->updateOrInsert(
                ['username' => 'superadmin'],
                [
                    'name'       => 'Super Admin',
                    'username'   => 'superadmin',
                    'email'      => 'superadmin@kurbanqu.id',
                    'password'   => Hash::make('SuperAdmin@2026'),
                    'role'       => 'super_admin',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'email')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('email');
            });
        }
    }
};
