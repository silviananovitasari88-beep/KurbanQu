<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuatTabelKurban;
use Tests\TestCase;

// Jalur sukses hapus periode dan reset data uji
class PeriodeHapusResetTest extends TestCase
{
    use BuatTabelKurban;

    private const KK1 = '3201010101010001';
    private const KK2 = '3201010101010002';

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanKurban();
    }

    private function hewanDenganMudhohi(int $periodeId): void
    {
        $idHewan = DB::table('hewan')->insertGetId(['jenis' => 'Sapi', 'periode_id' => $periodeId], 'id_hewan');
        DB::table('mudhohi')->insert(['nama_mudhohi' => 'Pak Haji', 'hewan_id_hewan' => $idHewan]);
    }

    public function test_hapus_periode_arsip_menghapus_datanya_saja(): void
    {
        $aktif = $this->periode(2026, true);
        $lama = $this->periode(2025, false);
        $this->hewanDenganMudhohi($lama);
        $this->penerima(self::KK1, 1, 'Budi', $lama);
        $this->penerima(self::KK2, 2, 'Siti', $aktif);

        $res = $this->actingAs($this->superAdmin())->deleteJson("/admin/api/periode/$lama", ['konfirmasi' => '2025']);

        $res->assertOk()->assertJson(['success' => true, 'message' => 'Periode 2025 dihapus.']);
        $this->assertSame(1, DB::table('periode_kurban')->count());
        $this->assertSame(0, DB::table('hewan')->count());
        $this->assertSame(0, DB::table('mudhohi')->count());
        $this->assertDatabaseMissing('warga', ['no_kk' => self::KK1]);
        $this->assertDatabaseHas('warga', ['no_kk' => self::KK2]);
    }

    public function test_hapus_periode_aktif_mengaktifkan_kembali_periode_sebelumnya(): void
    {
        $lama = $this->periode(2025, false);
        $aktif = $this->periode(2026, true);

        $res = $this->actingAs($this->superAdmin())->deleteJson("/admin/api/periode/$aktif", ['konfirmasi' => '2026']);

        $res->assertOk();
        $this->assertStringContainsString('Periode 2025 aktif kembali', $res->json('message'));
        $this->assertTrue((bool) DB::table('periode_kurban')->where('id', $lama)->value('is_aktif'));
    }

    public function test_hapus_satu_satunya_periode_menyisakan_nol_periode_aktif(): void
    {
        $aktif = $this->periode(2026, true);

        $res = $this->actingAs($this->superAdmin())->deleteJson("/admin/api/periode/$aktif", ['konfirmasi' => '2026']);

        $res->assertOk();
        $this->assertStringContainsString('Belum ada periode aktif', $res->json('message'));
        $this->assertSame(0, DB::table('periode_kurban')->count());
    }

    private function siapkanDataUji(): void
    {
        $pid = $this->periode(2026, true);
        DB::table('qr')->insert(['id_qr' => 1, 'no_antrian' => 1, 'dur_sesi' => 15]);
        $this->penerima(self::KK1, 1, 'Budi', $pid, 'selesai', 1);
        $this->hewanDenganMudhohi($pid);
        $this->stokMasuk(5);
        DB::table('tracking_steps')->insert(['urutan' => 5, 'label' => 'Siap Diambil', 'status' => 'done', 'time' => '09:00 WIB']);
    }

    public function test_reset_uji_mempertahankan_warga_dan_mendaftarkannya_lagi(): void
    {
        $this->siapkanDataUji();

        $res = $this->actingAs($this->superAdmin())->postJson('/admin/api/periode/reset-uji', ['konfirmasi' => 'RESET']);

        $res->assertOk()->assertJson(['success' => true]);
        $baru = DB::table('periode_kurban')->first();
        $this->assertSame(1, DB::table('periode_kurban')->count());
        $this->assertTrue((bool) $baru->is_aktif);
        $this->assertSame(0, DB::table('hewan')->count());
        $this->assertSame(0, DB::table('mudhohi')->count());
        $this->assertSame(0, DB::table('qr')->count());
        $this->assertSame(0, DB::table('stok_log')->count());
        $this->assertEquals(0, DB::table('stok_kurban')->where('id', 1)->value('stok_tersedia'));
        $this->assertSame('pending', DB::table('tracking_steps')->value('status'));

        $this->assertNull(DB::table('warga')->where('no_kk', self::KK1)->value('QR_id_qr'));
        $this->assertDatabaseHas('distribusi', ['warga_no_kk' => self::KK1, 'st_pengambilan' => 'pending', 'periode_id' => $baru->id]);
        $this->assertSame(1, DB::table('distribusi')->count());
    }

    public function test_reset_uji_dengan_hapus_penerima_mengosongkan_warga(): void
    {
        $this->siapkanDataUji();

        $this->actingAs($this->superAdmin())
            ->postJson('/admin/api/periode/reset-uji', ['konfirmasi' => 'RESET', 'hapus_penerima' => true])
            ->assertOk();

        $this->assertSame(0, DB::table('warga')->count());
        $this->assertSame(0, DB::table('distribusi')->count());
        $this->assertSame(1, DB::table('periode_kurban')->count());
    }
}
