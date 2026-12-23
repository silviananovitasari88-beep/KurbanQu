<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\PeriodeKurban;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

// Hewan, mudhohi, penerima, distribusi, rekap, dan riwayat per periode
class PeriodeController extends Controller
{
    // helper

    private function periodeAktifId(): ?int
    {
        $id = PeriodeKurban::where('is_aktif', true)->value('id');
        return $id ? (int) $id : null;
    }

    private function alasan(Request $request): string
    {
        return trim(rawurldecode((string) $request->header('X-Alasan', '')));
    }

    private function tolakTanpaAlasan(string $alasan): ?JsonResponse
    {
        if ($alasan === '') {
            return response()->json([
                'success' => false,
                'message' => 'Alasan wajib diisi supaya tercatat di riwayat perubahan.',
            ], 422);
        }
        return null;
    }

    private function tolakArsip(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Data periode lama (arsip) hanya bisa dilihat, tidak bisa diubah.',
        ], 403);
    }

    // fitur uji coba hanya di luar production
    private function modeUji(): bool
    {
        return !app()->environment('production');
    }

    private function tolakProduction(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Fitur ini dinonaktifkan di mode production. Arsip periode hanya bisa dilihat.',
        ], 403);
    }

    // lepas trigger hapus di audit_log sebentar (mode uji), lalu pasang lagi
    private function tanpaTriggerAudit(callable $fn)
    {
        // trigger hanya ada di MySQL/MariaDB; database lain (mis. sqlite untuk test) langsung jalan
        if (!in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return $fn();
        }

        $defs = [];
        foreach (DB::select("SHOW TRIGGERS WHERE `Table` = 'audit_log' AND `Event` = 'DELETE'") as $trg) {
            $baris = (array) DB::select('SHOW CREATE TRIGGER `' . $trg->Trigger . '`')[0];
            $defs[] = ['nama' => $trg->Trigger, 'sql' => $baris['SQL Original Statement']];
        }

        foreach ($defs as $d) {
            DB::unprepared('DROP TRIGGER `' . $d['nama'] . '`');
        }
        try {
            return $fn();
        } finally {
            foreach ($defs as $d) {
                DB::unprepared($d['sql']);
            }
        }
    }

    // hapus warga dan qr yang tidak dipakai periode mana pun
    private function bersihkanYatim(): void
    {
        DB::table('warga')
            ->whereNotIn('no_kk', DB::table('distribusi')->whereNotNull('warga_no_kk')->select('warga_no_kk'))
            ->delete();

        try {
            DB::table('qr')
                ->whereNotIn('id_qr', DB::table('distribusi')->whereNotNull('QR_id_qr')->select('QR_id_qr'))
                ->whereNotIn('id_qr', DB::table('warga')->whereNotNull('QR_id_qr')->select('QR_id_qr'))
                ->delete();
        } catch (\Throwable $e) {
            Log::warning('[KurbanQu] Bersih-bersih qr dilewati: ' . $e->getMessage());
        }
    }

    private function catat(string $aksi, ?string $tabel, $dataId, ?int $periodeId, $lama = null, $baru = null, ?string $alasan = null): void
    {
        try {
            $u = auth()->user();
            $aktor = $u
                ? ($u->name ?? $u->username ?? $u->nama ?? ('user#' . $u->getKey()))
                : 'sistem';

            AuditLog::create([
                'aktor'      => mb_substr((string) $aktor, 0, 100),
                'aksi'       => $aksi,
                'tabel'      => $tabel,
                'data_id'    => $dataId !== null ? (string) $dataId : null,
                'periode_id' => $periodeId,
                'lama'       => $lama,
                'baru'       => $baru,
                'alasan'     => $alasan !== null ? mb_substr($alasan, 0, 255) : null,
            ]);
        } catch (\Throwable $e) {
            Log::warning('[KurbanQu] Gagal menulis audit log: ' . $e->getMessage());
        }
    }

    // hapus distribusi periode aktif, lalu bersihkan yang yatim
    private function hapusDistribusiPeriodeAktif(?int $periodeId): int
    {
        $hapus = DB::table('distribusi')->where('periode_id', $periodeId)->delete();

        DB::table('warga')
            ->whereNotIn('no_kk', DB::table('distribusi')->whereNotNull('warga_no_kk')->select('warga_no_kk'))
            ->delete();

        try {
            DB::table('qr')
                ->whereNotIn('id_qr', DB::table('distribusi')->whereNotNull('QR_id_qr')->select('QR_id_qr'))
                ->whereNotIn('id_qr', DB::table('warga')->whereNotNull('QR_id_qr')->select('QR_id_qr'))
                ->delete();
        } catch (\Throwable $e) {
            Log::warning('[KurbanQu] Bersih-bersih qr dilewati: ' . $e->getMessage());
        }

        return (int) $hapus;
    }

    // pengunjung tanpa login hanya boleh melihat periode aktif
    private function periodeDiminta(Request $request)
    {
        $aktif = $this->periodeAktifId();
        return auth()->check() ? $request->query('periode', $aktif) : $aktif;
    }

    // buang kolom pribadi (No KK, NIK, telepon, alamat, email, id admin) untuk pengunjung tanpa login
    private function untukPublik($rows)
    {
        if (auth()->check()) {
            return $rows;
        }
        return $rows->map(fn ($r) => array_filter(
            (array) $r,
            fn ($kolom) => !preg_match('/kk|nik|telp|telepon|hp|wa$|alamat|email|admin/i', $kolom),
            ARRAY_FILTER_USE_KEY
        ));
    }

    // hewan

    public function getHewan(Request $request): JsonResponse
    {
        $periodeId = $this->periodeDiminta($request);
        $hewan = DB::table('hewan')->where('periode_id', $periodeId)->orderBy('id_hewan')->get();
        return response()->json(['success' => true, 'data' => $this->untukPublik($hewan)]);
    }

    public function storeHewan(Request $request): JsonResponse
    {
        $data = $request->validate([
            'jenis'      => ['required', 'in:Sapi,Domba,Kambing'],
            'sehat'      => ['required', 'in:Sehat,Tidak Sehat'],
            'cacat'      => ['required', 'in:Cacat,Tidak Cacat'],
            'umur'       => ['nullable', 'string', 'max:50'],
            'berat'      => ['nullable', 'string', 'max:50'],
            'st_syariat' => ['required', 'boolean'],
        ]);

        $periodeId = $this->periodeAktifId();
        if (!$periodeId) {
            return response()->json(['success' => false, 'message' => 'Belum ada periode kurban yang aktif.'], 422);
        }

        $id = DB::table('hewan')->insertGetId([
            'jenis'          => $data['jenis'],
            'sehat'          => $data['sehat'],
            'cacat'          => $data['cacat'],
            'umur'           => $data['umur'] ?? null,
            'berat'          => $data['berat'] ?? null,
            'st_syariat'     => $data['st_syariat'],
            'admin_id_admin' => auth()->id() ?? 1,
            'periode_id'     => $periodeId,
        ]);

        $this->catat('tambah_hewan', 'hewan', $id, $periodeId, null, $data);

        return response()->json([
            'success' => true,
            'message' => 'Hewan berhasil ditambahkan',
            'data'    => ['id_hewan' => $id],
        ]);
    }

    public function deleteHewan(Request $request, int $idHewan): JsonResponse
    {
        $alasan = $this->alasan($request);
        if ($tolak = $this->tolakTanpaAlasan($alasan)) {
            return $tolak;
        }

        $hewan = DB::table('hewan')->where('id_hewan', $idHewan)->first();
        if (!$hewan) {
            return response()->json(['success' => false, 'message' => 'Hewan tidak ditemukan'], 404);
        }
        if ((int) $hewan->periode_id !== (int) $this->periodeAktifId()) {
            return $this->tolakArsip();
        }

        $jumlahMudhohi = DB::table('mudhohi')->where('hewan_id_hewan', $idHewan)->count();

        DB::transaction(function () use ($idHewan) {
            DB::table('mudhohi')->where('hewan_id_hewan', $idHewan)->delete();
            DB::table('hewan')->where('id_hewan', $idHewan)->delete();
        });

        $this->catat(
            'hapus_hewan', 'hewan', $idHewan, (int) $hewan->periode_id,
            (array) $hewan, ['mudhohi_ikut_terhapus' => $jumlahMudhohi], $alasan
        );

        return response()->json(['success' => true, 'message' => 'Hewan berhasil dihapus']);
    }

    // mudhohi

    public function getMudhohi(Request $request): JsonResponse
    {
        $periodeId = $this->periodeDiminta($request);

        $mudhohi = DB::table('mudhohi')
            ->join('hewan', 'hewan.id_hewan', '=', 'mudhohi.hewan_id_hewan')
            ->where('hewan.periode_id', $periodeId)
            ->select('mudhohi.*')
            ->orderBy('mudhohi.id_mudhohi')
            ->get();

        return response()->json(['success' => true, 'data' => $this->untukPublik($mudhohi)]);
    }

    // distribusi & penerima

    public function distribusiSnapshot(Request $request): JsonResponse
    {
        $periodeId = $request->query('periode', $this->periodeAktifId());

        $rows = DB::table('distribusi as d')
            ->where('d.periode_id', $periodeId)
            ->leftJoin('warga as w', 'w.no_kk', '=', 'd.warga_no_kk')
            ->leftJoin('qr as q', 'q.id_qr', '=', 'w.QR_id_qr')
            ->select([
                'q.no_antrian',
                'd.id_stok',
                'd.warga_no_kk',
                'd.QR_id_qr',
                'd.dowload_qr',
                'd.st_pengambilan',
                'd.mtd_pengambilan',
                'd.login',
                'd.status_login',
                'w.nama_kk',
                'w.id_penerima',
                'q.jam_pengambilan',
            ])
            ->orderBy('d.id_stok')
            ->get();

        $mapped = [];
        foreach ($rows as $row) {
            $key = (string) ($row->warga_no_kk ?? '');
            if ($key === '') {
                continue;
            }

            $mapped[$key] = [
                'id_stok'         => $row->id_stok,
                'warga_no_kk'     => $key,
                'qr_id_qr'        => $row->QR_id_qr,
                'nama_kk'         => $row->nama_kk,
                'id_penerima'     => $row->id_penerima,
                'dowload_qr'      => $row->no_antrian ? 'sudah_login' : $row->dowload_qr,
                'st_pengambilan'  => $row->st_pengambilan,
                'mtd_pengambilan' => $row->mtd_pengambilan,
                // punya QR (sudah login) = sudah login, apa pun isi kolom distribusi
                'login'           => $row->no_antrian ? 'sudah_login' : $row->login,
                'status_login'    => $row->no_antrian ? 'Sudah Login' : $row->status_login,
                'no_antrian'      => $row->no_antrian,
                'updated_at'      => null,
                'jam_pengambilan' => $row->jam_pengambilan,
            ];
        }

        return response()->json(['success' => true, 'data' => $mapped]);
    }

    public function getPenerimaList(Request $request): JsonResponse
    {
        try {
            $periodeId = $request->query('periode', $this->periodeAktifId());

            // satu query: warga + status distribusi periode ini
            $rows = DB::table('distribusi as d')
                ->join('warga as w', 'w.no_kk', '=', 'd.warga_no_kk')
                ->where('d.periode_id', $periodeId)
                ->orderBy('w.id_penerima')
                ->get(['w.no_kk', 'w.nama_kk', 'w.alamat', 'w.no_telp', 'w.id_penerima', 'd.st_pengambilan']);

            $result = $rows->map(fn ($r) => [
                'no_kk'       => $r->no_kk,
                'nama_kk'     => $r->nama_kk ?? '-',
                'alamat'      => $r->alamat ?? '-',
                'no_telp'     => $r->no_telp ?? '-',
                'id_penerima' => $r->id_penerima,
                'qr_code'     => 'P' . str_pad($r->id_penerima ?? 0, 5, '0', STR_PAD_LEFT),
                'status'      => in_array($r->st_pengambilan, ['diambil', 'selesai'], true) ? 'SUDAH AMBIL' : 'BELUM AMBIL',
            ]);

            return response()->json([
                'success' => true,
                'data'    => $result,
                'total'   => $result->count(),
            ]);
        } catch (\Exception $e) {
            Log::error('Error getPenerimaList: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function deleteWarga(Request $request): JsonResponse
    {
        // No KK dikirim di isi permintaan supaya tidak tercatat di URL / log server
        $noKk = preg_replace('/\D+/', '', (string) $request->input('no_kk', ''));

        $alasan = $this->alasan($request);
        if ($tolak = $this->tolakTanpaAlasan($alasan)) {
            return $tolak;
        }

        $periodeId = $this->periodeAktifId();
        $warga = DB::table('warga')->where('no_kk', $noKk)->first();

        if (!$warga) {
            return response()->json([
                'success' => false,
                'message' => 'Data warga tidak ditemukan',
            ], 404);
        }

        try {
            $hasil = DB::transaction(function () use ($noKk, $periodeId) {
                // hanya distribusi periode aktif yang dihapus, arsip tahun lain aman
                $hapusDist = DB::table('distribusi')
                    ->where('warga_no_kk', $noKk)
                    ->where('periode_id', $periodeId)
                    ->delete();

                // data warga baru dihapus kalau tidak punya distribusi di periode mana pun
                $punyaArsip = DB::table('distribusi')->where('warga_no_kk', $noKk)->exists();
                $hapusWarga = 0;
                if (!$punyaArsip) {
                    $hapusWarga = DB::table('warga')->where('no_kk', $noKk)->delete();
                }

                return ['distribusi' => $hapusDist, 'warga' => $hapusWarga];
            });

            $this->catat('hapus_warga', 'warga', $noKk, $periodeId, (array) $warga, $hasil, $alasan);

            return response()->json([
                'success' => true,
                'message' => "Data penerima '{$warga->nama_kk}' berhasil dihapus dari periode ini",
                'data'    => [
                    'no_kk'              => $noKk,
                    'nama'               => $warga->nama_kk,
                    'deleted_distribusi' => $hasil['distribusi'],
                    'deleted_warga'      => $hasil['warga'],
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Gagal hapus warga: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Gagal menghapus data: ' . $e->getMessage()], 500);
        }
    }

    public function clearPenerimaData(Request $request): JsonResponse
    {
        $alasan = $this->alasan($request);
        if ($tolak = $this->tolakTanpaAlasan($alasan)) {
            return $tolak;
        }

        $periodeId = $this->periodeAktifId();
        $jumlah = 0;

        DB::transaction(function () use ($periodeId, &$jumlah) {
            $jumlah = $this->hapusDistribusiPeriodeAktif($periodeId);
        });

        $this->catat('hapus_semua_penerima', 'distribusi', null, $periodeId, null, ['distribusi_terhapus' => $jumlah], $alasan);

        return response()->json([
            'success' => true,
            'message' => 'Semua data penerima periode ini berhasil dihapus. Arsip tahun lain aman.',
            'data'    => ['deleted_distribusi' => $jumlah],
        ]);
    }

    public function simpanPenerima(Request $request): JsonResponse
    {
        $request->validate([
            'penerima'         => 'required|array|min:1',
            'penerima.*.nkk'   => 'required|string|min:6',
            'penerima.*.nama'  => 'required|string|min:2',
        ], [
            'penerima.required'        => 'Data penerima tidak boleh kosong',
            'penerima.*.nkk.required'  => 'No KK wajib diisi',
            'penerima.*.nama.required' => 'Nama wajib diisi',
        ]);

        $periodeId = $this->periodeAktifId();
        if (!$periodeId) {
            return response()->json(['success' => false, 'message' => 'Belum ada periode kurban yang aktif.'], 422);
        }

        $penerima = $request->input('penerima', []);
        $mode = $request->input('mode', 'append');

        try {
            DB::beginTransaction();

            if ($mode === 'replace') {
                // hanya periode aktif yang diganti, arsip tahun lain aman
                $this->hapusDistribusiPeriodeAktif($periodeId);
            }

            $created = 0;
            $updated = 0;
            $failed = 0;
            $errors = [];

            $nextId = ((int) (DB::table('warga')->max('id_penerima') ?? 0)) + 1;

            foreach ($penerima as $idx => $row) {
                try {
                    $nkk  = preg_replace('/\D/', '', $row['nkk'] ?? '');
                    $nama = trim($row['nama'] ?? '');

                    if (strlen($nkk) < 10) {
                        $errors[] = 'Baris ' . ($idx + 1) . ": No KK '{$row['nkk']}' kurang dari 10 digit";
                        $failed++;
                        continue;
                    }
                    if (strlen($nama) < 2) {
                        $errors[] = 'Baris ' . ($idx + 1) . ': Nama tidak boleh kosong';
                        $failed++;
                        continue;
                    }

                    $distribusiRow = [
                        'warga_no_kk'     => $nkk,
                        'st_pengambilan'  => 'pending',
                        'mtd_pengambilan' => null,
                        'login'           => 'belum_login',
                        'dowload_qr'      => null,
                        'QR_id_qr'        => null,
                        'periode_id'      => $periodeId,
                    ];

                    $exists = DB::table('warga')->where('no_kk', $nkk)->exists();

                    if ($exists) {
                        $updateData = [
                            'nama_kk'  => $nama,
                            'alamat'   => trim($row['alamat'] ?? ''),
                            'no_telp'  => trim($row['notelp'] ?? ''),
                            'QR_id_qr' => null,
                        ];
                        if (!empty($row['id_penerima'])) {
                            $updateData['id_penerima'] = $row['id_penerima'];
                        }
                        DB::table('warga')->where('no_kk', $nkk)->update($updateData);

                        // satu baris distribusi per warga per periode
                        $distExists = DB::table('distribusi')
                            ->where('warga_no_kk', $nkk)
                            ->where('periode_id', $periodeId)
                            ->exists();

                        if (!$distExists) {
                            DB::table('distribusi')->insert($distribusiRow);
                        }
                        $updated++;
                    } else {
                        $idPenerima = !empty($row['id_penerima']) ? $row['id_penerima'] : $nextId++;

                        DB::table('warga')->insert([
                            'no_kk'       => $nkk,
                            'nama_kk'     => $nama,
                            'alamat'      => trim($row['alamat'] ?? ''),
                            'no_telp'     => trim($row['notelp'] ?? ''),
                            'id_penerima' => $idPenerima,
                            'QR_id_qr'    => null,
                        ]);

                        DB::table('distribusi')->insert($distribusiRow);
                        $created++;
                    }
                } catch (\Exception $e) {
                    $errors[] = 'Baris ' . ($idx + 1) . ': ' . $e->getMessage();
                    $failed++;
                }
            }

            DB::commit();

            $this->catat(
                'impor_penerima', 'distribusi', null, $periodeId, null,
                ['mode' => $mode, 'baru' => $created, 'diperbarui' => $updated, 'gagal' => $failed],
                $this->alasan($request) ?: null
            );

            return response()->json([
                'success' => true,
                'message' => "✅ {$created} penerima baru, {$updated} diperbarui" . ($failed > 0 ? ", {$failed} gagal" : ''),
                'data'    => [
                    'created' => $created,
                    'updated' => $updated,
                    'failed'  => $failed,
                    'total'   => $created + $updated,
                    'errors'  => $errors,
                ],
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => '❌ Gagal menyimpan penerima: ' . $e->getMessage(),
                'data'    => null,
            ], 422);
        }
    }

    // rekap & periode

    public function rekapTahunan(): JsonResponse
    {
        // tiga query berkelompok untuk semua periode (bukan per periode)
        $hewan = DB::table('hewan')
            ->selectRaw('periode_id, LOWER(jenis) as jenis, COUNT(*) as n')
            ->groupBy('periode_id', DB::raw('LOWER(jenis)'))
            ->get()
            ->groupBy('periode_id');

        $mudhohiSapi = DB::table('mudhohi')
            ->join('hewan', 'hewan.id_hewan', '=', 'mudhohi.hewan_id_hewan')
            ->whereRaw('LOWER(hewan.jenis) = ?', ['sapi'])
            ->selectRaw('hewan.periode_id as pid, COUNT(*) as n')
            ->groupBy('hewan.periode_id')
            ->pluck('n', 'pid');

        $dist = DB::table('distribusi')
            ->selectRaw("periode_id, COUNT(*) as total, SUM(st_pengambilan IN ('selesai','diambil')) as diambil")
            ->groupBy('periode_id')
            ->get()
            ->keyBy('periode_id');

        $data = PeriodeKurban::orderBy('tahun')->get()->map(function ($per) use ($hewan, $mudhohiSapi, $dist) {
            $n = fn (string $j) => (int) optional(($hewan[$per->id] ?? collect())->firstWhere('jenis', $j))->n;
            $sapi = $n('sapi');
            $kambing = $n('kambing');
            $domba = $n('domba');
            $d = $dist[$per->id] ?? null;

            return [
                'id'          => $per->id,
                'tahun'       => (string) $per->tahun,
                'hijriah'     => $per->hijriah,
                'aktif'       => (bool) $per->is_aktif,
                'sapi'        => $sapi,
                'kambing'     => $kambing,
                'domba'       => $domba,
                'mudhohi'     => (int) ($mudhohiSapi[$per->id] ?? 0) + $kambing + $domba,
                'total_hewan' => (int) ($hewan[$per->id] ?? collect())->sum('n'),
                'penerima'    => (int) ($d->total ?? 0),
                'diambil'     => (int) ($d->diambil ?? 0),
            ];
        })->values();

        return response()->json(['success' => true, 'data' => $data, 'mode_uji' => $this->modeUji()]);
    }

    public function mulaiPeriodeBaru(Request $request): JsonResponse
    {
        $alasan = $this->alasan($request);
        if ($tolak = $this->tolakTanpaAlasan($alasan)) {
            return $tolak;
        }

        $data = $request->validate([
            'tahun'   => ['required', 'integer', 'min:2000', 'max:2200', 'unique:periode_kurban,tahun'],
            'hijriah' => ['nullable', 'string', 'max:20'],
        ]);

        $baru = null;

        DB::transaction(function () use ($data, $alasan, &$baru) {
            $lama = PeriodeKurban::where('is_aktif', true)->first();

            $stokLama = null;
            if (Schema::hasTable('stok_kurban')) {
                $stokLama = DB::table('stok_kurban')->where('id', 1)->first();
            }

            PeriodeKurban::query()->update(['is_aktif' => false]);
            $baru = PeriodeKurban::create([
                'tahun'    => $data['tahun'],
                'hijriah'  => $data['hijriah'] ?? null,
                'is_aktif' => true,
            ]);

            // Status proses (tracking) mulai dari awal lagi
            if (Schema::hasTable('tracking_steps')) {
                try {
                    DB::table('tracking_steps')->update(['status' => 'pending', 'time' => null]);
                } catch (\Throwable $e) {
                    DB::table('tracking_steps')->update(['status' => 'pending']);
                }
            }

            // Stok daging mulai dari nol; angka periode lama dicatat di riwayat
            if ($stokLama) {
                DB::table('stok_kurban')->where('id', 1)->update([
                    'stok_tersedia' => 0,
                    'total_masuk'   => 0,
                    'total_keluar'  => 0,
                    'updated_at'    => now(),
                ]);

                if (Schema::hasTable('stok_log')) {
                    try {
                        DB::table('stok_log')->insert([
                            'tipe'         => 'penyesuaian',
                            'jumlah'       => (int) $stokLama->stok_tersedia,
                            'delta'        => -(int) $stokLama->stok_tersedia, // sisa dihitung dari delta riwayat
                            'stok_sebelum' => (int) $stokLama->stok_tersedia,
                            'stok_sesudah' => 0,
                            'keterangan'   => 'Reset stok untuk periode ' . $data['tahun'],
                            'referensi'    => null,
                            'created_at'   => now(),
                            'updated_at'   => now(),
                        ]);
                    } catch (\Throwable $e) {
                        // riwayat stok opsional
                    }
                }
            }

            // QR warga dibuat ulang untuk periode baru
            DB::table('warga')->update(['QR_id_qr' => null]);

            $this->catat(
                'mulai_periode', 'periode_kurban', $baru->id, (int) $baru->id,
                $lama ? ['tahun' => $lama->tahun, 'hijriah' => $lama->hijriah] : null,
                [
                    'tahun'   => $data['tahun'],
                    'hijriah' => $data['hijriah'] ?? null,
                    'stok_periode_lama' => $stokLama ? [
                        'tersedia' => (int) $stokLama->stok_tersedia,
                        'masuk'    => (int) $stokLama->total_masuk,
                        'keluar'   => (int) $stokLama->total_keluar,
                    ] : null,
                ],
                $alasan
            );
        });

        return response()->json([
            'success' => true,
            'message' => 'Periode ' . $data['tahun'] . ' dimulai. Data periode sebelumnya tersimpan sebagai arsip.',
            'data'    => ['id' => $baru->id, 'tahun' => $baru->tahun],
        ]);
    }

    // notifikasi aktivitas (dari audit_log)

    private const KATEGORI_AUDIT = [
        'hewan'    => ['tambah_hewan', 'hapus_hewan', 'tambah_mudhohi', 'hapus_mudhohi'],
        'penerima' => ['hapus_warga', 'hapus_semua_penerima', 'impor_penerima', 'distribusi_manual', 'batal_distribusi', 'scan_distribusi'],
        'tracking' => ['ubah_tracking', 'reset_tracking'],
        'rekap'    => ['mulai_periode', 'ubah_periode', 'hapus_periode', 'reset_uji'],
    ];

    // ringkasan perubahan tanpa data pribadi (tanpa No KK, alamat, telepon)
    private function ringkasAudit(object $r): string
    {
        $l = $r->lama ? (json_decode($r->lama, true) ?: []) : [];
        $b = $r->baru ? (json_decode($r->baru, true) ?: []) : [];

        return (string) ($b['ringkas'] ?? $l['ringkas'] ?? match ($r->aksi) {
            'hapus_warga'          => $l['nama_kk'] ?? '',
            'hapus_hewan'          => isset($l['jenis']) ? "{$l['jenis']} #{$r->data_id}" : '',
            'tambah_hewan'         => isset($b['jenis']) ? "{$b['jenis']} #{$r->data_id}" : '',
            'tambah_mudhohi'       => $b['nama'] ?? '',
            'hapus_mudhohi'        => $l['nama'] ?? '',
            'mulai_periode'        => isset($b['tahun']) ? 'Periode ' . $b['tahun'] : '',
            'ubah_periode'         => isset($b['tahun']) ? ($l['tahun'] ?? '') . ' → ' . $b['tahun'] : '',
            'impor_penerima'       => ($b['baru'] ?? 0) . ' baru, ' . ($b['diperbarui'] ?? 0) . ' diperbarui',
            'hapus_semua_penerima' => ($b['distribusi_terhapus'] ?? 0) . ' data penerima',
            default                => '',
        });
    }

    // GET /admin/api/audit-log?kategori=&limit=&before=&after=
    public function daftarAudit(Request $request): JsonResponse
    {
        $limit    = max(1, min(50, (int) $request->query('limit', 20)));
        $kategori = (string) $request->query('kategori', 'semua');
        $isSuper  = auth()->user()?->role === 'super_admin';

        $q = DB::table('audit_log');
        if ($kategori === 'akun') {
            if (!$isSuper) {
                return response()->json(['success' => false, 'message' => 'Hanya superadmin.'], 403);
            }
            $q->where('tabel', 'users');
        } elseif (isset(self::KATEGORI_AUDIT[$kategori])) {
            $q->whereIn('aksi', self::KATEGORI_AUDIT[$kategori]);
        } else {
            $q->where(fn ($w) => $w->whereNull('tabel')->orWhere('tabel', '!=', 'users'));
        }

        $terbaru = (int) (clone $q)->max('id');
        $belum   = $request->has('after')
            ? (clone $q)->where('id', '>', (int) $request->query('after'))->count()
            : null;

        if ($request->filled('before')) {
            $q->where('id', '<', (int) $request->query('before'));
        }

        $rows = $q->orderByDesc('id')->limit($limit + 1)->get();
        $ada  = $rows->count() > $limit;

        $data = $rows->take($limit)->map(fn ($r) => [
            'id'         => $r->id,
            'aksi'       => $r->aksi,
            'aktor'      => $r->aktor,
            'detail'     => $this->ringkasAudit($r),
            'alasan'     => $r->alasan,
            'created_at' => $r->created_at ? \Illuminate\Support\Carbon::parse($r->created_at)->toIso8601String() : null,
        ])->values();

        return response()->json([
            'success'      => true,
            'data'         => $data,
            'has_more'     => $ada,
            'terbaru_id'   => $terbaru,
            'belum_dibaca' => $belum,
        ]);
    }

    // uji coba: ubah / hapus periode, reset

    // PUT /admin/api/periode/{id}: ubah tahun / hijriah
    public function ubahPeriode(Request $request, int $id): JsonResponse
    {
        $alasan = $this->alasan($request);
        if ($tolak = $this->tolakTanpaAlasan($alasan)) {
            return $tolak;
        }

        $p = PeriodeKurban::find($id);
        if (!$p) {
            return response()->json(['success' => false, 'message' => 'Periode tidak ditemukan.'], 404);
        }

        $data = $request->validate([
            'tahun'   => ['required', 'integer', 'min:2000', 'max:2200', 'unique:periode_kurban,tahun,' . $id],
            'hijriah' => ['nullable', 'string', 'max:20'],
        ]);

        $lama = ['tahun' => $p->tahun, 'hijriah' => $p->hijriah];
        $p->update(['tahun' => $data['tahun'], 'hijriah' => $data['hijriah'] ?? null]);

        $this->catat('ubah_periode', 'periode_kurban', $id, $id, $lama,
            ['tahun' => $data['tahun'], 'hijriah' => $data['hijriah'] ?? null], $alasan);

        return response()->json(['success' => true, 'message' => 'Periode diperbarui.', 'data' => ['id' => $id, 'tahun' => (string) $data['tahun']]]);
    }

    // DELETE /admin/api/periode/{id}: hanya mode uji. Periode aktif dihapus -> periode sebelumnya aktif lagi
    public function hapusPeriode(Request $request, int $id): JsonResponse
    {
        if (!$this->modeUji()) {
            return $this->tolakProduction();
        }

        $p = PeriodeKurban::find($id);
        if (!$p) {
            return response()->json(['success' => false, 'message' => 'Periode tidak ditemukan.'], 404);
        }
        if ((string) $request->input('konfirmasi') !== (string) $p->tahun) {
            return response()->json(['success' => false, 'message' => 'Ketik tahun periode untuk konfirmasi.'], 422);
        }

        $tahun = $p->tahun;
        $adalahAktif = (bool) $p->is_aktif;
        $kembali = null;

        // closure biasa (bukan fn): fn menangkap $kembali per nilai, jadi pesan di bawah selalu kosong
        $this->tanpaTriggerAudit(function () use ($id, $p, $adalahAktif, &$kembali) {
            return DB::transaction(function () use ($id, $p, $adalahAktif, &$kembali) {
                $hewanIds = DB::table('hewan')->where('periode_id', $id)->pluck('id_hewan');
                if ($hewanIds->isNotEmpty()) {
                    DB::table('mudhohi')->whereIn('hewan_id_hewan', $hewanIds)->delete();
                }
                DB::table('hewan')->where('periode_id', $id)->delete();
                DB::table('distribusi')->where('periode_id', $id)->delete();
                DB::table('audit_log')->where('periode_id', $id)->delete();
                $p->delete();

                $this->bersihkanYatim();

                if ($adalahAktif) {
                    $prev = PeriodeKurban::orderByDesc('tahun')->first();
                    if ($prev) {
                        $prev->update(['is_aktif' => true]);
                        $kembali = $prev->tahun;
                    }
                }
            });
        });

        $pesan = 'Periode ' . $tahun . ' dihapus.';
        if ($adalahAktif) {
            $pesan .= $kembali
                ? ' Periode ' . $kembali . ' aktif kembali. Stok dan status proses tidak ikut dipulihkan.'
                : ' Belum ada periode aktif, silakan mulai periode baru.';
        }

        return response()->json(['success' => true, 'message' => $pesan]);
    }

    // POST /admin/api/periode/reset-uji
    public function resetUji(Request $request): JsonResponse
    {
        if (!$this->modeUji()) {
            return $this->tolakProduction();
        }
        if ($request->input('konfirmasi') !== 'RESET') {
            return response()->json(['success' => false, 'message' => 'Ketik RESET untuk mengonfirmasi.'], 422);
        }

        $hapusPenerima = $request->boolean('hapus_penerima');

        $this->tanpaTriggerAudit(function () use ($hapusPenerima) {
            Schema::disableForeignKeyConstraints();
            try {
                DB::transaction(function () use ($hapusPenerima) {
                    foreach (['mudhohi', 'hewan', 'distribusi', 'audit_log', 'periode_kurban'] as $tabel) {
                        if (Schema::hasTable($tabel)) {
                            DB::table($tabel)->delete();
                        }
                    }

                    if (Schema::hasTable('stok_log')) {
                        DB::table('stok_log')->delete();
                    }
                    if (Schema::hasTable('stok_kurban')) {
                        DB::table('stok_kurban')->where('id', 1)->update([
                            'stok_tersedia' => 0, 'total_masuk' => 0, 'total_keluar' => 0, 'updated_at' => now(),
                        ]);
                    }
                    if (Schema::hasTable('tracking_steps')) {
                        try {
                            DB::table('tracking_steps')->update(['status' => 'pending', 'time' => null]);
                        } catch (\Throwable $e) {
                            DB::table('tracking_steps')->update(['status' => 'pending']);
                        }
                    }

                    if ($hapusPenerima) {
                        DB::table('warga')->delete();
                        if (Schema::hasTable('qr')) {
                            DB::table('qr')->delete();
                        }
                    } else {
                        DB::table('warga')->update(['QR_id_qr' => null]);
                        if (Schema::hasTable('qr')) {
                            DB::table('qr')->delete();
                        }
                    }
                });
            } finally {
                Schema::enableForeignKeyConstraints();
            }
        });

        // periode baru yang kosong; warga yang dipertahankan didaftarkan lagi
        $baru = PeriodeKurban::create(['tahun' => (int) date('Y'), 'hijriah' => null, 'is_aktif' => true]);

        if (!$hapusPenerima) {
            foreach (DB::table('warga')->pluck('no_kk') as $kk) {
                DB::table('distribusi')->insert([
                    'warga_no_kk'     => $kk,
                    'st_pengambilan'  => 'pending',
                    'mtd_pengambilan' => null,
                    'login'           => 'belum_login',
                    'dowload_qr'      => null,
                    'QR_id_qr'        => null,
                    'periode_id'      => $baru->id,
                ]);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Semua data uji coba dihapus. Periode ' . $baru->tahun . ' siap dipakai.',
        ]);
    }

}