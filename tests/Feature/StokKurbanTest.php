<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuatTabelKurban;
use Tests\TestCase;

// Stok daging: tambah, atur, ubah, hapus lunak, pulihkan, reset uji (AdminController)
class StokKurbanTest extends TestCase
{
    use BuatTabelKurban;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanKurban();
    }

    private function stok()
    {
        return $this->actingAs($this->admin())->getJson('/admin/api/stok');
    }

    // baris riwayat "keluar" buatan tangan, meniru pengambilan warga
    private function keluar(int $jumlah): int
    {
        return DB::table('stok_log')->insertGetId([
            'tipe' => 'keluar', 'jumlah' => $jumlah, 'delta' => -$jumlah,
            'stok_sebelum' => 0, 'stok_sesudah' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_stok_awal_nol(): void
    {
        $res = $this->stok();

        $res->assertOk()->assertJson(['success' => true, 'data' => ['stok_tersedia' => 0, 'mode_uji' => true]]);
    }

    public function test_tambah_stok_memakai_keterangan_bawaan(): void
    {
        $res = $this->actingAs($this->admin())->postJson('/admin/api/stok/tambah', ['jumlah' => 10, 'keterangan' => '  ']);

        $res->assertOk()->assertJson(['success' => true, 'data' => ['stok_tersedia' => 10, 'total_masuk' => 10]]);
        $this->assertStringContainsString('Berhasil menambahkan 10 paket', $res->json('message'));
        $this->assertSame('masuk', $res->json('data.riwayat.0.tipe'));
        $this->assertSame('Penambahan stok kurban', $res->json('data.riwayat.0.keterangan'));
        $this->assertSame(10, $res->json('data.riwayat.0.stok_sesudah'));
    }

    public function test_tambah_stok_menolak_jumlah_tidak_valid(): void
    {
        $admin = $this->admin();

        foreach ([0, -3, 'abc', 100001] as $jumlah) {
            $this->actingAs($admin)->postJson('/admin/api/stok/tambah', ['jumlah' => $jumlah])->assertStatus(422);
        }
    }

    public function test_atur_stok_membuat_penyesuaian_dan_tidak_menggandakan_bila_sama(): void
    {
        $this->stokMasuk(10);
        $admin = $this->admin();

        $turun = $this->actingAs($admin)->postJson('/admin/api/stok/atur', ['stok_tersedia' => 3]);
        $turun->assertOk()->assertJson(['data' => ['stok_tersedia' => 3]]);
        $this->assertSame('penyesuaian', $turun->json('data.riwayat.0.tipe'));
        $this->assertSame(-7, $turun->json('data.riwayat.0.delta'));

        $this->actingAs($admin)->postJson('/admin/api/stok/atur', ['stok_tersedia' => 3])->assertOk();
        $this->assertSame(2, DB::table('stok_log')->count());

        $naik = $this->actingAs($admin)->postJson('/admin/api/stok/atur', ['stok_tersedia' => 8]);
        $this->assertSame(8, $naik->json('data.stok_tersedia'));
        $this->assertSame(5, $naik->json('data.riwayat.0.delta'));
    }

    public function test_atur_stok_menolak_angka_negatif(): void
    {
        $this->actingAs($this->admin())->postJson('/admin/api/stok/atur', ['stok_tersedia' => -1])->assertStatus(422);
    }

    public function test_stok_publik_hanya_memuat_angka(): void
    {
        $this->stokMasuk(4);

        $res = $this->getJson('/api/stok');

        $res->assertOk()->assertJson(['success' => true, 'tersedia' => 4, 'terpakai' => 0, 'data' => ['total_masuk' => 4]]);
        $this->assertArrayNotHasKey('riwayat', $res->json('data'));
    }

    public function test_ubah_jumlah_entri_masuk_mengganti_entri_lama(): void
    {
        $this->stokMasuk(10);

        $res = $this->actingAs($this->superAdmin())
            ->putJson('/admin/api/stok/mutasi/1', ['jumlah' => 12, 'keterangan' => 'koreksi hitung']);

        $res->assertOk()->assertJson(['success' => true, 'data' => ['stok_tersedia' => 12]]);
        $lama = DB::table('stok_log')->where('id', 1)->first();
        $this->assertNotNull($lama->dibatalkan_at);
        $this->assertSame('Diganti oleh edit', $lama->alasan_batal);
        $this->assertEquals(1, DB::table('stok_log')->where('id', 2)->value('diganti_dari'));
    }

    public function test_ubah_hanya_keterangan_tidak_menambah_baris(): void
    {
        $this->stokMasuk(10);

        $this->actingAs($this->superAdmin())->putJson('/admin/api/stok/mutasi/1', ['keterangan' => 'dari DKM'])->assertOk();

        $this->assertSame(1, DB::table('stok_log')->count());
        $this->assertSame('dari DKM', DB::table('stok_log')->where('id', 1)->value('keterangan'));
    }

    public function test_ubah_entri_tidak_ada_404_dan_entri_keluar_ditolak(): void
    {
        $this->stokMasuk(3);
        $super = $this->superAdmin();
        $keluar = $this->keluar(1);

        $this->actingAs($super)->putJson('/admin/api/stok/mutasi/999', ['jumlah' => 1])->assertStatus(404);
        $this->actingAs($super)->putJson("/admin/api/stok/mutasi/$keluar", ['jumlah' => 1])->assertStatus(422);
        $this->actingAs($super)->deleteJson("/admin/api/stok/mutasi/$keluar")->assertStatus(422);
    }

    public function test_ubah_ditolak_bila_sisa_stok_jadi_negatif(): void
    {
        $this->stokMasuk(2);
        $this->keluar(2);

        $this->actingAs($this->superAdmin())->putJson('/admin/api/stok/mutasi/1', ['jumlah' => 1])
            ->assertStatus(422)->assertJson(['success' => false]);

        $this->assertNull(DB::table('stok_log')->where('id', 1)->value('dibatalkan_at'));
    }

    public function test_hapus_lunak_lalu_pulihkan(): void
    {
        $this->stokMasuk(10);
        $super = $this->superAdmin();

        $hapus = $this->actingAs($super)->deleteJson('/admin/api/stok/mutasi/1', ['alasan' => 'salah ketik']);
        $hapus->assertOk()->assertJson(['data' => ['stok_tersedia' => 0]]);
        $this->assertSame('salah ketik', DB::table('stok_log')->where('id', 1)->value('alasan_batal'));

        $this->actingAs($super)->deleteJson('/admin/api/stok/mutasi/1')->assertStatus(422);

        $pulih = $this->actingAs($super)->postJson('/admin/api/stok/mutasi/1/pulihkan');
        $pulih->assertOk()->assertJson(['data' => ['stok_tersedia' => 10]]);

        $this->actingAs($super)->postJson('/admin/api/stok/mutasi/1/pulihkan')->assertStatus(422);
    }

    public function test_hapus_ditolak_bila_sisa_stok_jadi_negatif(): void
    {
        $this->stokMasuk(2);
        $this->keluar(2);

        $this->actingAs($this->superAdmin())->deleteJson('/admin/api/stok/mutasi/1')->assertStatus(422);

        $this->assertNull(DB::table('stok_log')->where('id', 1)->value('dibatalkan_at'));
    }

    public function test_entri_hasil_edit_tidak_bisa_dipulihkan_dan_id_tidak_ada_404(): void
    {
        $this->stokMasuk(10);
        $super = $this->superAdmin();
        $this->actingAs($super)->putJson('/admin/api/stok/mutasi/1', ['jumlah' => 12])->assertOk();

        $this->actingAs($super)->postJson('/admin/api/stok/mutasi/1/pulihkan')->assertStatus(422);
        $this->actingAs($super)->postJson('/admin/api/stok/mutasi/999/pulihkan')->assertStatus(404);
        $this->actingAs($super)->deleteJson('/admin/api/stok/mutasi/999')->assertStatus(404);
    }

    public function test_reset_uji_butuh_konfirmasi_lalu_mengosongkan_stok(): void
    {
        $this->stokMasuk(6);
        $super = $this->superAdmin();

        $this->actingAs($super)->postJson('/admin/api/stok/reset-uji', ['konfirmasi' => 'reset'])->assertStatus(422);
        $this->assertSame(1, DB::table('stok_log')->count());

        $this->actingAs($super)->postJson('/admin/api/stok/reset-uji', ['konfirmasi' => 'RESET'])
            ->assertOk()->assertJson(['data' => ['stok_tersedia' => 0]]);
        $this->assertSame(0, DB::table('stok_log')->count());
    }

    public function test_reset_uji_dinonaktifkan_di_production(): void
    {
        $this->stokMasuk(6);
        $this->app['env'] = 'production';
        // di production CSRF aktif; yang diuji di sini penjaga production, bukan CSRF
        $this->withoutMiddleware([\App\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class]);

        $this->actingAs($this->superAdmin())->postJson('/admin/api/stok/reset-uji', ['konfirmasi' => 'RESET'])
            ->assertStatus(403);

        $this->assertSame(1, DB::table('stok_log')->count());
    }
}
