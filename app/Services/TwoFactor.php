<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class TwoFactor
{
    private const JUMLAH_KODE_CADANGAN = 8;

    private Google2FA $g2fa;

    public function __construct()
    {
        $this->g2fa = new Google2FA();
    }

    public function generateSecret(): string
    {
        return $this->g2fa->generateSecretKey(32);
    }

    // QR dibuat di server sendiri, secret tidak keluar ke layanan lain.
    public function qrSvg(string $username, string $secret): string
    {
        $uri = $this->g2fa->getQRCodeUrl('KurbanQu', $username, $secret);

        return (string) QrCode::format('svg')->size(220)->margin(1)->generate($uri);
    }

    // Untuk akun yang sudah aktif. Satu kode hanya bisa dipakai sekali.
    public function verify(User $user, string $code): bool
    {
        $secret = $user->two_factor_secret;
        $code = preg_replace('/\s+/', '', $code);
        if (!$secret || !preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        // Riwayat kosong diberi 0: dengan null, library mengembalikan true (bukan angka waktu).
        $ts = $this->g2fa->verifyKeyNewer($secret, $code, $user->two_factor_last_ts ?? 0, 1);
        if (!is_int($ts)) {
            return false;
        }

        // Update bersyarat: dua permintaan bersamaan tidak bisa memakai kode yang sama.
        $dipakai = User::whereKey($user->id)
            ->where(fn ($q) => $q->whereNull('two_factor_last_ts')->orWhere('two_factor_last_ts', '<', $ts))
            ->update(['two_factor_last_ts' => $ts]);
        if ($dipakai !== 1) {
            return false;
        }

        $user->setAttribute('two_factor_last_ts', $ts);
        $user->syncOriginalAttribute('two_factor_last_ts');

        return true;
    }

    // Untuk aktivasi: akun belum punya secret tersimpan.
    public function verifySecret(string $secret, string $code): bool
    {
        $code = preg_replace('/\s+/', '', $code);

        return (bool) preg_match('/^\d{6}$/', $code) && $this->g2fa->verifyKey($secret, $code, 1);
    }

    // 'plain' ditampilkan sekali ke admin, 'hashed' yang disimpan.
    public function newRecoveryCodes(): array
    {
        $plain = $hashed = [];
        for ($i = 0; $i < self::JUMLAH_KODE_CADANGAN; $i++) {
            $kode = Str::lower(Str::random(4)) . '-' . Str::lower(Str::random(4));
            $plain[] = $kode;
            $hashed[] = Hash::make($this->normalisasi($kode));
        }

        return ['plain' => $plain, 'hashed' => $hashed];
    }

    public function useRecoveryCode(User $user, string $code): bool
    {
        $n = $this->normalisasi($code);
        if (strlen($n) !== 8) {
            return false;
        }

        return DB::transaction(function () use ($user, $n) {
            $baris = User::whereKey($user->id)->lockForUpdate()->first();
            $daftar = $baris?->two_factor_recovery_codes ?? [];

            foreach ($daftar as $i => $hash) {
                if (Hash::check($n, $hash)) {
                    unset($daftar[$i]);
                    $baris->forceFill(['two_factor_recovery_codes' => array_values($daftar)])->save();

                    return true;
                }
            }

            return false;
        });
    }

    private function normalisasi(string $kode): string
    {
        return preg_replace('/[^a-z0-9]/', '', Str::lower($kode));
    }
}