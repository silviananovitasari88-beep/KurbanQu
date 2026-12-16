<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\BuatTabelAdmin;
use Tests\TestCase;

class AdminCommandsTest extends TestCase
{
    use BuatTabelAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buatTabelAdmin();
    }

    private function adaSuperadminLama(): User
    {
        $u = User::create(['username' => 'superadmin', 'name' => 'Super Admin', 'password' => 'SuperAdmin@2026', 'role' => 'super_admin']);
        $u->forceFill([
            'is_active'               => false,
            'two_factor_secret'       => 'ABCDEFGHIJKLMNOP',
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $u;
    }

    public function test_make_super_membuat_akun_dengan_password_baru(): void
    {
        $this->artisan('admin:make-super', ['username' => 'bos'])
            ->expectsQuestion('Password baru (minimal 8 karakter)', 'rahasia123')
            ->expectsQuestion('Ulangi password', 'rahasia123')
            ->assertExitCode(0);

        $u = User::where('username', 'bos')->first();
        $this->assertSame('super_admin', $u->role);
        $this->assertTrue($u->is_active);
        $this->assertTrue(Hash::check('rahasia123', $u->password));
    }

    public function test_make_super_pada_akun_lama_mengganti_password_dan_mengosongkan_2fa(): void
    {
        $this->adaSuperadminLama();

        $this->artisan('admin:make-super', ['username' => 'superadmin'])
            ->expectsQuestion('Password baru (minimal 8 karakter)', 'rahasia123')
            ->expectsQuestion('Ulangi password', 'rahasia123')
            ->assertExitCode(0);

        $u = User::where('username', 'superadmin')->first();
        $this->assertTrue(Hash::check('rahasia123', $u->password));
        $this->assertFalse(Hash::check('SuperAdmin@2026', $u->password));
        $this->assertTrue($u->is_active);
        $this->assertNull($u->two_factor_secret);
        $this->assertNull($u->two_factor_confirmed_at);
    }

    public function test_make_super_menolak_password_pendek(): void
    {
        $this->artisan('admin:make-super', ['username' => 'bos'])
            ->expectsQuestion('Password baru (minimal 8 karakter)', 'pendek')
            ->expectsOutputToContain('minimal 8')
            ->assertExitCode(1);

        $this->assertNull(User::where('username', 'bos')->first());
    }

    public function test_make_super_menolak_konfirmasi_yang_beda(): void
    {
        $this->artisan('admin:make-super', ['username' => 'bos'])
            ->expectsQuestion('Password baru (minimal 8 karakter)', 'rahasia123')
            ->expectsQuestion('Ulangi password', 'rahasia124')
            ->expectsOutputToContain('tidak sama')
            ->assertExitCode(1);

        $this->assertNull(User::where('username', 'bos')->first());
    }

    public function test_make_super_menolak_superadmin_kedua(): void
    {
        $this->adaSuperadminLama();

        $this->artisan('admin:make-super', ['username' => 'lain'])
            ->expectsOutputToContain("Sudah ada superadmin 'superadmin'")
            ->assertExitCode(1);

        $this->assertNull(User::where('username', 'lain')->first());
    }

    public function test_reset_2fa_mengosongkan_secret_dan_kode_cadangan(): void
    {
        $u = User::create(['username' => 'budi', 'name' => 'Budi', 'password' => 'rahasia123']);
        $u->forceFill([
            'two_factor_secret'         => 'ABCDEFGHIJKLMNOP',
            'two_factor_confirmed_at'   => now(),
            'two_factor_recovery_codes' => ['hash1', 'hash2'],
            'two_factor_last_ts'        => 123,
        ])->save();

        $this->artisan('admin:reset-2fa', ['username' => 'budi'])->assertExitCode(0);

        $u = $u->fresh();
        $this->assertNull($u->two_factor_secret);
        $this->assertNull($u->two_factor_confirmed_at);
        $this->assertNull($u->two_factor_recovery_codes);
        $this->assertNull($u->two_factor_last_ts);
        $this->assertSame('2fa_reset', DB::table('audit_log')->value('aksi'));
    }

    public function test_reset_2fa_username_tidak_ada_gagal(): void
    {
        $this->artisan('admin:reset-2fa', ['username' => 'hantu'])
            ->expectsOutputToContain('tidak ditemukan')
            ->assertExitCode(1);
    }
}
