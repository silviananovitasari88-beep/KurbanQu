<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WargaQrController extends Controller
{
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

        // ── 2. Cari warga di database ────────────────────────────────────────
        $warga = DB::table('warga')
            ->where('no_kk', $nkk)
            ->whereRaw('LOWER(TRIM(nama_kk)) = ?', [$normalizedNama])
            ->first();

        // Update status login & download_qr untuk admin
       // ✅ GANTI bagian update & insert fallback di method download()

if ($warga) {
    $updated = DB::table('distribusi')
        ->where('warga_no_kk', $warga->no_kk)
        ->update([
            'login'        => 'sudah_login',      // ← kolom yang dibaca admin
            'dowload_qr'   => 'sudah_login',
            'status_login' => 'Sudah Login',
        ]);

    // Hanya insert jika memang belum ada (seharusnya sudah ada setelah fix Bug 1)
    if ((int) $updated === 0) {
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
        if (!$warga || empty($warga->id_penerima)) {
            return response()->json([
                'success' => false,
                'message' => 'Data warga tidak ditemukan atau belum memiliki ID penerima. Hubungi admin.',
            ], 404);
        }

        // ── 4. Tentukan payload QR — selalu pakai format P00000 ──────────────
        //    Gunakan id_penerima dari DB (bukan QR_id_qr yang adalah FK integer)
        $idPenerima = (int) $warga->id_penerima;
        $qrPayload  = 'P' . str_pad((string) $idPenerima, 5, '0', STR_PAD_LEFT);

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
                $row = DB::table('qr')->select(DB::raw('MAX(no_antrian) as m'))->lockForUpdate()->first();
                $max = (int) ($row->m ?? 0);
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
                DB::table('distribusi')->where('warga_no_kk', $warga->no_kk)->update(['QR_id_qr' => $idQr]);

                $qrData = DB::table('qr')->where('id_qr', $idQr)->first();
            });
        } elseif (empty($noAntrian)) {
            // Kasus edge case: punya QR_id_qr tapi no_antrian kosong
            DB::transaction(function () use ($warga, &$noAntrian) {
                $row = DB::table('qr')->select(DB::raw('MAX(no_antrian) as m'))->lockForUpdate()->first();
                $max = (int) ($row->m ?? 0);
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
                // ✅ FIX: Ambil jam REAL saat step "Siap Diambil" (urutan 5) selesai
                //    Formatnya "HH:MM WIB" dari TrackingController@updateStep,
                //    diekstrak pakai regex biar aman dari format apapun.
                $stepSiapDiambil = DB::table('tracking_steps')
                    ->where('urutan', 5)
                    ->where('status', 'done')
                    ->first();

                if ($stepSiapDiambil && $stepSiapDiambil->time && preg_match('/(\d{1,2}):(\d{2})/', $stepSiapDiambil->time, $m)) {
                    $baseMinutes    = ((int) $m[1]) * 60 + (int) $m[2];
                    $estimasiMenit  = $baseMinutes + (($noAntrian - 1) * (int) $durSesi);
                    $jamH           = intdiv($estimasiMenit, 60) % 24;
                    $jamM           = $estimasiMenit % 60;
                    $jamPengambilan = sprintf('%02d:%02d WIB (perkiraan)', $jamH, $jamM);
                } else {
                    $jamPengambilan = 'Menunggu proses kurban selesai';
                }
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
            $downloadName = 'qr-kurban-' . $qrPayload . '.svg';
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

        $downloadName = 'qr-kurban-' . $qrPayload . '.png';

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
        $safeNkk     = htmlspecialchars($nkk,            ENT_QUOTES, 'UTF-8');
        $safePayload = htmlspecialchars($qrPayload,      ENT_QUOTES, 'UTF-8');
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
        $safe  = htmlspecialchars($payload, ENT_QUOTES, 'UTF-8');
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

    $warga = DB::table('warga')
        ->where('no_kk', $nkk)
        ->whereRaw('LOWER(TRIM(nama_kk)) = ?', [$nama])
        ->first();

    if (!$warga) {
        return response()->json([
            'success' => false,
            'message' => 'Data tidak ditemukan. Pastikan No. KK dan Nama sesuai.',
        ], 404);
    }

    // Update status login
    $updated = DB::table('distribusi')
        ->where('warga_no_kk', $nkk)
        ->update([
            'login'        => 'sudah_login',
            'dowload_qr'   => 'sudah_login',
            'status_login' => 'Sudah Login',
        ]);

    // Fallback jika baris distribusi belum ada
    if ((int) $updated === 0) {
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
            $row = DB::table('qr')->select(DB::raw('MAX(no_antrian) as m'))->lockForUpdate()->first();
            $max = (int) ($row->m ?? 0);
            $noAntrian = $max + 1;
            $idQr = DB::table('qr')->insertGetId([
                'no_antrian'      => $noAntrian,
                'dur_sesi'        => 15,
                'loc_pengambilan' => 'Masjid Al-Ikhlas',
                'jam_pengambilan' => null,
            ]);
            DB::table('warga')->where('no_kk', $nkk)->update(['QR_id_qr' => $idQr]);
            DB::table('distribusi')->where('warga_no_kk', $nkk)->update(['QR_id_qr' => $idQr]);
            $qrData = DB::table('qr')->where('id_qr', $idQr)->first();
            $warga->QR_id_qr = $idQr;
        });
    } elseif (empty($noAntrian)) {
        DB::transaction(function () use ($warga, &$noAntrian) {
            $row = DB::table('qr')->select(DB::raw('MAX(no_antrian) as m'))->lockForUpdate()->first();
            $max = (int) ($row->m ?? 0);
            $next = $max + 1;
            DB::table('qr')->where('id_qr', $warga->QR_id_qr)->update(['no_antrian' => $next]);
            $noAntrian = $next;
        });
    }

    $idPenerima = (int) $warga->id_penerima;
    $qrPayload  = 'P' . str_pad((string) $idPenerima, 5, '0', STR_PAD_LEFT);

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
    ]);
}
}