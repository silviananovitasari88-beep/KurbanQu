<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Indeks untuk query yang paling sering dipanggil dashboard
return new class extends Migration
{
    private array $indeks = [
        'distribusi' => [
            'idx_distribusi_periode_kk' => ['periode_id', 'warga_no_kk'],
            'idx_distribusi_kk'         => ['warga_no_kk'],
        ],
        'hewan'     => ['idx_hewan_periode' => ['periode_id']],
        'mudhohi'   => ['idx_mudhohi_hewan' => ['hewan_id_hewan']],
        'audit_log' => ['idx_audit_periode' => ['periode_id']],
    ];

    public function up(): void
    {
        foreach ($this->indeks as $tabel => $daftar) {
            if (!Schema::hasTable($tabel)) {
                continue;
            }
            foreach ($daftar as $nama => $kolom) {
                if (!Schema::hasColumns($tabel, $kolom) || Schema::hasIndex($tabel, $nama)) {
                    continue;
                }
                try {
                    Schema::table($tabel, fn (Blueprint $t) => $t->index($kolom, $nama));
                } catch (\Throwable $e) {
                    // indeks setara sudah ada: lewati
                }
            }
        }
    }

    public function down(): void
    {
        foreach ($this->indeks as $tabel => $daftar) {
            foreach (array_keys($daftar) as $nama) {
                if (Schema::hasTable($tabel) && Schema::hasIndex($tabel, $nama)) {
                    Schema::table($tabel, fn (Blueprint $t) => $t->dropIndex($nama));
                }
            }
        }
    }
};
