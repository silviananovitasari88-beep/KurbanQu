<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use App\Models\User;
use App\Mail\AdminInviteMail;
use App\Mail\AdminOtpMail;

class InviteController extends Controller
{
    const MAX_ADMIN = 5;

    /**
     * Super Admin mengirim undangan ke calon admin.
     */
    public function sendInvite(Request $request): JsonResponse
    {
        $request->validate([
            'email' => 'required|email|max:255',
        ]);

        $email = strtolower(trim($request->email));

        // Cek apakah email sudah terdaftar sebagai admin
        if (User::where('email', $email)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Email ' . $email . ' sudah terdaftar sebagai akun Admin aktif.',
            ], 422);
        }

        // Cek limit maksimal 5 admin aktif (tidak menghitung super_admin)
        $adminCount = User::where('role', 'admin')->count();
        if ($adminCount >= self::MAX_ADMIN) {
            return response()->json([
                'success' => false,
                'message' => '⚠️ Batas maksimal ' . self::MAX_ADMIN . ' Admin aktif telah tercapai (' . $adminCount . '/' . self::MAX_ADMIN . '). Silakan cabut akses salah satu admin terlebih dahulu untuk menambah admin baru.',
            ], 422);
        }

        // Hapus undangan aktif sebelumnya untuk email yang sama agar tidak menumpuk
        DB::table('admin_invitations')
            ->where('email', $email)
            ->whereNull('used_at')
            ->delete();

        $token = Str::random(48);
        $expiresAt = now()->addHours(24);

        DB::table('admin_invitations')->insert([
            'email'      => $email,
            'token'      => $token,
            'invited_by' => auth()->id(),
            'expires_at' => $expiresAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $inviteUrl = url('/invite/register/' . $token);
        $emailSent = false;
        $mailError = null;

        try {
            Mail::to($email)->send(new AdminInviteMail(
                inviteUrl: $inviteUrl,
                email:     $email,
                expiresAt: $expiresAt->format('d M Y, H:i') . ' WIB'
            ));
            $emailSent = true;
        } catch (\Throwable $e) {
            Log::warning('Gagal kirim email undangan: ' . $e->getMessage());
            $mailError = $e->getMessage();
        }

        return response()->json([
            'success'    => true,
            'message'    => $emailSent
                ? "Tautan undangan berhasil dibuat dan dikirim ke {$email}."
                : "Tautan undangan berhasil dibuat! Silakan bagikan tautan kepada calon admin.",
            'invite_url' => $inviteUrl,
            'email'      => $email,
            'expires_at' => $expiresAt->format('d M Y, H:i') . ' WIB',
            'email_sent' => $emailSent,
            'mail_note'  => $mailError,
        ]);
    }

    /**
     * Halaman registrasi via tautan undangan khusus (Passwordless).
     */
    public function showRegister(string $token)
    {
        if (Auth::check()) {
            $user = Auth::user();
            return redirect()->route($user->role === 'super_admin' ? 'super-admin.dashboard' : 'admin.dashboard');
        }

        $invitation = DB::table('admin_invitations')
            ->where('token', $token)
            ->first();

        if (!$invitation) {
            return view('auth.invite-invalid', [
                'title'   => 'Tautan Tidak Ditemukan',
                'message' => 'Tautan undangan tidak valid atau belum pernah dibuat oleh Super Admin.',
            ]);
        }

        if ($invitation->used_at !== null) {
            // Cek apakah user untuk email ini sudah ada, jika ada dan admin sedang tidak login, beri opsi login via OTP
            $existingUser = User::where('email', $invitation->email)->first();
            return view('auth.invite-invalid', [
                'title'   => 'Tautan Sudah Digunakan',
                'message' => 'Akun Admin untuk email ' . $invitation->email . ' sudah berhasil didaftarkan.',
                'canLogin'=> true,
                'email'   => $invitation->email,
            ]);
        }

        if (now()->greaterThan($invitation->expires_at)) {
            return view('auth.invite-invalid', [
                'title'   => 'Tautan Kadaluarsa',
                'message' => 'Masa berlaku tautan undangan ini telah habis (berlaku 24 jam). Silakan hubungi Super Admin untuk meminta tautan undangan baru.',
            ]);
        }

        // Cek kuota admin
        $adminCount = User::where('role', 'admin')->count();
        $isFull = $adminCount >= self::MAX_ADMIN;

        return view('auth.invite-register', [
            'token'      => $token,
            'email'      => $invitation->email,
            'expiresAt'  => date('d M Y, H:i', strtotime($invitation->expires_at)),
            'isFull'     => $isFull,
            'adminCount' => $adminCount,
            'maxAdmin'   => self::MAX_ADMIN,
        ]);
    }

    /**
     * Mengirimkan kode OTP dinamis ke email calon admin.
     */
    public function sendOtp(Request $request, string $token): JsonResponse
    {
        $invitation = DB::table('admin_invitations')
            ->where('token', $token)
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->first();

        if (!$invitation) {
            return response()->json([
                'success' => false,
                'message' => 'Tautan undangan tidak valid atau telah kedaluwarsa.',
            ], 422);
        }

        // Batasi 5 admin
        $adminCount = User::where('role', 'admin')->count();
        if ($adminCount >= self::MAX_ADMIN) {
            return response()->json([
                'success' => false,
                'message' => 'Kuota maksimal 5 Admin telah penuh. Pendaftaran ditangguhkan.',
            ], 422);
        }

        // Hapus OTP lama yang belum terpakai untuk token ini
        DB::table('admin_otps')
            ->where('invitation_token', $token)
            ->where('used', false)
            ->delete();

        // Buat 6 digit kode OTP dinamis
        $otpCode = str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
        $expiresAt = now()->addMinutes(10);

        DB::table('admin_otps')->insert([
            'email'            => $invitation->email,
            'otp_code'         => $otpCode,
            'invitation_token' => $token,
            'expires_at'       => $expiresAt,
            'used'             => false,
            'created_at'       => now(),
            'updated_at'       => now(),
        ]);

        $emailSent = false;
        try {
            Mail::to($invitation->email)->send(new AdminOtpMail(
                otpCode:   $otpCode,
                email:     $invitation->email,
                expiresAt: $expiresAt->format('H:i') . ' WIB'
            ));
            $emailSent = true;
        } catch (\Throwable $e) {
            Log::warning('Gagal kirim email OTP: ' . $e->getMessage());
        }

        return response()->json([
            'success'    => true,
            'message'    => "Kode OTP telah dikirim ke {$invitation->email}. Berlaku 10 menit.",
            'email'      => $invitation->email,
            'email_sent' => $emailSent,
            // Sediakan OTP di layar jika server lokal masih menggunakan driver log
            'otp_preview'=> (config('mail.default') === 'log' || !$emailSent) ? $otpCode : null,
        ]);
    }

    /**
     * Memverifikasi kode OTP dan langsung masuk ke dashboard tanpa username & password!
     */
    public function verifyAndRegister(Request $request, string $token): JsonResponse
    {
        $request->validate([
            'otp_code' => 'required|string|size:6',
        ], [
            'otp_code.required' => 'Kode OTP wajib dimasukkan.',
            'otp_code.size'     => 'Kode OTP harus 6 digit angka.',
        ]);

        $invitation = DB::table('admin_invitations')
            ->where('token', $token)
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->first();

        if (!$invitation) {
            return response()->json([
                'success' => false,
                'message' => 'Tautan undangan tidak valid atau sudah kedaluwarsa.',
            ], 422);
        }

        // Cek kuota maksimal 5 admin
        $adminCount = User::where('role', 'admin')->count();
        if ($adminCount >= self::MAX_ADMIN) {
            return response()->json([
                'success' => false,
                'message' => 'Kuota maksimal ' . self::MAX_ADMIN . ' Admin telah tercapai. Hubungi Super Admin.',
            ], 422);
        }

        // Verifikasi OTP
        $otp = DB::table('admin_otps')
            ->where('invitation_token', $token)
            ->where('otp_code', trim($request->otp_code))
            ->where('used', false)
            ->where('expires_at', '>', now())
            ->first();

        if (!$otp) {
            return response()->json([
                'success' => false,
                'message' => 'Kode OTP salah atau telah kedaluwarsa. Silakan minta kode OTP baru.',
            ], 422);
        }

        // Otomatis buat akun Admin dari email yang diundang
        DB::beginTransaction();
        try {
            $email = strtolower($invitation->email);
            $usernameBase = explode('@', $email)[0];
            $usernameClean = preg_replace('/[^a-zA-Z0-9_]/', '', $usernameBase);
            if (empty($usernameClean)) {
                $usernameClean = 'admin_' . random_int(100, 999);
            }
            $username = $usernameClean;
            $counter = 1;
            while (User::where('username', $username)->exists()) {
                $username = $usernameClean . $counter++;
            }

            $user = User::where('email', $email)->first();
            if (!$user) {
                $user = User::create([
                    'name'     => ucwords(str_replace(['.', '_', '-'], ' ', $usernameBase)),
                    'username' => $username,
                    'email'    => $email,
                    'password' => Hash::make(Str::random(32)), // Random password otomatis
                    'role'     => 'admin',
                ]);
            } else {
                if ($user->role !== 'super_admin') {
                    $user->role = 'admin';
                    $user->save();
                }
            }

            // Tandai OTP dan Undangan telah digunakan
            DB::table('admin_otps')->where('id', $otp->id)->update([
                'used'       => true,
                'updated_at' => now(),
            ]);

            DB::table('admin_invitations')->where('id', $invitation->id)->update([
                'used_at'    => now(),
                'updated_at' => now(),
            ]);

            DB::commit();

            // 🌟 LOGIN OTOMATIS DAN LANGSUNG MASUK KE DASHBOARD!
            Auth::login($user, true);
            $request->session()->regenerate();

            return response()->json([
                'success'  => true,
                'message'  => "Verifikasi berhasil! Mengarahkan Anda ke Dashboard Panitia...",
                'redirect' => route('admin.dashboard'),
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Gagal registrasi admin passwordless: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan sistem saat memproses registrasi: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Request OTP untuk login langsung bagi Admin yang sudah terdaftar (Passwordless Login).
     */
    public function requestLoginOtp(Request $request): JsonResponse
    {
        $request->validate([
            'email' => 'required|email',
        ]);

        $email = strtolower(trim($request->email));
        $user = User::where('email', $email)->whereIn('role', ['admin', 'super_admin'])->first();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Email belum terdaftar sebagai Admin panitia kurban. Hubungi Super Admin untuk mendapatkan undangan.',
            ], 404);
        }

        // Hapus OTP lama
        DB::table('admin_otps')->where('email', $email)->where('used', false)->delete();

        $otpCode = str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
        $expiresAt = now()->addMinutes(10);
        $loginToken = 'login_' . Str::random(32);

        DB::table('admin_otps')->insert([
            'email'            => $email,
            'otp_code'         => $otpCode,
            'invitation_token' => $loginToken,
            'expires_at'       => $expiresAt,
            'used'             => false,
            'created_at'       => now(),
            'updated_at'       => now(),
        ]);

        $emailSent = false;
        try {
            Mail::to($email)->send(new AdminOtpMail(
                otpCode:   $otpCode,
                email:     $email,
                expiresAt: $expiresAt->format('H:i') . ' WIB'
            ));
            $emailSent = true;
        } catch (\Throwable $e) {
            Log::warning('Gagal kirim email OTP login: ' . $e->getMessage());
        }

        return response()->json([
            'success'     => true,
            'message'     => "Kode OTP login telah dikirim ke {$email}.",
            'email'       => $email,
            'login_token' => $loginToken,
            'otp_preview' => (config('mail.default') === 'log' || !$emailSent) ? $otpCode : null,
        ]);
    }

    /**
     * Verifikasi OTP login dan masuk ke dashboard tanpa password!
     */
    public function verifyLoginOtp(Request $request): JsonResponse
    {
        $request->validate([
            'email'       => 'required|email',
            'login_token' => 'required|string',
            'otp_code'    => 'required|string|size:6',
        ]);

        $email = strtolower(trim($request->email));
        $user = User::where('email', $email)->whereIn('role', ['admin', 'super_admin'])->first();

        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Akun tidak ditemukan.'], 404);
        }

        $otp = DB::table('admin_otps')
            ->where('email', $email)
            ->where('invitation_token', $request->login_token)
            ->where('otp_code', trim($request->otp_code))
            ->where('used', false)
            ->where('expires_at', '>', now())
            ->first();

        if (!$otp) {
            return response()->json([
                'success' => false,
                'message' => 'Kode OTP salah atau sudah kedaluwarsa. Minta OTP baru.',
            ], 422);
        }

        DB::table('admin_otps')->where('id', $otp->id)->update(['used' => true]);

        Auth::login($user, true);
        $request->session()->regenerate();

        $redirect = ($user->role === 'super_admin')
            ? route('super-admin.dashboard')
            : route('admin.dashboard');

        return response()->json([
            'success'  => true,
            'message'  => 'Login berhasil! Mengarahkan...',
            'redirect' => $redirect,
        ]);
    }

    /**
     * Daftar admin & riwayat undangan untuk Super Admin.
     */
    public function listInvitations(): JsonResponse
    {
        $admins = User::where('role', 'admin')
            ->select('id', 'name', 'username', 'email', 'created_at')
            ->orderBy('id', 'asc')
            ->get();

        $invitations = DB::table('admin_invitations as i')
            ->leftJoin('users as u', 'u.id', '=', 'i.invited_by')
            ->select(
                'i.id',
                'i.email',
                'i.token',
                'i.expires_at',
                'i.used_at',
                'i.created_at',
                'u.username as invited_by_name'
            )
            ->orderByDesc('i.created_at')
            ->limit(30)
            ->get()
            ->map(function ($inv) {
                $isExpired = now()->greaterThan($inv->expires_at);
                $isUsed = $inv->used_at !== null;
                $status = $isUsed ? 'used' : ($isExpired ? 'expired' : 'active');

                // Ambil OTP aktif terakhir jika ada
                $latestOtp = DB::table('admin_otps')
                    ->where('invitation_token', $inv->token)
                    ->where('used', false)
                    ->where('expires_at', '>', now())
                    ->latest()
                    ->value('otp_code');

                return [
                    'id'              => $inv->id,
                    'email'           => $inv->email,
                    'token'           => $inv->token,
                    'invite_url'      => url('/invite/register/' . $inv->token),
                    'status'          => $status,
                    'status_label'    => $isUsed ? 'Sudah Terdaftar' : ($isExpired ? 'Kadaluarsa' : 'Menunggu Pendaftaran'),
                    'expires_at'      => date('d M Y, H:i', strtotime($inv->expires_at)),
                    'used_at'         => $inv->used_at ? date('d M Y, H:i', strtotime($inv->used_at)) : null,
                    'created_at'      => date('d M Y, H:i', strtotime($inv->created_at)),
                    'invited_by_name' => $inv->invited_by_name ?? 'Super Admin',
                    'active_otp'      => $latestOtp,
                ];
            });

        return response()->json([
            'success'     => true,
            'max_admin'   => self::MAX_ADMIN,
            'admin_count' => $admins->count(),
            'admins'      => $admins,
            'invitations' => $invitations,
        ]);
    }

    /**
     * Super Admin mencabut/menghapus akun Admin.
     */
    public function revokeAdmin(int $id): JsonResponse
    {
        $admin = User::where('id', $id)->first();

        if (!$admin) {
            return response()->json([
                'success' => false,
                'message' => 'Admin tidak ditemukan.',
            ], 404);
        }

        if ($admin->role === 'super_admin') {
            return response()->json([
                'success' => false,
                'message' => 'Akun Super Admin tidak dapat dicabut.',
            ], 403);
        }

        $email = $admin->email;
        $username = $admin->username;
        $admin->delete();

        // Hapus juga status invitation lama agar email bisa diundang lagi jika perlu
        if ($email) {
            DB::table('admin_invitations')->where('email', $email)->delete();
            DB::table('admin_otps')->where('email', $email)->delete();
        }

        return response()->json([
            'success' => true,
            'message' => "Akun Admin '{$username}' berhasil dicabut dan slot admin kini bertambah.",
        ]);
    }

    /**
     * Super Admin membatalkan undangan yang masih pending.
     */
    public function cancelInvite(int $id): JsonResponse
    {
        $invitation = DB::table('admin_invitations')->where('id', $id)->first();

        if (!$invitation) {
            return response()->json([
                'success' => false,
                'message' => 'Undangan tidak ditemukan.',
            ], 404);
        }

        DB::table('admin_otps')->where('invitation_token', $invitation->token)->delete();
        DB::table('admin_invitations')->where('id', $id)->delete();

        return response()->json([
            'success' => true,
            'message' => "Undangan untuk {$invitation->email} berhasil dibatalkan.",
        ]);
    }
}
