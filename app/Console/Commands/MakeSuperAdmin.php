<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class MakeSuperAdmin extends Command
{
    protected $signature = 'admin:make-super {username}';
    protected $description = 'Buat atau perbarui superadmin (password diminta tersembunyi)';

    public function handle(): int
    {
        $username = trim($this->argument('username'));

        // Hanya boleh ada satu superadmin; akun lain tidak ikut dibuat.
        $lain = User::where('role', 'super_admin')->where('username', '!=', $username)->first();
        if ($lain) {
            $this->error("Sudah ada superadmin '{$lain->username}'. Jalankan dengan username itu untuk mengganti passwordnya.");

            return self::FAILURE;
        }

        $password = (string) $this->secret('Password baru (minimal 8 karakter)');
        if (strlen($password) < 8) {
            $this->error('Password minimal 8 karakter.');

            return self::FAILURE;
        }
        if ($password !== (string) $this->secret('Ulangi password')) {
            $this->error('Konfirmasi password tidak sama.');

            return self::FAILURE;
        }

        $user = User::firstOrNew(['username' => $username]);
        $baru = !$user->exists;

        // 2FA dikosongkan: diaktifkan ulang saat login berikutnya.
        $user->forceFill([
            'name'                      => $user->name ?: 'Super Admin',
            'password'                  => $password,
            'role'                      => 'super_admin',
            'is_active'                 => true,
            'two_factor_secret'         => null,
            'two_factor_confirmed_at'   => null,
            'two_factor_recovery_codes' => null,
            'two_factor_last_ts'        => null,
        ])->save();

        $this->info("Superadmin '{$username}' " . ($baru ? 'dibuat.' : 'diperbarui.'));

        return self::SUCCESS;
    }
}
