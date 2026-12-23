<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuatTabelKurban;
use Tests\TestCase;

// Periode kurban (mulai, ubah, hapus, reset) dan daftar riwayat aktivitas untuk ikon notifikasi
class PeriodeAuditTest extends TestCase
{
    use BuatTabelKurban;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanKurban();
    }

    private function mulai(array $data, ?string $alasan = 'Idul Adha berikutnya')
    {
        $req = $this->actingAs($this->admin());
        if ($alasan !== null) {
            $req = $req->withHeaders($this->alasan($alasan));
        }

        return $req->postJson('/admin/api/periode/mulai', $data);
    }

    public function test_mulai_periode_baru_mengaktifkan_periode_baru_dan_mereset_proses(): void
    {
        $lama = $this->periode(2026, true);
        DB::table('tracking_steps')->insert(['urutan' => 1, 'label' => 'Penyembelihan', 'status' => 'done', 'time' => '08:00 WIB']);
        DB::table('warga')->insert(['no_kk' => '3201010101010001', 'nama_kk' => 'Budi', 'id_penerima' => 1, 'QR_id_qr' => 5]);

        $res = $this->mulai(['tahun' => 2027, 'hijriah' => '1448 H']);

        $res->assertOk()->assertJson(['success' => true]);
        $this->assertSame(2027, (int) $res->json('data.tahun'));
        $this->assertFalse((bool) DB::table('periode_kurban')->where('id', $lama)->value('is_aktif'));
        $this->assertTrue((bool) DB::table('periode_kurban')->where('tahun', 2027)->value('is_aktif'));
        $this->assertSame('pending', DB::table('tracking_steps')->value('status'));
        $this->assertNull(DB::table('tracking_steps')->value('time'));
        $this->assertNull(DB::table('warga')->value('QR_id_qr'));
    }

    public function test_periode_baru_memulai_stok_dari_nol(): void
    {
        $this->periode(2026, true);
        $this->stokMasuk(10);

        $this->mulai(['tahun' => 2027])->assertOk();

        $this->actingAs($this->admin())->getJson('/admin/api/stok')->assertJson(['data' => ['stok_tersedia' => 0]]);
        $this->assertSame(0, (int) DB::table('stok_kurban')->where('id', 1)->value('stok_tersedia'));
    }

    public function test_mulai_periode_wajib_alasan_dan_tahun_valid_unik(): void
    {
        $this->periode(2026, true);

        $this->mulai(['tahun' => 2027], null)->assertStatus(422);
        $this->mulai(['tahun' => 2026])->assertStatus(422);
        $this->mulai(['tahun' => 1999])->assertStatus(422);
        $this->mulai([])->assertStatus(422);
        $this->assertSame(1, DB::table('periode_kurban')->count());
    }

    public function test_ubah_periode(): void
    {
        $id = $this->periode(2026, true);

        $this->actingAs($this->admin())->withHeaders($this->alasan('salah tahun'))
            ->putJson("/admin/api/periode/$id", ['tahun' => 2030, 'hijriah' => '1452 H'])
            ->assertOk()->assertJson(['success' => true]);

        $this->assertDatabaseHas('periode_kurban', ['id' => $id, 'tahun' => 2030, 'hijriah' => '1452 H']);
    }

    public function test_ubah_periode_ditolak_tanpa_alasan_tidak_ada_atau_tahun_kembar(): void
    {
        $this->periode(2025, false);
        $id = $this->periode(2026, true);
        $admin = $this->admin();

        $this->actingAs($admin)->putJson("/admin/api/periode/$id", ['tahun' => 2030])->assertStatus(422);
        $this->actingAs($admin)->withHeaders($this->alasan())->putJson('/admin/api/periode/999', ['tahun' => 2030])->assertStatus(404);
        $this->actingAs($admin)->withHeaders($this->alasan())->putJson("/admin/api/periode/$id", ['tahun' => 2025])->assertStatus(422);
    }

    public function test_hapus_periode_dan_reset_uji_butuh_konfirmasi_dan_data_ada(): void
    {
        $id = $this->periode(2026, true);
        $super = $this->superAdmin();

        $this->actingAs($super)->deleteJson('/admin/api/periode/999', ['konfirmasi' => '2026'])->assertStatus(404);
        $this->actingAs($super)->deleteJson("/admin/api/periode/$id", ['konfirmasi' => '1999'])->assertStatus(422);
        $this->actingAs($super)->postJson('/admin/api/periode/reset-uji', ['konfirmasi' => 'reset'])->assertStatus(422);

        $this->assertSame(1, DB::table('periode_kurban')->count());
    }

    public function test_hapus_periode_dan_reset_uji_dinonaktifkan_di_production(): void
    {
        $id = $this->periode(2026, true);
        $this->app['env'] = 'production';
        // di production CSRF aktif; yang diuji di sini penjaga production, bukan CSRF
        $this->withoutMiddleware([\App\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class]);
        $super = $this->superAdmin();

        $this->actingAs($super)->deleteJson("/admin/api/periode/$id", ['konfirmasi' => '2026'])->assertStatus(403);
        $this->actingAs($super)->postJson('/admin/api/periode/reset-uji', ['konfirmasi' => 'RESET'])->assertStatus(403);

        $this->assertSame(1, DB::table('periode_kurban')->count());
    }

    // ── riwayat aktivitas (notifikasi) ───────────────────────────────────────

    private function audit(string $aksi, ?string $tabel = null, ?string $dataId = null, ?array $lama = null, ?array $baru = null, ?string $alasan = null): int
    {
        return DB::table('audit_log')->insertGetId([
            'aktor'      => 'Budi',
            'aksi'       => $aksi,
            'tabel'      => $tabel,
            'data_id'    => $dataId,
            'periode_id' => 1,
            'lama'       => $lama ? json_encode($lama) : null,
            'baru'       => $baru ? json_encode($baru) : null,
            'alasan'     => $alasan,
        ]);
    }

    public function test_riwayat_semua_tidak_memuat_kejadian_akun(): void
    {
        $this->audit('tambah_hewan', 'hewan', '1', null, ['jenis' => 'Sapi']);
        $this->audit('login_berhasil', 'users', '3');

        $res = $this->actingAs($this->admin())->getJson('/admin/api/audit-log');

        $res->assertOk()->assertJsonCount(1, 'data');
        $this->assertSame('tambah_hewan', $res->json('data.0.aksi'));
        $this->assertSame('Sapi #1', $res->json('data.0.detail'));
        $this->assertStringContainsString('T', $res->json('data.0.created_at'));
    }

    public function test_riwayat_difilter_per_kategori(): void
    {
        $this->audit('tambah_hewan', 'hewan', '1', null, ['jenis' => 'Sapi']);
        $this->audit('hapus_warga', 'warga', '9', ['nama_kk' => 'Siti']);
        $this->audit('ubah_tracking', 'tracking_steps', '1', null, ['ringkas' => 'Pengulitan: selesai']);
        $admin = $this->admin();

        $hewan = $this->actingAs($admin)->getJson('/admin/api/audit-log?kategori=hewan');
        $this->assertSame(['tambah_hewan'], array_column($hewan->json('data'), 'aksi'));

        $penerima = $this->actingAs($admin)->getJson('/admin/api/audit-log?kategori=penerima');
        $this->assertSame(['hapus_warga'], array_column($penerima->json('data'), 'aksi'));

        $tracking = $this->actingAs($admin)->getJson('/admin/api/audit-log?kategori=tracking');
        $this->assertSame('Pengulitan: selesai', $tracking->json('data.0.detail'));
    }

    public function test_kategori_akun_hanya_untuk_superadmin(): void
    {
        $this->audit('login_berhasil', 'users', '3');

        $this->actingAs($this->admin())->getJson('/admin/api/audit-log?kategori=akun')->assertStatus(403);

        $res = $this->actingAs($this->superAdmin())->getJson('/admin/api/audit-log?kategori=akun');
        $res->assertOk()->assertJsonCount(1, 'data');
        $this->assertSame('login_berhasil', $res->json('data.0.aksi'));
    }

    public function test_ringkasan_detail_tidak_memuat_data_pribadi(): void
    {
        $this->audit('hapus_hewan', 'hewan', '5', ['jenis' => 'Domba']);
        $this->audit('impor_penerima', 'distribusi', null, null, ['baru' => 2, 'diperbarui' => 1, 'gagal' => 0]);
        $this->audit('hapus_semua_penerima', 'distribusi', null, null, ['distribusi_terhapus' => 12], 'data uji');
        $this->audit('mulai_periode', 'periode_kurban', '2', null, ['tahun' => 2027]);
        $this->audit('ubah_periode', 'periode_kurban', '2', ['tahun' => 2026], ['tahun' => 2027]);
        $this->audit('tambah_mudhohi', 'mudhohi', '4', null, ['nama' => 'Ahmad']);

        $res = $this->actingAs($this->admin())->getJson('/admin/api/audit-log');
        $detail = collect($res->json('data'))->pluck('detail', 'aksi');

        $this->assertSame('Domba #5', $detail['hapus_hewan']);
        $this->assertSame('2 baru, 1 diperbarui', $detail['impor_penerima']);
        $this->assertSame('12 data penerima', $detail['hapus_semua_penerima']);
        $this->assertSame('Periode 2027', $detail['mulai_periode']);
        $this->assertSame('2026 → 2027', $detail['ubah_periode']);
        $this->assertSame('Ahmad', $detail['tambah_mudhohi']);
        $this->assertSame('data uji', collect($res->json('data'))->firstWhere('aksi', 'hapus_semua_penerima')['alasan']);
    }

    public function test_riwayat_dibagi_per_halaman_dengan_before(): void
    {
        foreach (range(1, 5) as $i) {
            $this->audit('tambah_hewan', 'hewan', (string) $i, null, ['jenis' => 'Sapi']);
        }
        $admin = $this->admin();

        $hal1 = $this->actingAs($admin)->getJson('/admin/api/audit-log?limit=2');
        $hal1->assertOk()->assertJsonCount(2, 'data')->assertJson(['has_more' => true, 'terbaru_id' => 5]);
        $terakhir = $hal1->json('data.1.id');

        $hal2 = $this->actingAs($admin)->getJson("/admin/api/audit-log?limit=2&before=$terakhir");
        $this->assertSame(['3', '2'], array_map(fn ($r) => substr($r['detail'], -1), $hal2->json('data')));

        $hal3 = $this->actingAs($admin)->getJson('/admin/api/audit-log?limit=10');
        $hal3->assertJsonCount(5, 'data')->assertJson(['has_more' => false]);
    }

    public function test_penghitung_belum_dibaca_memakai_parameter_after(): void
    {
        foreach (range(1, 3) as $i) {
            $this->audit('tambah_hewan', 'hewan', (string) $i, null, ['jenis' => 'Sapi']);
        }
        $admin = $this->admin();

        $this->actingAs($admin)->getJson('/admin/api/audit-log?limit=1&after=1')->assertJson(['belum_dibaca' => 2]);
        $this->actingAs($admin)->getJson('/admin/api/audit-log?limit=1&after=3')->assertJson(['belum_dibaca' => 0]);
        $this->assertNull($this->actingAs($admin)->getJson('/admin/api/audit-log')->json('belum_dibaca'));
    }
}
