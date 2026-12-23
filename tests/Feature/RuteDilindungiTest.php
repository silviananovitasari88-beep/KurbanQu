<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\BuatTabelAdmin;
use Tests\TestCase;

class RuteDilindungiTest extends TestCase
{
    use BuatTabelAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buatTabelAdmin();
    }

    private function akun(string $username, string $role = 'admin', bool $aktif = true): User
    {
        return User::create([
            'username'  => $username,
            'name'      => $username,
            'password'  => 'rahasia123',
            'role'      => $role,
            'is_active' => $aktif,
        ]);
    }

    private function ruteAdminApi(): array
    {
        $hasil = [];
        foreach (Route::getRoutes() as $r) {
            if (!str_starts_with($r->uri(), 'admin/api') && $r->uri() !== 'simpan-penerima') {
                continue;
            }
            foreach (array_diff($r->methods(), ['HEAD', 'OPTIONS']) as $metode) {
                $hasil[] = [$metode, '/' . preg_replace('/\{[^}]+\}/', '1', $r->uri())];
            }
        }

        return $hasil;
    }

    private function ruteSuperAdmin(): array
    {
        return [
            ['POST', '/admin/api/periode/reset-uji'],
            ['DELETE', '/admin/api/periode/1'],
            ['POST', '/admin/api/stok/reset-uji'],
            ['PUT', '/admin/api/stok/mutasi/1'],
            ['DELETE', '/admin/api/stok/mutasi/1'],
            ['POST', '/admin/api/stok/mutasi/1/pulihkan'],
            ['DELETE', '/admin/api/penerima'],
            ['DELETE', '/admin/api/penerima/clear-all'],
        ];
    }

    public function test_semua_rute_admin_api_tanpa_login_401(): void
    {
        $rute = $this->ruteAdminApi();
        $this->assertNotEmpty($rute);

        foreach ($rute as [$metode, $url]) {
            $this->assertSame(401, $this->json($metode, $url)->status(), "$metode $url");
        }
    }

    public function test_admin_biasa_403_di_rute_super_admin(): void
    {
        $admin = $this->akun('budi');

        foreach ($this->ruteSuperAdmin() as [$metode, $url]) {
            $this->assertSame(403, $this->actingAs($admin)->json($metode, $url)->status(), "$metode $url");
        }
    }

    public function test_superadmin_lolos_di_rute_super_admin(): void
    {
        $super = $this->akun('bos', 'super_admin');

        foreach ($this->ruteSuperAdmin() as [$metode, $url]) {
            $this->assertNotContains($this->actingAs($super)->json($metode, $url)->status(), [401, 403], "$metode $url");
        }
    }

    public function test_admin_nonaktif_ditolak_dan_sesinya_putus(): void
    {
        $this->actingAs($this->akun('lama', 'admin', false));

        $this->getJson('/admin/api/stok')->assertStatus(401);
        $this->assertGuest();
    }

    public function test_login_akun_nonaktif_pesannya_sama_dengan_password_salah(): void
    {
        $this->akun('lama', 'admin', false);
        $this->akun('aktif');

        $nonaktif = $this->postJson('/auth/login', ['username' => 'lama', 'password' => 'rahasia123']);
        $salah = $this->postJson('/auth/login', ['username' => 'aktif', 'password' => 'salah-banget']);

        $nonaktif->assertStatus(401);
        $this->assertSame($salah->json('message'), $nonaktif->json('message'));
    }

    public function test_password_benar_belum_login_sebelum_kode(): void
    {
        $this->akun('aktif');

        $this->postJson('/auth/login', ['username' => 'aktif', 'password' => 'rahasia123'])
            ->assertOk()->assertJson(['next' => 'setup']);
        $this->assertGuest();
    }

    public function test_daftar_publik_sudah_dihapus(): void
    {
        $this->postJson('/auth/register', [
            'username' => 'siapa-saja', 'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123', 'kode_spesial' => 'kodenya',
        ])->assertStatus(404);

        $this->assertNull(User::where('username', 'siapa-saja')->first());
    }

    public function test_rute_publik_warga_tetap_terbuka(): void
    {
        foreach (['/api/stok', '/api/settings', '/api/tracking', '/api/scan-validation', '/api/hewan', '/api/mudhohi'] as $url) {
            $this->assertNotContains($this->getJson($url)->status(), [401, 403], $url);
        }
    }

    public function test_login_warga_dibatasi_sepuluh_per_menit_untuk_satu_kk(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->assertNotSame(429, $this->postJson('/warga/login', ['nkk' => '111', 'nama' => 'x'])->status());
        }
        $this->postJson('/warga/login', ['nkk' => '111', 'nama' => 'x'])->assertStatus(429);
    }

    private function buatTabelDistribusi(): void
    {
        // status() kini membaca tahap tracking untuk perkiraan jam
        Schema::create('tracking_steps', function (Blueprint $t) {
            $t->id();
            $t->unsignedTinyInteger('urutan');
            $t->string('label')->nullable();
            $t->string('status')->default('pending');
            $t->string('time')->nullable();
        });

        // status() kini membaca periode aktif
        Schema::create('periode_kurban', function (Blueprint $t) {
            $t->id();
            $t->boolean('is_aktif')->default(false);
        });
        DB::table('periode_kurban')->insert(['id' => 1, 'is_aktif' => true]);

        Schema::create('distribusi', function (Blueprint $t) {
            $t->id('id_stok');
            $t->string('warga_no_kk');
            $t->string('st_pengambilan')->nullable();
            $t->string('mtd_pengambilan')->nullable();
            $t->string('dowload_qr')->nullable();
            $t->integer('QR_id_qr')->nullable();
            $t->integer('periode_id')->nullable();
            $t->timestamp('updated_at')->nullable();
        });
        DB::table('distribusi')->insert(['warga_no_kk' => '123', 'st_pengambilan' => 'sudah', 'mtd_pengambilan' => 'scan', 'periode_id' => 1]);
    }

    public function test_status_tanpa_sesi_warga_selalu_pending(): void
    {
        $this->buatTabelDistribusi();

        $res = $this->getJson('/warga/status?nkk=123');

        $res->assertOk()->assertJson(['success' => false, 'st_pengambilan' => 'pending']);
    }

    public function test_status_untuk_kk_lain_dari_sesi_ditolak(): void
    {
        $this->buatTabelDistribusi();

        $this->withSession(['warga_nkk' => '999'])->getJson('/warga/status?nkk=123')
            ->assertOk()->assertJson(['success' => false, 'st_pengambilan' => 'pending']);
    }

    public function test_status_untuk_kk_milik_sesi_ditampilkan(): void
    {
        $this->buatTabelDistribusi();

        $this->withSession(['warga_nkk' => '123'])->getJson('/warga/status?nkk=123')
            ->assertOk()->assertJson(['success' => true, 'st_pengambilan' => 'sudah']);
    }

    public function test_sesi_warga_hanya_ditandai_bila_respons_sukses(): void
    {
        Route::middleware(['web', 'warga.sesi:tandai'])->post('/_uji/ok', fn () => response()->json(['success' => true]));
        Route::middleware(['web', 'warga.sesi:tandai'])->post('/_uji/gagal', fn () => response()->json([], 404));

        $this->postJson('/_uji/gagal', ['nkk' => '12-3'])
            ->assertStatus(404)->assertSessionMissing('warga_nkk');

        $this->postJson('/_uji/ok', ['nkk' => '12-3'])
            ->assertOk()->assertSessionHas('warga_nkk', '123');
    }
}
