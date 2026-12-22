<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

class WargaQrController extends Controller
{
    // Yang dihitung hanya percobaan gagal. Batas per IP longgar karena warga berbagi wifi masjid.
    private const GAGAL_PER_KK = 5;
    private const GAGAL_PER_IP = 40;
    private const JEDA_DETIK   = 900;

    // Isi QR: kode penerima + tanda tangan rahasia. Tanpa APP_KEY server, QR tidak bisa ditiru.
    public static function kodeQr($idPenerima, $noKk, $periodeId): string
    {
        $kode  = 'P' . str_pad((string) (int) $idPenerima, 5, '0', STR_PAD_LEFT);
        $tanda = hash_hmac('sha256', $kode . '|' . $noKk . '|' . (int) $periodeId, (string) config('app.key'));
        return $kode . '-' . strtoupper(substr($tanda, 0, 10));
    }

    private function periodeAktifId()
    {
        return DB::table('periode_kurban')->where('is_aktif', true)->value('id');
    }

    // Nomor antrian terakhir di periode aktif saja, jadi tiap periode mulai lagi dari 1.
    // Baris periode dikunci supaya dua warga yang login bersamaan tidak dapat nomor sama.
    private function antrianTerakhir(): int
    {
        $periodeId = DB::table('periode_kurban')->where('is_aktif', true)->lockForUpdate()->value('id');

        return (int) DB::table('distribusi as d')
            ->join('qr as q', 'q.id_qr', '=', 'd.QR_id_qr')
            ->where('d.periode_id', $periodeId)
            ->max('q.no_antrian');
    }

    // Warga yang hanya ada di arsip tahun lalu tidak boleh ambil di periode ini
    private function belumTerdaftar(string $nkk): ?JsonResponse
    {
        $baris = DB::table('distribusi')->where('warga_no_kk', $nkk)->pluck('periode_id');
        if ($baris->isEmpty() || $baris->contains($this->periodeAktifId())) {
            return null;
        }
        return response()->json([
            'success' => false,
            'message' => 'Anda belum terdaftar sebagai penerima di periode ini. Hubungi panitia.',
        ], 403);
    }

    // Perkiraan jam = sekarang + 15 menit x (antrian di depan yang belum ambil + 1).
    // Dihitung sekali per QR lalu disimpan, supaya jamnya tidak mundur tiap halaman dibuka.
    private function perkiraanJam($idQr): ?string
    {
        $siap = DB::table('tracking_steps')->where('urutan', 5)->where('status', 'done')->value('time');
        if (!$siap || !$idQr) {
            return null;
        }

        return Cache::remember('perkiraan-jam:' . $idQr . ':' . md5($siap), 43200, function () use ($idQr) {
            $no = (int) DB::table('qr')->where('id_qr', $idQr)->value('no_antrian');
            $diDepan = DB::table('distribusi as d')
                ->join('qr as q', 'q.id_qr', '=', 'd.QR_id_qr')
                ->where('d.periode_id', $this->periodeAktifId())
                ->where('q.no_antrian', '<', $no)
                ->whereNotIn('d.st_pengambilan', ['selesai', 'diambil'])
                ->count();

            return now()->addMinutes(15 * ($diDepan + 1))->format('H:i') . ' WIB (perkiraan)';
        });
    }

    private function kunciGagal(Request $request, string $nkk): array
    {
        return [
            'warga-gagal-kk:' . $request->ip() . '|' . $nkk => self::GAGAL_PER_KK,
            'warga-gagal-ip:' . $request->ip()              => self::GAGAL_PER_IP,
        ];
    }

    private function terlaluSeringGagal(Request $request, string $nkk): ?JsonResponse
    {
        foreach ($this->kunciGagal($request, $nkk) as $kunci => $batas) {
            if (RateLimiter::tooManyAttempts($kunci, $batas)) {
                $menit = max(1, (int) ceil(RateLimiter::availableIn($kunci) / 60));
                return response()->json([
                    'success' => false,
                    'message' => "Terlalu banyak percobaan gagal. Coba lagi {$menit} menit lagi atau hubungi panitia.",
                ], 429);
            }
        }
        return null;
    }

