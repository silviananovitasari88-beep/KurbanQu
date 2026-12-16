<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Audit;
use Illuminate\Console\Command;

class ResetTwoFactor extends Command
{
    protected $signature = 'admin:reset-2fa {username}';
    protected $description = 'Reset 2FA akun (dipakai bila HP hilang); diaktifkan ulang saat login berikutnya';

    public function handle(): int
    {
        $username = trim($this->argument('username'));
        $user = User::where('username', $username)->first();
        if (!$user) {
            $this->error("Akun '{$username}' tidak ditemukan.");

            return self::FAILURE;
        }

        $user->forceFill([
            'two_factor_secret'         => null,
            'two_factor_confirmed_at'   => null,
            'two_factor_recovery_codes' => null,
            'two_factor_last_ts'        => null,
        ])->save();

        Audit::catat('2fa_reset', 'console', (string) $user->id);
        $this->info("2FA akun '{$username}' direset.");

        return self::SUCCESS;
    }
}
