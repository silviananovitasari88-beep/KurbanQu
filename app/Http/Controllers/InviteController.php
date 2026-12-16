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
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class InviteController extends Controller
{
    const MAX_ADMIN = 5;

    private const SESI_DETIK = 1800; // jeda isi form -> kode
    private const BATAS = 5;
    private const DETIK = 900;

    public function __construct(private TwoFactor $tf)
    {
    }

    // ---------- Superadmin ----------

    public function buatUndangan(): JsonResponse
    {
        if (self::kuotaPenuh()) {
            return response()->json(['message' => $this->pesanKuota()], 422);
        }

        $token = Str::random(48);
        $kedaluwarsa = now()->addHours(24);

        $id = DB::table('admin_invitations')->insertGetId([
            'token'      => $token,
            'invited_by' => auth()->id(),
            'expires_at' => $kedaluwarsa,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Audit::catat('undangan_dibuat', null, (string) $id);

        return response()->json([
            'id'         => $id,
            'invite_url' => url('/invite/register/' . $token),
            'expires_at' => $kedaluwarsa->toIso8601String(),
        ]);
    }

    public function daftar(): JsonResponse
    {
        $admin = User::where('role', 'admin')->orderBy('id')->get()->map(fn (User $u) => [
            'id'         => $u->id,
            'username'   => $u->username,
            'is_active'  => (bool) $u->is_active,
            'two_factor' => $u->two_factor_confirmed_at !== null,
            'created_at' => optional($u->created_at)->toIso8601String(),
        ]);

        $undangan = DB::table('admin_invitations')
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(fn ($i) => [
                'id'         => $i->id,
                'invite_url' => url('/invite/register/' . $i->token),
                'expires_at' => \Illuminate\Support\Carbon::parse($i->expires_at)->toIso8601String(),
            ]);

        return response()->json([
            'max_admin'   => self::MAX_ADMIN,
            'admin_aktif' => $admin->where('is_active', true)->count(),
            'admins'      => $admin->values(),
            'undangan'    => $undangan,
        ]);
    }

    public function batalkanUndangan(int $id): JsonResponse
    {
        $hapus = DB::table('admin_invitations')->where('id', $id)->whereNull('used_at')->delete();

        if (!$hapus) {
            return response()->json(['message' => 'Undangan tidak ditemukan atau sudah dipakai.'], 422);
        }

        Audit::catat('undangan_dibatalkan', null, (string) $id);

        return response()->json(['message' => 'Undangan dibatalkan.']);
    }

    // ---------- Calon admin (lewat tautan) ----------

    public function showRegister(string $token)
    {
        if (Auth::check()) {
            return redirect()->route('admin.dashboard');
        }

        $inv = DB::table('admin_invitations')->where('token', $token)->first();

        if (!$inv) {
            return $this->tidakValid('Tautan tidak ditemukan', 'Tautan undangan ini tidak valid. Minta tautan baru ke superadmin.');
        }
        if ($inv->used_at !== null) {
            return $this->tidakValid('Tautan sudah dipakai', 'Tautan ini sudah dipakai untuk mendaftar. Silakan masuk dengan akun Anda.', true);
        }
        if (now()->greaterThan($inv->expires_at)) {
            return $this->tidakValid('Tautan kedaluwarsa', 'Masa berlaku tautan sudah habis. Minta tautan baru ke superadmin.');
        }
        if (self::kuotaPenuh()) {
            return $this->tidakValid('Kuota admin penuh', $this->pesanKuota());
        }

        return view('auth.invite-register', [
            'token'     => $token,
            'expiresAt' => \Illuminate\Support\Carbon::parse($inv->expires_at)->format('d M Y, H:i'),
        ]);
    }

    // Langkah 1: simpan username + hash password di session, buat secret dan QR.
    public function start(Request $request, string $token): JsonResponse
    {
        if ($gagal = $this->cekUndangan($token)) {
            return $gagal;
        }

        $v = Validator::make($request->all(), [
            'username' => ['required', 'string', 'min:3', 'max:30', 'regex:/^[A-Za-z0-9_.-]+$/', 'unique:users,username'],
            'password' => ['required', 'string', 'min:8', 'max:100', 'confirmed'],
        ], [
            'username.required' => 'Username wajib diisi.',
            'username.min'      => 'Username minimal 3 karakter.',
            'username.max'      => 'Username maksimal 30 karakter.',
            'username.regex'    => 'Username hanya boleh huruf, angka, titik, garis bawah, dan strip.',
            'username.unique'   => 'Username sudah dipakai. Pilih yang lain.',
            'password.required' => 'Password wajib diisi.',
            'password.min'      => 'Password minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
        ]);

        if ($v->fails()) {
            return response()->json(['message' => $v->errors()->first()], 422);
        }

        $secret = $this->tf->generateSecret();

        $request->session()->put('invite_reg', [
            'token'    => $token,
            'username' => $request->input('username'),
            'password' => Hash::make($request->input('password')), // yang disimpan hash-nya
            'secret'   => $secret,
            'at'       => now()->timestamp,
        ]);

        return response()->json([
            'qr_svg' => $this->tf->qrSvg($request->input('username'), $secret),
            'secret' => $secret,
        ]);
    }

    // Langkah 2: kode benar -> baru akun dibuat (satu transaksi), 8 kode cadangan, langsung masuk.
    public function confirm(Request $request, string $token): JsonResponse
    {
        $code = $request->validate(['code' => 'required|string|max:20'])['code'];

        if ($gagal = $this->cekUndangan($token)) {
            return $gagal;
        }

        $reg = $request->session()->get('invite_reg');
        if (!$reg || $reg['token'] !== $token || now()->timestamp - $reg['at'] > self::SESI_DETIK) {
            $request->session()->forget('invite_reg');

            return response()->json(['message' => 'Sesi pendaftaran habis. Isi data lagi dari awal.', 'restart' => true], 422);
        }

        $key = 'invite:' . $token . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, self::BATAS)) {
            return response()->json(['message' => 'Terlalu banyak percobaan. Coba lagi beberapa menit lagi.'], 429);
        }

        if (!$this->tf->verifySecret($reg['secret'], $code)) {
            RateLimiter::hit($key, self::DETIK);
            Audit::catat('2fa_gagal', $reg['username']);

            return response()->json(['message' => 'Kode salah. Cek jam HP lalu coba lagi.'], 401);
        }

        $kode = $this->tf->newRecoveryCodes();

        $hasil = DB::transaction(function () use ($token, $reg, $kode) {
            $inv = DB::table('admin_invitations')
                ->where('token', $token)
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            if (!$inv) {
                return ['status' => 'undangan'];
            }
            if (self::kuotaPenuh()) {
                return ['status' => 'kuota'];
            }
            if (User::where('username', $reg['username'])->exists()) {
                return ['status' => 'username'];
            }

            $user = new User();
            $user->forceFill([
                'username'                  => $reg['username'],
                'name'                      => $reg['username'],
                'password'                  => $reg['password'],
                'role'                      => 'admin',
                'is_active'                 => true,
                'two_factor_secret'         => $reg['secret'],
                'two_factor_confirmed_at'   => now(),
                'two_factor_recovery_codes' => $kode['hashed'],
                'two_factor_last_ts'        => intdiv(now()->timestamp, 30),
            ])->save();

            DB::table('admin_invitations')->where('id', $inv->id)->update([
                'used_at'    => now(),
                'updated_at' => now(),
            ]);

            return ['status' => 'ok', 'user' => $user, 'inv' => $inv->id];
        });

        if ($hasil['status'] !== 'ok') {
            $pesan = [
                'undangan' => 'Tautan sudah dipakai atau kedaluwarsa.',
                'kuota'    => $this->pesanKuota(),
                'username' => 'Username sudah dipakai. Isi data lagi dengan username lain.',
            ][$hasil['status']];

            return response()->json(['message' => $pesan, 'restart' => $hasil['status'] === 'username'], $hasil['status'] === 'undangan' ? 410 : 422);
        }

        RateLimiter::clear($key);
        $user = $hasil['user'];

        Audit::catat('undangan_dipakai', $user->username, (string) $hasil['inv']);
        Audit::catat('2fa_aktif', $user->username, (string) $user->id);

        Auth::login($user);
        // migrate: ID session baru, token CSRF halaman tetap berlaku.
        $request->session()->migrate(true);
        $request->session()->forget('invite_reg');
        Audit::catat('login_berhasil', $user->username, (string) $user->id, ['via' => 'undangan']);

        return response()->json([
            'recovery_codes' => $kode['plain'],
            'redirect'       => route('admin.dashboard', [], false),
        ]);
    }

    // ---------- Pembantu ----------

    // Admin aktif = role admin dan is_active. Superadmin tidak dihitung.
    public static function kuotaPenuh(): bool
    {
        return User::where('role', 'admin')->where('is_active', true)->count() >= self::MAX_ADMIN;
    }

    private function pesanKuota(): string
    {
        return 'Batas ' . self::MAX_ADMIN . ' admin aktif sudah tercapai. Nonaktifkan salah satu admin dulu.';
    }

    private function cekUndangan(string $token): ?JsonResponse
    {
        $ada = DB::table('admin_invitations')
            ->where('token', $token)
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->exists();

        if (!$ada) {
            return response()->json(['message' => 'Tautan sudah dipakai atau kedaluwarsa.'], 410);
        }
        if (self::kuotaPenuh()) {
            return response()->json(['message' => $this->pesanKuota()], 422);
        }

        return null;
    }

    private function tidakValid(string $judul, string $pesan, bool $bisaMasuk = false)
    {
        return view('auth.invite-invalid', ['title' => $judul, 'message' => $pesan, 'canLogin' => $bisaMasuk]);
    }
}
