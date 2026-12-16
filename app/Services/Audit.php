<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class Audit
{
    // Jangan pernah mengisi $baru dengan password, secret, atau kode.
    public static function catat(string $aksi, ?string $aktor = null, ?string $dataId = null, array $baru = []): void
    {
        try {
            DB::table('audit_log')->insert([
                'aktor'      => mb_substr($aktor ?? auth()->user()?->username ?? 'sistem', 0, 100),
                'aksi'       => $aksi,
                'tabel'      => 'users',
                'data_id'    => $dataId,
                'baru'       => $baru ? json_encode($baru) : null,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // Gagal mencatat tidak boleh menggagalkan login.
            Log::warning('Audit gagal dicatat: ' . $e->getMessage());
        }
    }
}