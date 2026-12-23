<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuatTabelKurban;
use Tests\TestCase;

// CRUD penerima kurban (PeriodeController): simpan/impor, daftar, snapshot, hapus
class CrudPenerimaTest extends TestCase
{
    use BuatTabelKurban;

    private int $pid;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanKurban();
        $this->pid = $this->periode();
    }

    private function kirim(array $penerima, string $mode = 'append')
    {
        return $this->actingAs($this->admin())
            ->postJson('/simpan-penerima', ['penerima' => $penerima, 'mode' => $mode]);
    }

    private function baris(string $kk, string $nama): array
    {
        return ['nkk' => $kk, 'nama' => $nama, 'alamat' => 'RT 01', 'notelp' => '0812'];
    }

    public function test_simpan_penerima_baru_membuat_warga_dan_distribusi(): void
    {
        $res = $this->kirim([
            $this->baris('3201010101010001', 'Budi'),
            $this->baris('3201010101010002', 'Siti'),
        ]);

        $res->assertOk()->assertJson(['success' => true, 'data' => ['created' => 2, 'updated' => 0, 'failed' => 0]]);
        $this->assertSame(2, DB::table('warga')->count());
        $this->assertEquals([1, 2], DB::table('warga')->orderBy('id_penerima')->pluck('id_penerima')->all());
        $this->assertSame(2, DB::table('distribusi')->where('periode_id', $this->pid)->where('st_pengambilan', 'pending')->count());
    }

    public function test_simpan_ulang_kk_yang_sama_memperbarui_bukan_menggandakan(): void
    {
        $this->kirim([$this->baris('3201010101010001', 'Budi')]);

        $res = $this->kirim([$this->baris('3201010101010001', 'Budi Santoso')]);

        $res->assertOk()->assertJson(['data' => ['created' => 0, 'updated' => 1]]);
        $this->assertSame(1, DB::table('warga')->count());
        $this->assertSame(1, DB::table('distribusi')->count());
        $this->assertSame('Budi Santoso', DB::table('warga')->value('nama_kk'));
    }

    public function test_no_kk_kurang_dari_sepuluh_digit_dihitung_gagal(): void
    {
        $res = $this->kirim([$this->baris('12345678', 'Budi'), $this->baris('3201010101010001', 'Siti')]);

        $res->assertOk()->assertJson(['data' => ['created' => 1, 'failed' => 1]]);
        $this->assertCount(1, $res->json('data.errors'));
    }

    public function test_simpan_penerima_menolak_data_tidak_valid(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->postJson('/simpan-penerima', ['penerima' => []])->assertStatus(422);
        $this->actingAs($admin)->postJson('/simpan-penerima', ['penerima' => [['nkk' => '123', 'nama' => 'Budi']]])
            ->assertStatus(422);
        $this->assertSame(0, DB::table('warga')->count());
    }

    public function test_simpan_penerima_ditolak_tanpa_periode_aktif(): void
    {
        DB::table('periode_kurban')->update(['is_aktif' => false]);

        $this->kirim([$this->baris('3201010101010001', 'Budi')])->assertStatus(422);
    }

    public function test_mode_ganti_menghapus_data_lama_periode_aktif(): void
    {
        $this->penerima('3201010101010009', 9, 'Lama', $this->pid);

        $res = $this->kirim([$this->baris('3201010101010001', 'Baru')], 'replace');

        $res->assertOk()->assertJson(['data' => ['created' => 1]]);
        $this->assertSame(['3201010101010001'], DB::table('warga')->pluck('no_kk')->all());
        $this->assertSame(1, DB::table('distribusi')->count());
    }

    public function test_daftar_penerima_memuat_status_pengambilan(): void
    {
        $this->penerima('3201010101010001', 1, 'Budi', $this->pid, 'pending');
        $this->penerima('3201010101010002', 2, 'Siti', $this->pid, 'selesai');

        $res = $this->actingAs($this->admin())->getJson('/admin/api/penerima/list');

        $res->assertOk()->assertJson(['success' => true, 'total' => 2]);
        $this->assertSame(['BELUM AMBIL', 'SUDAH AMBIL'], array_column($res->json('data'), 'status'));
        $this->assertSame('P00001', $res->json('data.0.qr_code'));
    }

    public function test_snapshot_distribusi_menandai_sudah_login_bila_punya_antrian(): void
    {
        DB::table('qr')->insert(['id_qr' => 1, 'no_antrian' => 3, 'dur_sesi' => 15]);
        $this->penerima('3201010101010001', 1, 'Budi', $this->pid, 'pending', 1);
        $this->penerima('3201010101010002', 2, 'Siti', $this->pid);

        $res = $this->actingAs($this->admin())->getJson('/admin/api/distribusi/snapshot');

        $res->assertOk();
        $this->assertSame('sudah_login', $res->json('data.3201010101010001.login'));
        $this->assertEquals(3, $res->json('data.3201010101010001.no_antrian'));
        $this->assertSame('belum_login', $res->json('data.3201010101010002.login'));
    }

    public function test_hapus_warga_wajib_alasan(): void
    {
        $this->penerima('3201010101010001', 1, 'Budi', $this->pid);

        $this->actingAs($this->admin())->deleteJson('/admin/api/warga', ['no_kk' => '3201010101010001'])->assertStatus(422);

        $this->assertSame(1, DB::table('warga')->count());
    }

    public function test_hapus_warga_tidak_ada_404(): void
    {
        $this->actingAs($this->admin())->withHeaders($this->alasan())
            ->deleteJson('/admin/api/warga', ['no_kk' => '000'])->assertStatus(404);
    }

    public function test_hapus_warga_menghapus_distribusi_dan_data_warga(): void
    {
        $this->penerima('3201010101010001', 1, 'Budi', $this->pid);

        $this->actingAs($this->admin())->withHeaders($this->alasan('pindah rumah'))
            ->deleteJson('/admin/api/warga', ['no_kk' => '3201010101010001'])
            ->assertOk()->assertJson(['data' => ['deleted_distribusi' => 1, 'deleted_warga' => 1]]);

        $this->assertSame(0, DB::table('warga')->count());
        $this->assertSame(0, DB::table('distribusi')->count());
    }

    public function test_hapus_warga_menyisakan_data_bila_punya_arsip_periode_lain(): void
    {
        $lama = $this->periode(2025, false);
        $this->penerima('3201010101010001', 1, 'Budi', $this->pid);
        DB::table('distribusi')->insert(['warga_no_kk' => '3201010101010001', 'st_pengambilan' => 'selesai', 'periode_id' => $lama]);

        $this->actingAs($this->admin())->withHeaders($this->alasan())
            ->deleteJson('/admin/api/warga', ['no_kk' => '3201010101010001'])
            ->assertOk()->assertJson(['data' => ['deleted_distribusi' => 1, 'deleted_warga' => 0]]);

        $this->assertSame(1, DB::table('warga')->count());
        $this->assertSame(1, DB::table('distribusi')->where('periode_id', $lama)->count());
    }

    public function test_hapus_semua_penerima_oleh_superadmin(): void
    {
        $this->penerima('3201010101010001', 1, 'Budi', $this->pid);
        $this->penerima('3201010101010002', 2, 'Siti', $this->pid);
        $super = $this->superAdmin();

        $this->actingAs($super)->deleteJson('/admin/api/penerima')->assertStatus(422);

        $this->actingAs($super)->withHeaders($this->alasan('data uji'))->deleteJson('/admin/api/penerima')
            ->assertOk()->assertJson(['data' => ['deleted_distribusi' => 2]]);
        $this->assertSame(0, DB::table('warga')->count());
        $this->assertSame(0, DB::table('distribusi')->count());
    }
}