    private function catatGagal(Request $request, string $nkk): void
    {
        foreach (array_keys($this->kunciGagal($request, $nkk)) as $kunci) {
            RateLimiter::hit($kunci, self::JEDA_DETIK);
        }
    }

    /**
     * Download QR Code sebagai PNG untuk warga penerima.
     * POST /warga/download-qr
     */
    public function download(Request $request)
    {
        // ── 1. Validasi input ────────────────────────────────────────────────
        $data = $request->validate([
            'nkk'  => ['required', 'string'],
            'nama' => ['required', 'string'],
        ]);

        $nkk            = preg_replace('/\D+/', '', $data['nkk']);
        $nama           = trim($data['nama']);
        $normalizedNama = strtolower(preg_replace('/\s+/', ' ', $nama));

        if ($tolak = $this->terlaluSeringGagal($request, $nkk)) {
            return $tolak;
        }

        // ── 2. Cari warga di database ────────────────────────────────────────
        $warga = DB::table('warga')
            ->where('no_kk', $nkk)
            ->whereRaw('LOWER(TRIM(nama_kk)) = ?', [$normalizedNama])
            ->first();

        // Update status login & download_qr untuk admin
       // ✅ GANTI bagian update & insert fallback di method download()

if ($warga) {
    if ($tolak = $this->belumTerdaftar((string) $warga->no_kk)) {
        return $tolak;
    }

    DB::table('distribusi')
        ->where('warga_no_kk', $warga->no_kk)
        ->where('periode_id', $this->periodeAktifId())
        ->update([
            'login'        => 'sudah_login',      // ← kolom yang dibaca admin
            'dowload_qr'   => 'sudah_login',
            'status_login' => 'Sudah Login',
        ]);

    // Hanya insert jika memang belum ada (login ulang tidak boleh membuat baris dobel)
    $adaDistribusi = DB::table('distribusi')->where('warga_no_kk', $warga->no_kk)->exists();
    if (!$adaDistribusi) {
        DB::table('distribusi')->insert([
            'warga_no_kk'    => $warga->no_kk,
            'st_pengambilan' => 'pending',
            'mtd_pengambilan' => null,
            'login'          => 'sudah_login',
            'dowload_qr'     => 'sudah_login',
            'status_login'   => 'Sudah Login',
            'periode_id'     => DB::table('periode_kurban')->where('is_aktif', true)->value('id'),
        ]);
    }
}



        // ── 3. Guard: warga harus ada ────────────────────────────────────────
        if (!$warga) {
            $this->catatGagal($request, $nkk);
        }
        if (!$warga || empty($warga->id_penerima)) {
            return response()->json([
                'success' => false,
                'message' => 'Data warga tidak ditemukan atau belum memiliki ID penerima. Hubungi admin.',
            ], 404);
        }

        // ── 4. Isi QR bertanda tangan; yang ditulis di kartu hanya P00000 ────
        $idPenerima = (int) $warga->id_penerima;
        $qrPayload  = self::kodeQr($idPenerima, $warga->no_kk, $this->periodeAktifId());
        $kodeTampil = strtok($qrPayload, '-');

        // ── 4. Ambil data QR (no antrian, sesi, lokasi, jam) ─────────────────
        $qrData = null;
        if (!empty($warga->QR_id_qr)) {
            $qrData = DB::table('qr')
                ->where('id_qr', $warga->QR_id_qr)
                ->first();
        }

        // ⭐ FIX: baca dulu no_antrian yang sudah ada (kalau ada) SEBELUM masuk
        // ke blok if/elseif di bawah. Tanpa baris ini, $noAntrian selalu dianggap
        // kosong setiap kali method download() dipanggil ulang (misalnya warga
        // klik "Simpan QR ke Galeri" lebih dari sekali), sehingga sistem generate
        // nomor antrian BARU tiap kali dan menimpa nomor yang sudah dikunci
        // sebelumnya. Ini adalah penyebab utama nomor antrian jadi ikut urutan
        // ID/CSV saat proses download dilakukan berurutan.
        $noAntrian = $qrData->no_antrian ?? null;

        // Jika belum memiliki QR_id_qr (belum pernah akses/login), buat record QR baru
        if (empty($warga->QR_id_qr)) {
            DB::transaction(function () use ($warga, &$noAntrian, &$qrData) {
                // Ambil nomor antrian terakhir
                $max = $this->antrianTerakhir();
                $noAntrian = $max + 1;

                // Insert ke tabel QR
                $idQr = DB::table('qr')->insertGetId([
                    'no_antrian'      => $noAntrian,
                    'dur_sesi'        => 15,
                    'loc_pengambilan' => 'Masjid Al-Ikhlas', // Default
                    'jam_pengambilan' => null,
                ]);

                // Update Warga
                DB::table('warga')->where('no_kk', $warga->no_kk)->update(['QR_id_qr' => $idQr]);

                // Update Distribusi
                DB::table('distribusi')->where('warga_no_kk', $warga->no_kk)->where('periode_id', $this->periodeAktifId())->update(['QR_id_qr' => $idQr]);

                $qrData = DB::table('qr')->where('id_qr', $idQr)->first();
            });
        } elseif (empty($noAntrian)) {
            // Kasus edge case: punya QR_id_qr tapi no_antrian kosong
            DB::transaction(function () use ($warga, &$noAntrian) {
                $max = $this->antrianTerakhir();
                $next = $max + 1;
                DB::table('qr')->where('id_qr', $warga->QR_id_qr)->update(['no_antrian' => $next]);
                $noAntrian = $next;
            });
        }

        // Jika masih gagal mendapatkan nomor antrian, fallback terakhir
        if (empty($noAntrian)) {
            $noAntrian = $idPenerima;
        }

       $durSesi        = $qrData->dur_sesi       ?? 15; // menit, default 15

        // ✅ FIX: ambil lokasi dari settings.json (real-time, bisa diubah admin)
        //    bukan dari qr.loc_pengambilan yang di-hardcode saat insert
        $locPengambilan = 'Masjid Al-Ikhlas'; // fallback default
        if (\Illuminate\Support\Facades\Storage::disk('local')->exists('settings.json')) {
            $settingsData = json_decode(\Illuminate\Support\Facades\Storage::disk('local')->get('settings.json'), true);
            if (!empty($settingsData['lokasi_pengambilan'])) {
                $locPengambilan = $settingsData['lokasi_pengambilan'];
            }
        }

        $jamPengambilan = $qrData->jam_pengambilan ?? null;

        // ── 5. Cek Pengaturan Tanggal Pelaksanaan ──────────────────────────────
        $tanggalKurban = null;
        if (\Illuminate\Support\Facades\Storage::disk('local')->exists('settings.json')) {
            $settings = json_decode(\Illuminate\Support\Facades\Storage::disk('local')->get('settings.json'), true);
            $tanggalKurban = $settings['tanggal_kurban'] ?? null;
        }

        // Cek apakah ada progress tracking (any step active/done)
        $anyTrackingProgress = DB::table('tracking_steps')
            ->whereIn('status', ['active', 'done'])
            ->exists();

        $isBeforeHariH = false;
        if ($tanggalKurban) {
            $isBeforeHariH = now()->format('Y-m-d') < $tanggalKurban;
        } else {
            // Fallback jika belum di-set, gunakan status tracking
            $isBeforeHariH = !$anyTrackingProgress;
        }

       if (!$jamPengambilan) {
            if ($isBeforeHariH) {
                // Belum hari H — warga login H-1 atau H-2
                $jamPengambilan = 'Dikonfirmasi Hari H';
            } else {
                $jamPengambilan = $this->perkiraanJam($qrData->id_qr ?? null) ?? 'Menunggu proses kurban selesai';
            }
        } else {
            // Format dari DB
            try {
                $dt = new \DateTime($jamPengambilan);
                $jamPengambilan = $dt->format('H:i') . ' WIB';
            } catch (\Throwable $e) {
                $jamPengambilan = (string) $jamPengambilan;
            }
        }

        // ── 5. Cek Imagick tersedia ──────────────────────────────────────────
        if (!extension_loaded('imagick') || !class_exists(\Imagick::class)) {
            $svg = $this->buildQrSvg(
                $qrPayload, $nama, $nkk,
                $noAntrian, $durSesi, $locPengambilan, $jamPengambilan
            );
            $downloadName = 'qr-kurban-' . $kodeTampil . '.svg';
            return response($svg, 200, [
                'Content-Type'        => 'image/svg+xml',
                'Content-Disposition' => 'attachment; filename="' . $downloadName . '"',
                'Cache-Control'       => 'no-store',
            ]);
        }

        // ── 6. Render PNG via Imagick ────────────────────────────────────────
        $svg = $this->buildQrSvg(
            $qrPayload, $nama, $nkk,
            $noAntrian, $durSesi, $locPengambilan, $jamPengambilan
        );
        $pngData = $this->renderPngWithImagick($svg);

        // ── 7. Catat status download ─────────────────────────────────────────
DB::table('warga')
    ->where('no_kk', $nkk)
    ->update([
        'last_login_at' => now(),
        'is_online' => true,
    ]);

        $downloadName = 'qr-kurban-' . $kodeTampil . '.png';

        return response($pngData, 200, [
            'Content-Type'        => 'image/png',
            'Content-Disposition' => 'attachment; filename="' . $downloadName . '"',
            'Content-Length'      => (string) strlen($pngData),
            'Cache-Control'       => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma'              => 'no-cache',
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // PRIVATE HELPERS
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Bangun SVG kartu QR lengkap dengan info antrian & jadwal.
     */
    private function buildQrSvg(
        string $qrPayload,
        string $nama,
        string $nkk,
        $noAntrian,
        $durSesi,
        string $locPengambilan,
        string $jamPengambilan
    ): string {
        $cardW = 420;
        $cardH = 680;
        $qrSize = 260;
        $qrX = ($cardW - $qrSize) / 2;
        $qrY = 64;

        $safeNama    = htmlspecialchars($nama,           ENT_QUOTES, 'UTF-8');
        // kartu bisa tersebar, jadi No KK cukup 4 digit terakhir
        $samarNkk    = str_repeat('*', max(0, strlen($nkk) - 4)) . substr($nkk, -4);
        $safeNkk     = htmlspecialchars($samarNkk,       ENT_QUOTES, 'UTF-8');
        $safePayload = htmlspecialchars(strtok($qrPayload, '-'), ENT_QUOTES, 'UTF-8');
        $safeLoc     = htmlspecialchars($locPengambilan, ENT_QUOTES, 'UTF-8');
        $safeJam     = htmlspecialchars($jamPengambilan, ENT_QUOTES, 'UTF-8');
        $safeAntrian = htmlspecialchars((string) $noAntrian, ENT_QUOTES, 'UTF-8');
        $safeDur     = htmlspecialchars((string) $durSesi,   ENT_QUOTES, 'UTF-8');

        // ── QR Code inner ────────────────────────────────────────────────────
        $qrInner = '';
        if (class_exists(\SimpleSoftwareIO\QrCode\Facades\QrCode::class)) {
            try {
                $rawSvg = \SimpleSoftwareIO\QrCode\Facades\QrCode::format('svg')
                    ->size($qrSize)
                    ->margin(1)
                    ->errorCorrection('H')
                    ->generate($qrPayload);

                $rawSvg = preg_replace('/<\?xml[^?]*\?>\s*/i', '', $rawSvg);
                $rawSvg = preg_replace('/<!DOCTYPE[^>]*>/i', '', $rawSvg);
                $rawSvg = preg_replace(
                    '/<svg([^>]*)>/i',
                    '<g transform="translate(' . $qrX . ',' . $qrY . ')">',
                    $rawSvg, 1
                );
                $rawSvg  = preg_replace('/<\/svg>\s*$/i', '</g>', $rawSvg, 1);
                $qrInner = $rawSvg;
            } catch (\Throwable $e) {
                $qrInner = $this->qrPlaceholder($qrPayload, $qrX, $qrY, $qrSize);
            }
        } else {
            $qrInner = $this->qrPlaceholder($qrPayload, $qrX, $qrY, $qrSize);
        }

        // ── Posisi elemen teks ───────────────────────────────────────────────
        $divY    = $qrY + $qrSize + 18;   // divider
        $namaY   = $divY + 34;            // nama
        $nkkY    = $namaY + 28;           // no kk
        $kodeY   = $nkkY + 24;            // kode QR

        $infoBoxY = $kodeY + 30;          // kotak info antrian
        $infoBoxH = 120;

        $footerY  = $infoBoxY + $infoBoxH + 16; // footer

        // Hitung waktu akhir sesi
        $durInt = (int) $durSesi;

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg"
     width="{$cardW}" height="{$cardH}"
     viewBox="0 0 {$cardW} {$cardH}">

  <!-- Latar kartu -->
  <rect width="{$cardW}" height="{$cardH}" rx="20" ry="20" fill="#fffdf9"/>

  <!-- Header strip emas -->
  <rect width="{$cardW}" height="48" rx="20" ry="20" fill="#c8922a"/>
  <rect x="0" y="26" width="{$cardW}" height="22" fill="#c8922a"/>
  <text x="50%" y="30" text-anchor="middle"
        font-family="Arial, sans-serif" font-size="13" font-weight="700"
        fill="#ffffff" letter-spacing="3">KURBAN QU</text>

  <!-- Kotak putih area QR -->
  <rect x="56" y="56" width="308" height="280" rx="14" ry="14"
        fill="#ffffff" stroke="#e4d5bf" stroke-width="1.5"/>

  <!-- QR Code -->
  {$qrInner}

  <!-- Divider -->
  <line x1="32" y1="{$divY}" x2="388" y2="{$divY}"
        stroke="#e4d5bf" stroke-width="1"/>

  <!-- Nama -->
  <text x="50%" y="{$namaY}"
        text-anchor="middle" font-family="Arial, sans-serif"
        font-size="20" font-weight="700" fill="#3d2510">{$safeNama}</text>

  <!-- No KK -->
  <text x="50%" y="{$nkkY}"
        text-anchor="middle" font-family="Arial, sans-serif"
        font-size="12" fill="#9a8060">No. KK: {$safeNkk}</text>

  <!-- Kode QR -->
  <text x="50%" y="{$kodeY}"
        text-anchor="middle" font-family="Arial, sans-serif"
        font-size="14" font-weight="700" fill="#c8922a"
        letter-spacing="2">{$safePayload}</text>

  <!-- ── Kotak Info Antrian ─────────────────────────────── -->
  <rect x="24" y="{$infoBoxY}" width="372" height="{$infoBoxH}"
        rx="12" ry="12" fill="#fdf6e9" stroke="#e4d5bf" stroke-width="1"/>

  <!-- Baris 1: No Antrian -->
  <text x="44" y="{$infoBoxY}" dy="28"
        font-family="Arial, sans-serif" font-size="11" fill="#9a8060">🔢 No. Antrian</text>
  <text x="388" y="{$infoBoxY}" dy="28"
        text-anchor="end" font-family="Arial, sans-serif"
        font-size="16" font-weight="700" fill="#3d2510">{$safeAntrian}</text>

  <!-- Divider tipis -->
  <line x1="36" y1="{$infoBoxY}" x2="384" y2="{$infoBoxY}"
        stroke="#eddfc0" stroke-width="0.8" transform="translate(0,38)"/>

  <!-- Baris 2: Durasi Sesi -->
  <text x="44" y="{$infoBoxY}" dy="58"
        font-family="Arial, sans-serif" font-size="11" fill="#9a8060">⏱ Durasi Sesi</text>
  <text x="388" y="{$infoBoxY}" dy="58"
        text-anchor="end" font-family="Arial, sans-serif"
        font-size="13" font-weight="600" fill="#3d2510">{$safeDur} menit</text>

  <!-- Baris 3: Lokasi -->
  <text x="44" y="{$infoBoxY}" dy="78"
        font-family="Arial, sans-serif" font-size="11" fill="#9a8060">📍 Lokasi</text>
  <text x="388" y="{$infoBoxY}" dy="78"
        text-anchor="end" font-family="Arial, sans-serif"
        font-size="12" font-weight="600" fill="#3d2510">{$safeLoc}</text>

  <!-- Baris 4: Jam -->
  <text x="44" y="{$infoBoxY}" dy="100"
        font-family="Arial, sans-serif" font-size="11" fill="#9a8060">🕐 Perkiraan Jam</text>
  <text x="388" y="{$infoBoxY}" dy="100"
        text-anchor="end" font-family="Arial, sans-serif"
        font-size="12" font-weight="700" fill="#c8922a">{$safeJam}</text>

  <!-- Footer -->
  <rect x="0" y="{$footerY}" width="{$cardW}" height="44" fill="#f3ead8"/>
  <rect x="0" y="{$footerY}" width="{$cardW}" height="44" rx="20" ry="20" fill="#f3ead8"/>
  <rect x="0" y="{$footerY}" width="{$cardW}" height="22" fill="#f3ead8"/>
  <text x="50%" y="{$footerY}" dy="28"
        text-anchor="middle" font-family="Arial, sans-serif"
        font-size="11" fill="#9a8060">Tunjukkan kartu ini saat pengambilan kurban</text>
</svg>
SVG;
    }

    private function qrPlaceholder(string $payload, float $x, float $y, int $size): string
    {
        $safe  = htmlspecialchars(strtok($payload, '-'), ENT_QUOTES, 'UTF-8');
        $textY = $y + $size / 2 + 8;
        return <<<SVG
<rect x="{$x}" y="{$y}" width="{$size}" height="{$size}" rx="8" fill="#f0ebe2"/>
<text x="50%" y="{$textY}" text-anchor="middle"
      font-family="monospace" font-size="18" font-weight="700"
      fill="#3d2510">{$safe}</text>
SVG;
    }

    private function renderPngWithImagick(string $svg): string
    {
        $imagick = new \Imagick();
        $imagick->setBackgroundColor(new \ImagickPixel('white'));
        $imagick->setResolution(144, 144);
        $imagick->readImageBlob($svg);
        $imagick->setImageFormat('png');
        $imagick->setImageCompressionQuality(95);
        $imagick->setImageBackgroundColor(new \ImagickPixel('white'));
        $imagick->flattenImages();

        $pngData = $imagick->getImageBlob();
        $imagick->clear();
        $imagick->destroy();

        return $pngData;
    

    }  // ← penutup renderPngWithImagick

    public function login(Request $request)
    {
        $data = $request->validate([
            'nkk'  => ['required', 'string'],
            'nama' => ['required', 'string'],
        ]);

    $nkk  = preg_replace('/\D+/', '', $data['nkk']);
    $nama = strtolower(preg_replace('/\s+/', ' ', trim($data['nama'])));

    if ($tolak = $this->terlaluSeringGagal($request, $nkk)) {
        return $tolak;
    }

    $warga = DB::table('warga')
        ->where('no_kk', $nkk)
        ->whereRaw('LOWER(TRIM(nama_kk)) = ?', [$nama])
        ->first();

    if (!$warga) {
        $this->catatGagal($request, $nkk);
        return response()->json([
            'success' => false,
            'message' => 'Data tidak ditemukan. Pastikan No. KK dan Nama sesuai.',
        ], 404);
    }

    if ($tolak = $this->belumTerdaftar($nkk)) {
        return $tolak;
    }

    // Update status login (periode aktif saja, arsip tidak disentuh)
    DB::table('distribusi')
        ->where('warga_no_kk', $nkk)
        ->where('periode_id', $this->periodeAktifId())
        ->update([
            'login'        => 'sudah_login',
            'dowload_qr'   => 'sudah_login',
            'status_login' => 'Sudah Login',
        ]);

    // Fallback jika baris distribusi belum ada
    $adaDistribusi = DB::table('distribusi')->where('warga_no_kk', $nkk)->exists();
    if (!$adaDistribusi) {
        DB::table('distribusi')->insert([
            'warga_no_kk'    => $nkk,
            'st_pengambilan' => 'pending',
            'login'          => 'sudah_login',
            'dowload_qr'     => 'sudah_login',
            'status_login'   => 'Sudah Login',
            'periode_id'     => DB::table('periode_kurban')->where('is_aktif', true)->value('id'),
        ]);
    }

    // Buat / pastikan nomor antrian sudah di-assign (logika sama seperti di download)
    $qrData = DB::table('qr')->where('id_qr', $warga->QR_id_qr ?? 0)->first();
    $noAntrian = $qrData->no_antrian ?? null;

    if (empty($warga->QR_id_qr)) {
        DB::transaction(function () use ($warga, &$noAntrian, &$qrData, $nkk) {
            $max = $this->antrianTerakhir();
            $noAntrian = $max + 1;
            $idQr = DB::table('qr')->insertGetId([
                'no_antrian'      => $noAntrian,
                'dur_sesi'        => 15,
                'loc_pengambilan' => 'Masjid Al-Ikhlas',
                'jam_pengambilan' => null,
            ]);
            DB::table('warga')->where('no_kk', $nkk)->update(['QR_id_qr' => $idQr]);
            DB::table('distribusi')->where('warga_no_kk', $nkk)->where('periode_id', $this->periodeAktifId())->update(['QR_id_qr' => $idQr]);
            $qrData = DB::table('qr')->where('id_qr', $idQr)->first();
            $warga->QR_id_qr = $idQr;
        });
    } elseif (empty($noAntrian)) {
        DB::transaction(function () use ($warga, &$noAntrian) {
            $max = $this->antrianTerakhir();
            $next = $max + 1;
            DB::table('qr')->where('id_qr', $warga->QR_id_qr)->update(['no_antrian' => $next]);
            $noAntrian = $next;
        });
    }

    $idPenerima = (int) $warga->id_penerima;
    $qrPayload  = self::kodeQr($idPenerima, $warga->no_kk, $this->periodeAktifId());

    return response()->json([
        'success' => true,
        'message' => 'Login berhasil',
        'data' => [
            'nama'         => $warga->nama_kk,
            'nkk'          => $nkk,
            'login'        => 'sudah_login',
            'id_penerima'  => $idPenerima,
            'qrCode'       => $qrPayload,
            'no_antrian'   => $noAntrian ?? $idPenerima,
            'perkiraan_jam' => $this->perkiraanJam($warga->QR_id_qr),
        ]
    ]);
}

/**
 * Cek status pengambilan berdasarkan No KK
 */
public function status(Request $request)
{
    $nkk = preg_replace('/\D+/', '', $request->query('nkk', ''));
    if (!$nkk) {
        return response()->json(['success' => false], 400);
    }

    $dist = DB::table('distribusi')
        ->where('warga_no_kk', $nkk)
        ->where('periode_id', $this->periodeAktifId())
        ->first();

    if (!$dist) {
        return response()->json(['success' => false, 'st_pengambilan' => 'pending']);
    }

    return response()->json([
        'success'         => true,
        'st_pengambilan'  => $dist->st_pengambilan ?? 'pending',
        'mtd_pengambilan' => $dist->mtd_pengambilan ?? null,
        'dowload_qr'      => $dist->dowload_qr ?? 'Belum',
        'updated_at'      => $dist->updated_at ?? null,
        'perkiraan_jam'   => $this->perkiraanJam($dist->QR_id_qr),
    ]);
}
}