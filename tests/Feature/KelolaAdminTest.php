<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\Concerns\BuatTabelAdmin;
use Tests\TestCase;

class KelolaAdminTest extends TestCase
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

    private function denganDuaFaAktif(User $u): User
    {
        $u->forceFill([
            'two_factor_secret'         => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at'   => now(),
            'two_factor_recovery_codes' => ['hash-1', 'hash-2'],
            'two_factor_last_ts'        => 123456,
        ])->save();

        return $u;
    }

    public function test_toggle_menonaktifkan_dan_mengaktifkan(): void
    {
        $this->actingAs($this->akun('bos', 'super_admin'));
        $admin = $this->akun('sisil');

        $this->postJson("/super-admin/api/admin/{$admin->id}/toggle")
            ->assertOk()->assertJson(['is_active' => false]);
        $this->assertFalse($admin->refresh()->is_active);
        $this->assertDatabaseHas('audit_log', ['aksi' => 'admin_nonaktif', 'aktor' => 'bos']);

        $this->postJson("/super-admin/api/admin/{$admin->id}/toggle")
            ->assertOk()->assertJson(['is_active' => true]);
        $this->assertTrue($admin->refresh()->is_active);
        $this->assertDatabaseHas('audit_log', ['aksi' => 'admin_aktif', 'aktor' => 'bos']);
    }

    public function test_aktifkan_ditolak_bila_kuota_penuh(): void
    {
        $this->actingAs($this->akun('bos', 'super_admin'));
        for ($i = 1; $i <= 5; $i++) {
            $this->akun("aktif$i");
        }
        $mati = $this->akun('mati', 'admin', false);

        $this->postJson("/super-admin/api/admin/{$mati->id}/toggle")->assertStatus(422);

        $this->assertFalse($mati->refresh()->is_active);
    }

    public function test_menonaktifkan_tetap_bisa_walau_kuota_penuh(): void
    {
        $this->actingAs($this->akun('bos', 'super_admin'));
        for ($i = 1; $i <= 5; $i++) {
            $this->akun("aktif$i");
        }
        $admin = User::where('username', 'aktif1')->first();

        $this->postJson("/super-admin/api/admin/{$admin->id}/toggle")->assertOk()->assertJson(['is_active' => false]);
    }

    public function test_reset_2fa_mengosongkan_kolom(): void
    {
        $this->actingAs($this->akun('bos', 'super_admin'));
        $admin = $this->denganDuaFaAktif($this->akun('sisil'));

        $this->postJson("/super-admin/api/admin/{$admin->id}/reset-2fa")->assertOk();

        $admin->refresh();
        $this->assertNull($admin->two_factor_secret);
        $this->assertNull($admin->two_factor_confirmed_at);
        $this->assertNull($admin->two_factor_recovery_codes);
        $this->assertNull($admin->two_factor_last_ts);
        $this->assertDatabaseHas('audit_log', ['aksi' => '2fa_reset', 'aktor' => 'bos']);
    }

    public function test_reset_2fa_membuat_login_berikutnya_diarahkan_ke_setup(): void
    {
        $admin = $this->denganDuaFaAktif($this->akun('sisil'));
        $this->actingAs($this->akun('bos', 'super_admin'));
        $this->postJson("/super-admin/api/admin/{$admin->id}/reset-2fa")->assertOk();
        $this->post('/logout');

        $this->postJson('/auth/login', ['username' => 'sisil', 'password' => 'rahasia123'])
            ->assertOk()->assertJson(['next' => 'setup']);
    }

    public function test_superadmin_tidak_bisa_menonaktifkan_atau_reset_dirinya_sendiri_atau_superadmin_lain(): void
    {
        $bos = $this->akun('bos', 'super_admin');
        $lain = $this->denganDuaFaAktif($this->akun('bos2', 'super_admin'));
        $this->actingAs($bos);

        foreach ([$bos, $lain] as $target) {
            $this->postJson("/super-admin/api/admin/{$target->id}/toggle")->assertStatus(404);
            $this->postJson("/super-admin/api/admin/{$target->id}/reset-2fa")->assertStatus(404);
        }

        $this->assertTrue($bos->refresh()->is_active);
        $this->assertNotNull($lain->refresh()->two_factor_secret);
    }

    public function test_id_tidak_ada_404(): void
    {
        $this->actingAs($this->akun('bos', 'super_admin'));

        $this->postJson('/super-admin/api/admin/9999/toggle')->assertStatus(404);
        $this->postJson('/super-admin/api/admin/9999/reset-2fa')->assertStatus(404);
    }

    public function test_admin_biasa_403_dan_tamu_401_di_semua_endpoint(): void
    {
        $target = $this->akun('sisil');
        $rute = ["/super-admin/api/admin/{$target->id}/toggle", "/super-admin/api/admin/{$target->id}/reset-2fa"];

        foreach ($rute as $url) {
            $this->postJson($url)->assertStatus(401);
        }

        $this->actingAs($this->akun('budi'));
        foreach ($rute as $url) {
            $this->postJson($url)->assertStatus(403);
        }

        $this->assertTrue($target->refresh()->is_active);
    }

    public function test_admin_yang_dinonaktifkan_langsung_kehilangan_akses(): void
    {
        $admin = $this->akun('sisil');
        $super = $this->akun('bos', 'super_admin');

        $this->actingAs($super)->postJson("/super-admin/api/admin/{$admin->id}/toggle")->assertOk();

        $this->actingAs($admin->refresh())->getJson('/admin/api/stok')->assertStatus(401);
    }
}
