<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Audit;
use App\Services\TwoFactor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

class AuthController extends Controller
{
    private const BATAS = 5;           // percobaan gagal
    private const DETIK = 900;         // per 15 menit
    private const PENDING_DETIK = 300; // jeda password -> kode

    public function __construct(private TwoFactor $tf)
    {
    }

    public function showLogin()
    {
        if (Auth::check()) {
            return redirect()->route('admin.dashboard');
        }

        return view('auth.login');
    }

    // Langkah 1: cek password. Belum login, hanya menandai lolos password di session.
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'username' => 'required|string|max:100',
            'password' => 'required|string|max:200',
        ]);

        $username = $data['username'];
        $key = 'login:' . strtolower($username) . '|' . $request->ip();

        if ($tolak = $this->terlaluBanyak($key)) {
            return $tolak;
        }

        $user = User::where('username', $username)->first();
        // Hash palsu supaya waktu respons sama untuk username yang tidak ada.
        $benar = Hash::check($data['password'], $user?->password ?? Hash::make('tidak-ada'))
            && $user && $user->is_active;

        if (!$benar) {
            RateLimiter::hit($key, self::DETIK);
            Audit::catat('login_gagal', $username);

            return response()->json(['message' => 'Username atau password salah.'], 401);
        }

        RateLimiter::clear($key);
        // migrate (bukan regenerate): ID session baru, tapi token CSRF halaman tetap berlaku.
        $request->session()->migrate(true);
        $request->session()->forget('setup_secret');
        $request->session()->put('pending_2fa', [
            'id' => $user->id,
            'at' => now()->timestamp,
        ]);

        return response()->json(['next' => $this->sudahAktif($user) ? 'code' : 'setup']);
    }

    // Langkah 2: kode Authenticator atau kode cadangan.
    public function verify2fa(Request $request): JsonResponse
    {
        $code = $request->validate(['code' => 'required|string|max:20'])['code'];

        $user = $this->pendingUser($request, false);
        if (!$user) {
            return $this->sesiHabis();
        }

        $key = '2fa:' . $user->id . '|' . $request->ip();
        if ($tolak = $this->terlaluBanyak($key)) {
            return $tolak;
        }

        $via = $this->tf->verify($user, $code) ? 'totp'
            : ($this->tf->useRecoveryCode($user, $code) ? 'cadangan' : null);

        if (!$via) {
            RateLimiter::hit($key, self::DETIK);
            Audit::catat('2fa_gagal', $user->username, (string) $user->id);

            return response()->json(['message' => 'Kode salah atau sudah dipakai.'], 401);
        }

        RateLimiter::clear($key);

        return $this->masuk($request, $user, $via);
    }

    // Akun yang belum punya 2FA: tampilkan QR (secret bertahan selama sesi setup).
    public function setup2faShow(Request $request): JsonResponse
    {
        $user = $this->pendingUser($request, true);
        if (!$user) {
            return $this->sesiHabis();
        }

        $secret = $request->session()->get('setup_secret') ?? $this->tf->generateSecret();
        $request->session()->put('setup_secret', $secret);

        return response()->json([
            'qr_svg' => $this->tf->qrSvg($user->username, $secret),
            'secret' => $secret,
        ]);
    }

    // Kode benar -> simpan secret, buat 8 kode cadangan (tampil sekali), langsung masuk.
    public function setup2faConfirm(Request $request): JsonResponse
    {
        $code = $request->validate(['code' => 'required|string|max:20'])['code'];

        $user = $this->pendingUser($request, true);
        if (!$user) {
            return $this->sesiHabis();
        }

        $secret = $request->session()->get('setup_secret');
        if (!$secret) {
            return response()->json(['message' => 'Muat ulang halaman lalu scan QR lagi.'], 422);
        }

        $key = '2fa:' . $user->id . '|' . $request->ip();
        if ($tolak = $this->terlaluBanyak($key)) {
            return $tolak;
        }

        if (!$this->tf->verifySecret($secret, $code)) {
            RateLimiter::hit($key, self::DETIK);
            Audit::catat('2fa_gagal', $user->username, (string) $user->id);

            return response()->json(['message' => 'Kode salah. Cek jam HP lalu coba lagi.'], 401);
        }

        $kode = $this->tf->newRecoveryCodes();

        $disimpan = DB::transaction(function () use ($user, $secret, $kode) {
            $baris = User::whereKey($user->id)->lockForUpdate()->first();
            if ($this->sudahAktif($baris)) {
                return false;
            }

            $baris->forceFill([
                'two_factor_secret'         => $secret,
                'two_factor_confirmed_at'   => now(),
                'two_factor_recovery_codes' => $kode['hashed'],
                'two_factor_last_ts'        => intdiv(now()->timestamp, 30), // kode ini tak bisa dipakai login lagi
            ])->save();

            return true;
        });

        if (!$disimpan) {
            return $this->sesiHabis();
        }

        RateLimiter::clear($key);
        Audit::catat('2fa_aktif', $user->username, (string) $user->id);

        return $this->masuk($request, $user->refresh(), 'aktivasi', ['recovery_codes' => $kode['plain']]);
    }

    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('auth.login');
    }

    private function masuk(Request $request, User $user, string $via, array $tambahan = []): JsonResponse
    {
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->forget(['pending_2fa', 'setup_secret']);
        Audit::catat('login_berhasil', $user->username, (string) $user->id, ['via' => $via]);

        // Dashboard superadmin menyusul di tahap berikutnya, sementara semua ke dashboard admin.
        return response()->json($tambahan + ['redirect' => route('admin.dashboard', [], false)]);
    }

    private function sudahAktif(User $user): bool
    {
        return $user->two_factor_confirmed_at !== null && $user->two_factor_secret !== null;
    }

    // $setup true = butuh akun yang belum punya 2FA; false = butuh yang sudah punya.
    private function pendingUser(Request $request, bool $setup): ?User
    {
        $p = $request->session()->get('pending_2fa');

        if ($p && now()->timestamp - $p['at'] <= self::PENDING_DETIK) {
            $user = User::find($p['id']);
            if ($user && $user->is_active && $this->sudahAktif($user) !== $setup) {
                return $user;
            }
        }

        $request->session()->forget(['pending_2fa', 'setup_secret']);

        return null;
    }

    private function sesiHabis(): JsonResponse
    {
        return response()->json(['message' => 'Sesi login habis. Silakan masuk lagi.', 'restart' => true], 401);
    }

    private function terlaluBanyak(string $key): ?JsonResponse
    {
        if (!RateLimiter::tooManyAttempts($key, self::BATAS)) {
            return null;
        }

        $detik = RateLimiter::availableIn($key);

        return response()->json([
            'message'     => 'Terlalu banyak percobaan. Coba lagi dalam ' . (int) ceil($detik / 60) . ' menit.',
            'retry_after' => $detik,
        ], 429);
    }
}