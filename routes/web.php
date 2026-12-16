<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InviteController;
use App\Http\Controllers\PeriodeController;
use App\Http\Controllers\SuperAdminController;
use App\Http\Controllers\TrackingController;
use App\Http\Controllers\WargaQrController;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

// Warga satu wifi masjid berbagi satu IP, jadi batas per IP dibuat longgar.
RateLimiter::for('warga', function (Request $r) {
    $nkk = preg_replace('/\D+/', '', (string) $r->input('nkk', ''));

    return [
        Limit::perMinute(10)->by($r->ip() . '|' . $nkk),
        Limit::perMinute(90)->by($r->ip()),
    ];
});

// ---- Auth ----
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('auth.login');
    // Pembatasan percobaan ada di AuthController (5 gagal per 15 menit).
    Route::post('/auth/login', [AuthController::class, 'login'])->name('auth.do-login');
    Route::post('/auth/2fa', [AuthController::class, 'verify2fa'])->name('auth.2fa');
    Route::get('/auth/2fa/setup', [AuthController::class, 'setup2faShow'])->name('auth.2fa.setup');
    Route::post('/auth/2fa/setup', [AuthController::class, 'setup2faConfirm']);
});

Route::get('/admin/login', [AuthController::class, 'showLogin'])->name('admin.login');

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('auth.logout');

// ---- Admin (halaman) ----
Route::middleware(['auth', 'aktif'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('dashboard');
    Route::get('/', [AdminController::class, 'dashboard']);
});

// ---- Undangan admin: pendaftaran lewat tautan sekali pakai ----
Route::middleware('throttle:30,1')->group(function () {
    Route::get('/invite/register/{token}', [InviteController::class, 'showRegister'])->name('invite.register');
    Route::post('/invite/register/{token}/start', [InviteController::class, 'start']);
    Route::post('/invite/register/{token}/confirm', [InviteController::class, 'confirm']);
});

// ---- Kelola admin: khusus superadmin ----
Route::middleware(['auth', 'aktif', 'role:super_admin'])->prefix('super-admin/api')->group(function () {
    Route::get('/admins', [InviteController::class, 'daftar']);
    Route::post('/invite', [InviteController::class, 'buatUndangan']);
    Route::delete('/invite/{id}', [InviteController::class, 'batalkanUndangan']);
    Route::post('/admin/{id}/toggle', [SuperAdminController::class, 'toggle']);
    Route::post('/admin/{id}/reset-2fa', [SuperAdminController::class, 'reset2fa']);
});

// ---- Halaman utama ----
Route::get('/', [HomeController::class, 'index'])->name('home');

// ---- Warga QR & Login ----
Route::middleware('throttle:warga')->group(function () {
    Route::post('/warga/download-qr', [WargaQrController::class, 'download'])
        ->middleware('warga.sesi:tandai')->name('warga.download-qr');
    Route::post('/warga/login', [WargaQrController::class, 'login'])
        ->middleware('warga.sesi:tandai')->name('warga.login');
});
Route::get('/warga/status', [WargaQrController::class, 'status'])
    ->middleware('warga.sesi:cek')->name('warga.status');

// ---- API publik (halaman warga) ----
Route::get('/api/tracking', [TrackingController::class, 'getSteps']);
Route::get('/api/settings', [AdminController::class, 'getSettings']);
Route::get('/api/scan-validation', [AdminController::class, 'getQrScanValidation']);
Route::get('/api/stok', [AdminController::class, 'getStokPublik']);   // angka saja
Route::get('/api/hewan', [PeriodeController::class, 'getHewan']);
Route::get('/api/mudhohi', [PeriodeController::class, 'getMudhohi']);

// ---- API admin: wajib login dan akun aktif ----
Route::middleware(['auth', 'aktif'])->group(function () {
    Route::delete('/admin/api/warga/{noKk}', [PeriodeController::class, 'deleteWarga'])->name('admin.delete-warga');
    Route::get('/admin/api/penerima/list', [PeriodeController::class, 'getPenerimaList']);
    Route::post('/simpan-penerima', [PeriodeController::class, 'simpanPenerima']);

    Route::get('/admin/api/distribusi/snapshot', [PeriodeController::class, 'distribusiSnapshot']);
    Route::post('/admin/api/distribusi/{idStok}/manual', [AdminController::class, 'updateDistribusiManual']);
    Route::post('/admin/api/distribusi/{idStok}/batalkan', [AdminController::class, 'batalkanDistribusi']);
    Route::delete('/admin/api/import-temp', [AdminController::class, 'deleteTempImport']);

    Route::post('/admin/api/tracking/reset', [TrackingController::class, 'reset']);
    Route::post('/admin/api/tracking/{urutan}', [TrackingController::class, 'updateStep']);

    Route::get('/admin/api/hewan', [PeriodeController::class, 'getHewan']);
    Route::post('/admin/api/hewan', [PeriodeController::class, 'storeHewan']);
    Route::delete('/admin/api/hewan/{idHewan}', [PeriodeController::class, 'deleteHewan']);
    Route::get('/admin/api/mudhohi', [PeriodeController::class, 'getMudhohi']);
    Route::post('/admin/api/mudhohi', [AdminController::class, 'storeMudhohi']);
    Route::delete('/admin/api/mudhohi/{idMudhohi}', [AdminController::class, 'deleteMudhohi']);

    Route::get('/admin/api/rekap-tahunan', [PeriodeController::class, 'rekapTahunan']);
    Route::post('/admin/api/periode/mulai', [PeriodeController::class, 'mulaiPeriodeBaru']);
    Route::put('/admin/api/periode/{id}', [PeriodeController::class, 'ubahPeriode']);
    Route::get('/admin/api/audit-log', [PeriodeController::class, 'daftarAudit']);

    Route::post('/admin/api/settings', [AdminController::class, 'saveSettings']);
    Route::get('/admin/api/scan/{qrCode}', [AdminController::class, 'scanByQrCode']);

    Route::get('/admin/api/stok', [AdminController::class, 'getStok']);
    Route::post('/admin/api/stok/tambah', [AdminController::class, 'tambahStok']);
    Route::post('/admin/api/stok/atur', [AdminController::class, 'aturStok']);

    // Aksi berbahaya: hanya superadmin
    Route::middleware('role:super_admin')->group(function () {
        Route::post('/admin/api/periode/reset-uji', [PeriodeController::class, 'resetUji']);
        Route::delete('/admin/api/periode/{id}', [PeriodeController::class, 'hapusPeriode']);
        Route::post('/admin/api/stok/reset-uji', [AdminController::class, 'resetUjiStok']);
        Route::put('/admin/api/stok/mutasi/{id}', [AdminController::class, 'ubahStok']);
        Route::delete('/admin/api/stok/mutasi/{id}', [AdminController::class, 'hapusStok']);
        Route::post('/admin/api/stok/mutasi/{id}/pulihkan', [AdminController::class, 'pulihkanStok']);
        Route::delete('/admin/api/penerima', [PeriodeController::class, 'clearPenerimaData']);
        Route::delete('/admin/api/penerima/clear-all', [PeriodeController::class, 'clearPenerimaData']);
    });
});
