<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            if (!Schema::hasColumn('users', 'is_active')) {
                $t->boolean('is_active')->default(true);
            }
            if (!Schema::hasColumn('users', 'two_factor_secret')) {
                $t->text('two_factor_secret')->nullable();
                $t->timestamp('two_factor_confirmed_at')->nullable();
                $t->text('two_factor_recovery_codes')->nullable();
                $t->unsignedInteger('two_factor_last_ts')->nullable();
            }
        });

        // Menghapus admin tidak lagi menghapus data hewan/mudhohi: kolomnya dikosongkan.
        foreach (['hewan', 'mudhohi'] as $tabel) {
            foreach ($this->namaForeignKey($tabel) as $fk) {
                Schema::table($tabel, fn (Blueprint $t) => $t->dropForeign($fk));
            }
            Schema::table($tabel, fn (Blueprint $t) => $t->unsignedBigInteger('admin_id_admin')->nullable()->change());
            Schema::table($tabel, fn (Blueprint $t) => $t->foreign('admin_id_admin')
                ->references('id')->on('users')->nullOnDelete());
        }
    }

    // Hanya menghapus kolom users; relasi hewan/mudhohi tetap SET NULL.
    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn([
                'is_active',
                'two_factor_secret',
                'two_factor_confirmed_at',
                'two_factor_recovery_codes',
                'two_factor_last_ts',
            ]);
        });
    }

    // Nama foreign key dicari dari database karena bisa berbeda di tiap instalasi.
    private function namaForeignKey(string $tabel): array
    {
        $baris = DB::select(
            "SELECT CONSTRAINT_NAME AS nama FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
               AND COLUMN_NAME = 'admin_id_admin' AND REFERENCED_TABLE_NAME = 'users'",
            [$tabel]
        );

        return array_map(fn ($r) => $r->nama, $baris);
    }
};