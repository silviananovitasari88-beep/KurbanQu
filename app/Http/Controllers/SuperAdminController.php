<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SuperAdminController extends Controller
{
    public function dashboard()
    {
        $adminCount = User::where('role', 'admin')->count();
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
}
