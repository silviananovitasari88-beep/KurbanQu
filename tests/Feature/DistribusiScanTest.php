<?php

namespace Tests\Feature;

use App\Http\Controllers\WargaQrController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuatTabelKurban;
use Tests\TestCase;

// Distribusi (manual/QR), pembatalan, pencarian QR, dan file impor sementara (AdminController)
class DistribusiScanTest extends TestCase
{
    use BuatTabelKurban;

    private const KK = '3201010101010001';

    private int $pid;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanKurban();
        $this->pid = $this->periode();
    }

    // satu penerima dengan QR id 1; mengembalikan id_stok
    private function seedSatu(string $status = 'pending'): int
    {
        DB::table('qr')->insert(['id_qr' => 1, 'no_antrian' => 1, 'dur_sesi' => 15]);

        return $this->penerima(self::KK, 1, 'Budi', $this->pid, $status, 1);
    }

    private function ambil(int $idStok, array $tambah = [])
    {
        return $this->actingAs($this->admin())
            ->postJson("/admin/api/distribusi/$idStok/manual", array_merge(['warga_no_kk' => self::KK], $tambah));
    }

    public function test_distribusi_manual_baris_tidak_ada_404(): void
    {
        $this->actingAs($this->admin())->postJson('/admin/api/distribusi/99/manual', ['warga_no_kk' => self::KK])
            ->assertStatus(404)->assertJson(['success' => false]);
    }

    public function test_distribusi_manual_ditolak_bila_kk_tidak_cocok(): void
    {
        $id = $this->seedSatu();

        $this->actingAs($this->admin())->postJson("/admin/api/distribusi/$id/manual", ['warga_no_kk' => '999'])
            ->assertStatus(422);
    }

    public function test_distribusi_manual_ditolak_bila_stok_habis(): void
    {
        $id = $this->seedSatu();

        $this->ambil($id)->assertStatus(422)->assertJson(['error_code' => 'STOK_HABIS']);

        $this->assertDatabaseHas('distribusi', ['id_stok' => $id, 'st_pengambilan' => 'pending']);
    }

    public function test_distribusi_manual_mengurangi_stok_dan_menandai_selesai(): void
    {
        $id = $this->seedSatu();
        $this->stokMasuk(5);

        $res = $this->ambil($id);

        $res->assertOk()->assertJson(['success' => true, 'data' => ['st_pengambilan' => 'selesai', 'mtd_pengambilan' => 'Manual']]);
        $this->assertSame(4, $res->json('stok.stok_tersedia'));
        $this->assertDatabaseHas('distribusi', ['id_stok' => $id, 'st_pengambilan' => 'selesai', 'mtd_pengambilan' => 'Manual']);
    }

    public function test_pengambilan_kedua_untuk_kk_yang_sama_ditolak_dan_tidak_mengurangi_stok(): void
    {
        $id = $this->seedSatu();
        $this->stokMasuk(5);

        $this->ambil($id)->assertOk();
        $kedua = $this->ambil($id);

        $kedua->assertStatus(409)->assertJson(['error_code' => 'SUDAH_DIAMBIL']);
        $this->assertSame(4, $kedua->json('stok.stok_tersedia'));
    }

    public function test_qr_ditolak_sebelum_tahap_siap_diambil_selesai(): void
    {
        $id = $this->seedSatu();
        $this->stokMasuk(3);

        $this->ambil($id, ['metode' => 'QR'])->assertStatus(422)->assertJson(['error_code' => 'QR_NOT_READY']);

        $this->assertDatabaseHas('distribusi', ['id_stok' => $id, 'st_pengambilan' => 'pending']);
    }

    public function test_qr_berhasil_setelah_tahap_siap_diambil_selesai(): void
    {
        $id = $this->seedSatu();
        $this->stokMasuk(3);
        DB::table('tracking_steps')->insert(['urutan' => 5, 'label' => 'Siap Diambil', 'status' => 'done', 'time' => '10:00 WIB']);

        $res = $this->ambil($id, ['metode' => 'QR', 'qr_id_qr' => '1']);

        $res->assertOk()->assertJson(['data' => ['mtd_pengambilan' => 'QR']]);
        $this->assertNotNull(DB::table('qr')->where('id_qr', 1)->value('jam_pengambilan'));
    }

    public function test_batalkan_mengembalikan_stok_dan_status(): void
    {
        $id = $this->seedSatu();
        $this->stokMasuk(5);
        $this->ambil($id)->assertOk();

        $res = $this->actingAs($this->admin())->postJson("/admin/api/distribusi/$id/batalkan");

        $res->assertOk()->assertJson(['success' => true]);
        $this->assertSame(5, $res->json('stok.stok_tersedia'));
        $this->assertDatabaseHas('distribusi', ['id_stok' => $id, 'st_pengambilan' => 'pending', 'mtd_pengambilan' => null]);
    }

    public function test_batalkan_baris_yang_belum_diambil_tidak_mengubah_stok(): void
    {
        $id = $this->seedSatu();
        $this->stokMasuk(2);

        $res = $this->actingAs($this->admin())->postJson("/admin/api/distribusi/$id/batalkan");

        $this->assertSame(2, $res->json('stok.stok_tersedia'));
    }

    private function kodeSah(int $idPenerima = 1): string
    {
        return WargaQrController::kodeQr($idPenerima, self::KK, $this->pid);
    }

    public function test_scan_qr_bertanda_tangan_menemukan_penerima(): void
    {
        $this->seedSatu();

        $res = $this->actingAs($this->admin())->getJson('/admin/api/scan/' . $this->kodeSah());

        $res->assertOk()->assertJson([
            'success' => true, 'claimed' => false,
            'data' => ['nama_kk' => 'Budi', 'qr_code' => 'P00001', 'st_pengambilan' => 'pending'],
        ]);
    }

    public function test_scan_menandai_penerima_yang_sudah_mengambil(): void
    {
        $this->seedSatu('selesai');

        $this->actingAs($this->admin())->getJson('/admin/api/scan/' . $this->kodeSah())
            ->assertOk()->assertJson(['claimed' => true]);
    }

    public function test_scan_kode_polos_tanpa_tanda_tangan_ditolak(): void
    {
        $this->seedSatu();
        $admin = $this->admin();

        foreach (['P00001', '1', 'P00001-ZZZZZZZZZZ'] as $kode) {
            $this->actingAs($admin)->getJson("/admin/api/scan/$kode")
                ->assertStatus(422)->assertJson(['error_code' => 'QR_TIDAK_SAH']);
        }
    }

    public function test_scan_tanda_tangan_palsu_atau_penerima_tidak_ada_404(): void
    {
        $this->seedSatu();

        $this->actingAs($this->admin())->getJson('/admin/api/scan/P00001-AAAAAAAAAA')
            ->assertStatus(404)->assertJson(['error_code' => 'QR_NOT_FOUND']);
        $this->actingAs($this->admin())->getJson('/admin/api/scan/' . $this->kodeSah(99))
            ->assertStatus(404)->assertJson(['error_code' => 'QR_NOT_FOUND']);
    }

    public function test_hapus_file_impor_sementara(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('imports/tmp/data.csv', 'x');
        $admin = $this->admin();

        $this->actingAs($admin)->deleteJson('/admin/api/import-temp', ['temp_file' => 'data.csv'])
            ->assertOk()->assertJson(['message' => 'File sementara berhasil dihapus.']);
        Storage::disk('local')->assertMissing('imports/tmp/data.csv');

        $this->actingAs($admin)->deleteJson('/admin/api/import-temp', ['temp_file' => 'data.csv'])
            ->assertOk()->assertJson(['message' => 'File sementara tidak ditemukan.']);

        $this->actingAs($admin)->deleteJson('/admin/api/import-temp', [])->assertStatus(422);
    }
}
