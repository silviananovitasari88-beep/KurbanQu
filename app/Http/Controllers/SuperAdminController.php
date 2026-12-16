<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class SuperAdminController extends Controller
{
    public function dashboard()
    {
        $adminCount = User::where('role', 'admin')->where('is_active', true)->count();
        $pendingInvites = DB::table('admin_invitations')
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->count();

        return view('super-admin.dashboard', [
            'adminCount'     => $adminCount,
            'maxAdmin'       => InviteController::MAX_ADMIN,
            'pendingInvites' => $pendingInvites,
            'user'           => auth()->user(),
        ]);
    }

    // Nonaktifkan atau aktifkan kembali. Hanya akun ber-role admin (superadmin tidak bisa disentuh).
    public function toggle(int $id): JsonResponse
    {
        $admin = User::where('role', 'admin')->find($id);
        if (!$admin) {
            return response()->json(['message' => 'Admin tidak ditemukan.'], 404);
        }

        if (!$admin->is_active && InviteController::kuotaPenuh()) {
            return response()->json([
                'message' => 'Batas ' . InviteController::MAX_ADMIN . ' admin aktif sudah tercapai. Nonaktifkan salah satu admin dulu.',
            ], 422);
        }

        $admin->forceFill(['is_active' => !$admin->is_active])->save();

        Audit::catat($admin->is_active ? 'admin_aktif' : 'admin_nonaktif', null, (string) $admin->id);

        return response()->json([
            'is_active' => (bool) $admin->is_active,
            'message'   => $admin->is_active ? 'Admin diaktifkan.' : 'Admin dinonaktifkan.',
        ]);
    }

    // Untuk admin yang kehilangan HP: di login berikutnya wajib scan QR baru.
    public function reset2fa(int $id): JsonResponse
    {
        $admin = User::where('role', 'admin')->find($id);
        if (!$admin) {
            return response()->json(['message' => 'Admin tidak ditemukan.'], 404);
        }

        $admin->forceFill([
            'two_factor_secret'         => null,
            'two_factor_confirmed_at'   => null,
            'two_factor_recovery_codes' => null,
            'two_factor_last_ts'        => null,
        ])->save();

        Audit::catat('2fa_reset', null, (string) $admin->id);

        return response()->json(['message' => 'Authenticator direset. Admin perlu scan QR baru saat login.']);
    }
}
