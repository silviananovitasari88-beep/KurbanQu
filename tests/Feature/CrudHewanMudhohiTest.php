<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuatTabelKurban;
use Tests\TestCase;

// CRUD hewan (PeriodeController) dan mudhohi (AdminController)
class CrudHewanMudhohiTest extends TestCase
{
    use BuatTabelKurban;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanKurban();
    }

    private function dataHewan(array $ubah = []): array
    {
        return array_merge([
            'jenis' => 'Sapi', 'sehat' => 'Sehat', 'cacat' => 'Tidak Cacat',
            'umur' => '2 tahun', 'berat' => '300 kg', 'st_syariat' => true,
        ], $ubah);
    }

    private function hewan(string $jenis, int $periodeId): int
    {
        return DB::table('hewan')->insertGetId(['jenis' => $jenis, 'periode_id' => $periodeId], 'id_hewan');
    }

    public function test_tambah_hewan_tersimpan_di_periode_aktif(): void
    {
        $pid = $this->periode();
        $admin = $this->admin();

        $res = $this->actingAs($admin)->postJson('/admin/api/hewan', $this->dataHewan());

        $res->assertOk()->assertJson(['success' => true]);
        $this->assertDatabaseHas('hewan', [
            'id_hewan' => $res->json('data.id_hewan'), 'jenis' => 'Sapi',
            'periode_id' => $pid, 'admin_id_admin' => $admin->id,
        ]);
    }

    public function test_tambah_hewan_ditolak_bila_data_tidak_valid(): void
    {
        $this->periode();

        $this->actingAs($this->admin())->postJson('/admin/api/hewan', $this->dataHewan(['jenis' => 'Ayam']))
            ->assertStatus(422);

        $this->assertSame(0, DB::table('hewan')->count());
    }

    public function test_tambah_hewan_ditolak_tanpa_periode_aktif(): void
    {
        $this->actingAs($this->admin())->postJson('/admin/api/hewan', $this->dataHewan())
            ->assertStatus(422)->assertJson(['success' => false]);
    }

    public function test_daftar_hewan_hanya_periode_aktif_dan_arsip_lewat_parameter(): void
    {
        $lama = $this->periode(2025, false);
        $aktif = $this->periode(2026, true);
        $this->hewan('Sapi', $lama);
        $this->hewan('Domba', $aktif);
        $this->hewan('Kambing', $aktif);
        $admin = $this->admin();

        $this->actingAs($admin)->getJson('/admin/api/hewan')->assertOk()->assertJsonCount(2, 'data');

        $arsip = $this->actingAs($admin)->getJson("/admin/api/hewan?periode=$lama");
        $arsip->assertJsonCount(1, 'data');
        $this->assertSame('Sapi', $arsip->json('data.0.jenis'));
    }

    public function test_daftar_hewan_publik_tanpa_login(): void
    {
        $this->hewan('Sapi', $this->periode());

        $this->getJson('/api/hewan')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_hapus_hewan_wajib_alasan(): void
    {
        $id = $this->hewan('Sapi', $this->periode());

        $this->actingAs($this->admin())->deleteJson("/admin/api/hewan/$id")->assertStatus(422);

        $this->assertDatabaseHas('hewan', ['id_hewan' => $id]);
    }

    public function test_hapus_hewan_tidak_ada_404(): void
    {
        $this->periode();

        $this->actingAs($this->admin())->withHeaders($this->alasan())
            ->deleteJson('/admin/api/hewan/999')->assertStatus(404);
    }

    public function test_hewan_periode_arsip_tidak_bisa_dihapus(): void
    {
        $lama = $this->periode(2025, false);
        $this->periode(2026, true);
        $id = $this->hewan('Sapi', $lama);

        $this->actingAs($this->admin())->withHeaders($this->alasan())
            ->deleteJson("/admin/api/hewan/$id")->assertStatus(403);

        $this->assertDatabaseHas('hewan', ['id_hewan' => $id]);
    }

    public function test_hapus_hewan_ikut_menghapus_mudhohinya(): void
    {
        $id = $this->hewan('Sapi', $this->periode());
        DB::table('mudhohi')->insert([
            ['nama_mudhohi' => 'A', 'hewan_id_hewan' => $id],
            ['nama_mudhohi' => 'B', 'hewan_id_hewan' => $id],
        ]);

        $this->actingAs($this->admin())->withHeaders($this->alasan('salah input'))
            ->deleteJson("/admin/api/hewan/$id")->assertOk()->assertJson(['success' => true]);

        $this->assertSame(0, DB::table('hewan')->count());
        $this->assertSame(0, DB::table('mudhohi')->count());
    }

    public function test_tambah_mudhohi_tersimpan(): void
    {
        $hid = $this->hewan('Sapi', $this->periode());
        $admin = $this->admin();

        $res = $this->actingAs($admin)->postJson('/admin/api/mudhohi', [
            'nama_mudhohi' => 'Ahmad', 'alamat' => 'RT 02',
            'notelp_mudhohi' => '0812345678', 'hewan_id_hewan' => $hid,
        ]);

        $res->assertOk()->assertJson(['success' => true]);
        $this->assertDatabaseHas('mudhohi', [
            'id_mudhohi' => $res->json('data.id_mudhohi'), 'nama_mudhohi' => 'Ahmad',
            'hewan_id_hewan' => $hid, 'admin_id_admin' => $admin->id,
        ]);
    }

    public function test_tambah_mudhohi_ditolak_bila_hewan_tidak_ada_atau_nama_kosong(): void
    {
        $hid = $this->hewan('Sapi', $this->periode());
        $admin = $this->admin();

        $this->actingAs($admin)->postJson('/admin/api/mudhohi', ['nama_mudhohi' => 'Ahmad', 'hewan_id_hewan' => 999])
            ->assertStatus(422);
        $this->actingAs($admin)->postJson('/admin/api/mudhohi', ['hewan_id_hewan' => $hid])
            ->assertStatus(422);

        $this->assertSame(0, DB::table('mudhohi')->count());
    }

    public function test_daftar_mudhohi_hanya_periode_aktif(): void
    {
        $lama = $this->hewan('Sapi', $this->periode(2025, false));
        $baru = $this->hewan('Sapi', $this->periode(2026, true));
        DB::table('mudhohi')->insert([
            ['nama_mudhohi' => 'Lama', 'hewan_id_hewan' => $lama],
            ['nama_mudhohi' => 'Baru', 'hewan_id_hewan' => $baru],
        ]);

        $res = $this->actingAs($this->admin())->getJson('/admin/api/mudhohi');

        $res->assertOk()->assertJsonCount(1, 'data');
        $this->assertSame('Baru', $res->json('data.0.nama_mudhohi'));
    }

    public function test_hapus_mudhohi(): void
    {
        $hid = $this->hewan('Sapi', $this->periode());
        $id = DB::table('mudhohi')->insertGetId(['nama_mudhohi' => 'Ahmad', 'hewan_id_hewan' => $hid], 'id_mudhohi');

        $this->actingAs($this->admin())->deleteJson("/admin/api/mudhohi/$id")
            ->assertOk()->assertJson(['success' => true]);

        $this->assertSame(0, DB::table('mudhohi')->count());
    }
}
