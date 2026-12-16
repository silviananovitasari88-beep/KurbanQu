<?php

namespace App\Console\Commands;

use App\Http\Controllers\InviteController;
use App\Services\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BuatUndangan extends Command
{
    protected $signature = 'admin:invite';

    protected $description = 'Buat tautan undangan admin (berlaku 24 jam, sekali pakai)';

    public function handle(): int
    {
        if (InviteController::kuotaPenuh()) {
            $this->error('Batas ' . InviteController::MAX_ADMIN . ' admin aktif sudah tercapai.');

            return self::FAILURE;
        }

        $token = Str::random(48);

        $id = DB::table('admin_invitations')->insertGetId([
            'token'      => $token,
            'expires_at' => now()->addHours(24),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Audit::catat('undangan_dibuat', 'console', (string) $id);

        $this->info('Tautan undangan (berlaku 24 jam, sekali pakai):');
        $this->line(url('/invite/register/' . $token));

        return self::SUCCESS;
    }
}
