<?php

namespace Tests\Feature;

use App\Http\Controllers\WargaQrController;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuatTabelKurban;
use Tests\TestCase;

// Login warga, nomor antrian, status pengambilan, dan kartu QR (WargaQrController)
class WargaQrTest extends TestCase
{
    use BuatTabelKurban;

    private const KK1 = '3201010101010001';
    private const KK2 = '3201010101010002';

    private int $pid;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanKurban();
        Storage::fake('local');
        $this->pid = $this->periode();
    }

    private function login(string $kk, string $nama)
    {
        return $this->postJson('/warga/login', ['nkk' => $kk, 'nama' => $nama]);
    }

    private function unduh(string $kk, string $nama)
    {
        return $this->postJson('/warga/download-qr', ['nkk' => $kk, 'nama' => $nama]);
    }

    private function lewatiBilaImagick(): void
    {
        if (extension_loaded('imagick')) {
            $this->markTestSkipped('Imagick aktif: kartu PNG diuji manual, tes ini memeriksa jalur SVG.');
        }
    }

    public function test_login_warga_berhasil_membuat_antrian_dan_menandai_login(): void
    {
        $this->penerima(self::KK1, 7, 'Budi Santoso', $this->pid);

        $res = $this->login(self::KK1, 'Budi Santoso');

        $res->assertOk()->assertJson(['success' => true, 'data' => ['no_antrian' => 1, 'login' => 'sudah_login']]);
        $this->assertSame(WargaQrController::kodeQr(7, self::KK1, $this->pid), $res->json('data.qrCode'));
        $this->assertMatchesRegularExpression('/^P00007-[0-9A-F]{10}$/', $res->json('data.qrCode'));
        $this->assertDatabaseHas('distribusi', ['warga_no_kk' => self::KK1, 'login' => 'sudah_login']);
        $this->assertNotNull(DB::table('warga')->where('no_kk', self::KK1)->value('QR_id_qr'));
    }

    public function test_nama_dicocokkan_tanpa_peduli_huruf_besar_dan_spasi_ganda(): void
    {
        $this->penerima(self::KK1, 7, 'Budi Santoso', $this->pid);

        $this->login(self::KK1, '  budi   SANTOSO ')->assertOk()->assertJson(['success' => true]);
    }

    public function test_login_ulang_mempertahankan_nomor_antrian_dan_warga_lain_dapat_berikutnya(): void
    {
        $this->penerima(self::KK1, 1, 'Budi', $this->pid);
        $this->penerima(self::KK2, 2, 'Siti', $this->pid);

        $this->assertEquals(1, $this->login(self::KK1, 'Budi')->json('data.no_antrian'));
        $this->assertEquals(2, $this->login(self::KK2, 'Siti')->json('data.no_antrian'));
        $this->assertEquals(1, $this->login(self::KK1, 'Budi')->json('data.no_antrian'));
    }

    public function test_login_gagal_bila_nama_atau_kk_tidak_cocok(): void
    {
        $this->penerima(self::KK1, 1, 'Budi', $this->pid);

        $this->login(self::KK1, 'Orang Lain')->assertStatus(404)->assertJson(['success' => false]);
        $this->login('999', 'Budi')->assertStatus(404);
        $this->postJson('/warga/login', ['nkk' => self::KK1])->assertStatus(422);
    }

    public function test_login_membuat_baris_distribusi_bila_belum_ada(): void
    {
        DB::table('warga')->insert(['no_kk' => self::KK1, 'nama_kk' => 'Budi', 'id_penerima' => 3]);

        $this->login(self::KK1, 'Budi')->assertOk();

        $this->assertDatabaseHas('distribusi', ['warga_no_kk' => self::KK1, 'periode_id' => $this->pid, 'login' => 'sudah_login']);
    }

    public function test_status_pengambilan_dibaca_dari_sesi_warga(): void
    {
        $this->penerima(self::KK1, 1, 'Budi', $this->pid, 'selesai');

        $this->withSession(['warga_nkk' => self::KK1])->getJson('/warga/status?nkk=' . self::KK1)
            ->assertOk()->assertJson(['success' => true, 'st_pengambilan' => 'selesai', 'dowload_qr' => 'Belum']);
    }

    public function test_status_tanpa_baris_distribusi_dianggap_pending(): void
    {
        $this->withSession(['warga_nkk' => '999'])->getJson('/warga/status?nkk=999')
            ->assertOk()->assertJson(['success' => false, 'st_pengambilan' => 'pending']);
    }

    public function test_unduh_qr_untuk_kk_tidak_dikenal_404(): void
    {
        $this->unduh('999', 'Siapa Saja')->assertStatus(404)->assertJson(['success' => false]);
    }

    public function test_unduh_qr_warga_tanpa_id_penerima_404(): void
    {
        DB::table('warga')->insert(['no_kk' => self::KK1, 'nama_kk' => 'Budi', 'id_penerima' => null]);

        $this->unduh(self::KK1, 'Budi')->assertStatus(404);
    }

    public function test_kartu_qr_berisi_kode_nama_dan_antrian(): void
    {
        $this->lewatiBilaImagick();
        $this->penerima(self::KK1, 7, 'Budi Santoso', $this->pid);

        $res = $this->unduh(self::KK1, 'Budi Santoso');

        $res->assertOk();
        $this->assertStringContainsString('image/svg+xml', $res->headers->get('Content-Type'));
        $this->assertStringContainsString('P00007', $res->getContent());
        $this->assertStringContainsString('Budi Santoso', $res->getContent());
        $this->assertEquals(1, DB::table('qr')->value('no_antrian'));
    }

    public function test_kartu_qr_sebelum_hari_h_menampilkan_jam_dikonfirmasi(): void
    {
        $this->lewatiBilaImagick();
        $this->penerima(self::KK1, 1, 'Budi', $this->pid);
        Storage::disk('local')->put('settings.json', json_encode(['tanggal_kurban' => '2999-01-01']));

        $this->assertStringContainsString('Dikonfirmasi Hari H', $this->unduh(self::KK1, 'Budi')->getContent());
    }

    public function test_perkiraan_jam_mengikuti_nomor_antrian_setelah_tahap_siap_diambil(): void
    {
        $this->lewatiBilaImagick();
        $this->penerima(self::KK1, 1, 'Budi', $this->pid);
        $this->penerima(self::KK2, 2, 'Siti', $this->pid);
        Storage::disk('local')->put('settings.json', json_encode(['tanggal_kurban' => '2000-01-01', 'lokasi_pengambilan' => 'Aula RW 05']));
        DB::table('tracking_steps')->insert(['urutan' => 5, 'label' => 'Siap Diambil', 'status' => 'done', 'time' => '09:00 WIB']);
        // perkiraan = sekarang + 15 menit x (antrian di depan yang belum ambil + 1)
        Carbon::setTestNow(Carbon::parse('2026-08-01 09:15:00', config('app.timezone')));

        $pertama = $this->unduh(self::KK1, 'Budi')->getContent();
        $kedua = $this->unduh(self::KK2, 'Siti')->getContent();

        $this->assertStringContainsString('09:30 WIB (perkiraan)', $pertama);
        $this->assertStringContainsString('09:45 WIB (perkiraan)', $kedua);
        $this->assertStringContainsString('Aula RW 05', $pertama);
        Carbon::setTestNow();
    }
}
