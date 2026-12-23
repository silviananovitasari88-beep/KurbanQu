<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuatTabelKurban;
use Tests\TestCase;

// Tracking proses kurban (TrackingController), validasi scan, dan pengaturan sistem (AdminController)
class TrackingPengaturanTest extends TestCase
{
    use BuatTabelKurban;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanKurban();
        Storage::fake('local');
    }

    private function step(int $urutan, string $status, ?string $time = null): void
    {
        DB::table('tracking_steps')->insert(['urutan' => $urutan, 'label' => "Tahap $urutan", 'status' => $status, 'time' => $time]);
    }

    public function test_tracking_kosong_menampilkan_lima_tahap_pending(): void
    {
        $res = $this->getJson('/api/tracking');

        $res->assertOk()->assertJsonCount(5, 'steps');
        $this->assertSame(['pending'], array_values(array_unique(array_column($res->json('steps'), 'status'))));
        $this->assertSame('—', $res->json('steps.0.time'));
    }

    public function test_ubah_tahap_baru_membuat_baris_dengan_label_dan_jam(): void
    {
        $res = $this->actingAs($this->admin())->postJson('/admin/api/tracking/1', ['status' => 'active']);

        $res->assertOk()->assertJson(['success' => true]);
        $this->assertDatabaseHas('tracking_steps', ['urutan' => 1, 'label' => 'Penyembelihan', 'status' => 'active']);
        $this->assertMatchesRegularExpression('/^\d{2}:\d{2} WIB$/', DB::table('tracking_steps')->value('time'));
        $this->assertSame('active', $this->getJson('/api/tracking')->json('steps.0.status'));
    }

    public function test_ubah_tahap_yang_sudah_ada_memperbarui_status(): void
    {
        $this->step(1, 'active', '08:00 WIB');
        $admin = $this->admin();

        $this->actingAs($admin)->postJson('/admin/api/tracking/1', ['status' => 'done'])->assertOk();
        $this->assertSame(1, DB::table('tracking_steps')->count());
        $this->assertSame('done', DB::table('tracking_steps')->value('status'));

        $this->actingAs($admin)->postJson('/admin/api/tracking/1', ['status' => 'pending'])->assertOk();
        $this->assertNull(DB::table('tracking_steps')->value('time'));
    }

    public function test_tahap_di_luar_daftar_diberi_label_bawaan(): void
    {
        $this->actingAs($this->admin())->postJson('/admin/api/tracking/9', ['status' => 'active'])->assertOk();

        $this->assertDatabaseHas('tracking_steps', ['urutan' => 9, 'label' => 'Tahap 9']);
    }

    public function test_ubah_tahap_menolak_status_tidak_dikenal(): void
    {
        $this->actingAs($this->admin())->postJson('/admin/api/tracking/1', ['status' => 'selesai'])->assertStatus(422);

        $this->assertSame(0, DB::table('tracking_steps')->count());
    }

    public function test_reset_tracking_mengembalikan_semua_tahap_ke_pending(): void
    {
        $this->step(1, 'done', '08:00 WIB');
        $this->step(2, 'active', '08:30 WIB');

        $this->actingAs($this->admin())->postJson('/admin/api/tracking/reset')->assertOk();

        $this->assertSame(0, DB::table('tracking_steps')->where('status', '!=', 'pending')->count());
        $this->assertSame(0, DB::table('tracking_steps')->whereNotNull('time')->count());
    }

    public function test_tracking_dan_reset_butuh_login_admin(): void
    {
        $this->postJson('/admin/api/tracking/1', ['status' => 'active'])->assertStatus(401);
        $this->postJson('/admin/api/tracking/reset')->assertStatus(401);
    }

    public function test_validasi_scan_belum_siap_bila_belum_ada_progres(): void
    {
        $this->getJson('/api/scan-validation')->assertOk()
            ->assertJson(['qr_ready' => false, 'any_progress' => false, 'step5_status' => 'pending']);
    }

    public function test_validasi_scan_ada_progres_tapi_belum_siap_diambil(): void
    {
        $this->step(1, 'done', '08:00 WIB');
        $this->step(5, 'pending');

        $this->getJson('/api/scan-validation')->assertOk()
            ->assertJson(['qr_ready' => false, 'any_progress' => true]);
    }

    public function test_validasi_scan_siap_setelah_tahap_lima_selesai(): void
    {
        $this->step(4, 'active', '09:30 WIB');
        $this->step(5, 'done', '10:15 WIB');

        $res = $this->getJson('/api/scan-validation');

        $res->assertOk()->assertJson(['qr_ready' => true, 'step5_status' => 'done', 'step5_time' => '10:15 WIB'])
            ->assertJsonCount(2, 'steps');
    }

    public function test_pengaturan_bawaan(): void
    {
        $this->getJson('/api/settings')->assertOk()
            ->assertJson(['data' => ['tanggal_kurban' => null, 'lokasi_pengambilan' => 'Masjid Al-Ikhlas']]);
    }

    public function test_simpan_pengaturan_lalu_terbaca_publik(): void
    {
        $this->actingAs($this->admin())->postJson('/admin/api/settings', [
            'tanggal_kurban' => '2027-05-27', 'lokasi_pengambilan' => 'Lapangan RW 05',
        ])->assertOk()->assertJson(['success' => true]);

        $this->getJson('/api/settings')->assertJson(['data' => ['tanggal_kurban' => '2027-05-27', 'lokasi_pengambilan' => 'Lapangan RW 05']]);
    }

    public function test_lokasi_kosong_tidak_menimpa_lokasi_lama(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->postJson('/admin/api/settings', ['tanggal_kurban' => '2027-05-27', 'lokasi_pengambilan' => 'Aula'])->assertOk();

        $this->actingAs($admin)->postJson('/admin/api/settings', ['tanggal_kurban' => '2027-05-28', 'lokasi_pengambilan' => ''])->assertOk();

        $this->getJson('/api/settings')->assertJson(['data' => ['tanggal_kurban' => '2027-05-28', 'lokasi_pengambilan' => 'Aula']]);
    }

    public function test_simpan_pengaturan_menolak_format_tanggal_salah(): void
    {
        $this->actingAs($this->admin())->postJson('/admin/api/settings', ['tanggal_kurban' => '27/05/2027', 'lokasi_pengambilan' => 'Aula'])
            ->assertStatus(422);
    }
}
