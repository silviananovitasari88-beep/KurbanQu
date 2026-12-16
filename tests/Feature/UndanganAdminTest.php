<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\BuatTabelAdmin;
use Tests\TestCase;

class UndanganAdminTest extends TestCase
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

    private function isiAdmin(int $aktif, int $nonaktif = 0): void
    {
        for ($i = 1; $i <= $aktif; $i++) {
            $this->akun("aktif$i");
        }
        for ($i = 1; $i <= $nonaktif; $i++) {
            $this->akun("mati$i", 'admin', false);
        }
    }

    private function undangan(array $ubah = []): string
    {
        $token = Str::random(48);
        DB::table('admin_invitations')->insert($ubah + [
            'token'      => $token,
            'expires_at' => now()->addHours(24),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $token;
    }

    private function mulai(string $token, string $username = 'sisil', string $password = 'rahasia123')
    {
        return $this->postJson("/invite/register/$token/start", [
            'username' => $username, 'password' => $password, 'password_confirmation' => $password,
        ]);
    }

    private function kode(string $secret): string
    {
        return (new Google2FA())->getCurrentOtp($secret);
    }

    // ---------- Superadmin ----------

    public function test_undangan_menghasilkan_tautan_tanpa_email(): void
    {
        $this->actingAs($this->akun('bos', 'super_admin'));

        $res = $this->postJson('/super-admin/api/invite')->assertOk();

        $token = DB::table('admin_invitations')->value('token');
        $this->assertSame(url('/invite/register/' . $token), $res->json('invite_url'));
        $this->assertNull(DB::table('admin_invitations')->value('email'));
        $this->assertDatabaseHas('audit_log', ['aksi' => 'undangan_dibuat', 'aktor' => 'bos']);
    }

    public function test_endpoint_superadmin_ditolak_untuk_tamu_dan_admin_biasa(): void
    {
        $this->postJson('/super-admin/api/invite')->assertStatus(401);
        $this->getJson('/super-admin/api/admins')->assertStatus(401);

        $this->actingAs($this->akun('budi'));
        $this->postJson('/super-admin/api/invite')->assertStatus(403);
        $this->getJson('/super-admin/api/admins')->assertStatus(403);
        $this->deleteJson('/super-admin/api/invite/1')->assertStatus(403);
    }

    public function test_kuota_lima_admin_aktif_menolak_undangan_keenam(): void
    {
        $this->isiAdmin(5);
        $this->actingAs($this->akun('bos', 'super_admin'));

        $this->postJson('/super-admin/api/invite')->assertStatus(422);
        $this->assertSame(0, DB::table('admin_invitations')->count());
    }

    public function test_admin_nonaktif_tidak_dihitung_kuota(): void
    {
        $this->isiAdmin(4, 3);
        $this->actingAs($this->akun('bos', 'super_admin'));

        $this->postJson('/super-admin/api/invite')->assertOk();
    }

    public function test_daftar_admin_dan_undangan_tanpa_otp(): void
    {
        $this->isiAdmin(2, 1);
        $this->undangan();
        $this->undangan(['expires_at' => now()->subHour()]);
        $this->undangan(['used_at' => now()]);
        $this->actingAs($this->akun('bos', 'super_admin'));

        $res = $this->getJson('/super-admin/api/admins')->assertOk();

        $this->assertSame(5, $res->json('max_admin'));
        $this->assertSame(2, $res->json('admin_aktif'));
        $this->assertCount(3, $res->json('admins'));
        $this->assertCount(1, $res->json('undangan'));
        $this->assertStringNotContainsString('otp', strtolower($res->getContent()));
        $this->assertStringNotContainsString('password', strtolower($res->getContent()));
    }

    public function test_batalkan_undangan_dan_tolak_yang_sudah_dipakai(): void
    {
        $this->actingAs($this->akun('bos', 'super_admin'));
        $belum = $this->undangan();
        $sudah = $this->undangan(['used_at' => now()]);

        $idBelum = DB::table('admin_invitations')->where('token', $belum)->value('id');
        $idSudah = DB::table('admin_invitations')->where('token', $sudah)->value('id');

        $this->deleteJson("/super-admin/api/invite/$idBelum")->assertOk();
        $this->assertDatabaseMissing('admin_invitations', ['token' => $belum]);
        $this->assertDatabaseHas('audit_log', ['aksi' => 'undangan_dibatalkan', 'aktor' => 'bos']);

        $this->deleteJson("/super-admin/api/invite/$idSudah")->assertStatus(422);
        $this->assertDatabaseHas('admin_invitations', ['token' => $sudah]);
    }

    public function test_perintah_console_membuat_tautan(): void
    {
        $this->artisan('admin:invite')->expectsOutputToContain('/invite/register/')->assertExitCode(0);

        $this->assertSame(1, DB::table('admin_invitations')->count());
    }

    // ---------- Pendaftaran lewat tautan ----------

    public function test_registrasi_penuh_membuat_akun_dan_login(): void
    {
        $token = $this->undangan();

        $this->get("/invite/register/$token")->assertOk()->assertSee('Daftar sebagai Admin');

        $secret = $this->mulai($token, 'sisil', 'rahasia123')->assertOk()->json('secret');

        $res = $this->postJson("/invite/register/$token/confirm", ['code' => $this->kode($secret)])
            ->assertOk()->assertJson(['redirect' => '/admin/dashboard']);

        $user = User::where('username', 'sisil')->firstOrFail();
        $this->assertSame('admin', $user->role);
        $this->assertTrue($user->is_active);
        $this->assertSame($secret, $user->two_factor_secret);
        $this->assertNotNull($user->two_factor_confirmed_at);
        $this->assertTrue(Hash::check('rahasia123', $user->password));
        $this->assertCount(8, $res->json('recovery_codes'));
        $this->assertCount(8, $user->two_factor_recovery_codes);
        $this->assertNotContains($res->json('recovery_codes')[0], $user->two_factor_recovery_codes);

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull(DB::table('admin_invitations')->where('token', $token)->value('used_at'));
        $this->assertDatabaseHas('audit_log', ['aksi' => 'undangan_dipakai', 'aktor' => 'sisil']);
        $this->assertDatabaseHas('audit_log', ['aksi' => '2fa_aktif', 'aktor' => 'sisil']);
    }

    public function test_password_asli_tidak_disimpan_di_session(): void
    {
        $token = $this->undangan();

        $this->mulai($token, 'sisil', 'rahasia-unik-123')->assertOk();

        $this->assertStringNotContainsString('rahasia-unik-123', json_encode(session()->all()));
    }

    public function test_kode_salah_tidak_membuat_akun(): void
    {
        $token = $this->undangan();
        $this->mulai($token)->assertOk();

        $this->postJson("/invite/register/$token/confirm", ['code' => '000000'])->assertStatus(401);

        $this->assertNull(User::where('username', 'sisil')->first());
        $this->assertNull(DB::table('admin_invitations')->where('token', $token)->value('used_at'));
        $this->assertGuest();
    }

    public function test_tautan_terpakai_dan_kedaluwarsa_ditolak(): void
    {
        $terpakai = $this->undangan(['used_at' => now()]);
        $lewat = $this->undangan(['expires_at' => now()->subMinute()]);

        $this->get("/invite/register/$terpakai")->assertOk()->assertSee('Tautan sudah dipakai');
        $this->get("/invite/register/$lewat")->assertOk()->assertSee('Tautan kedaluwarsa');
        $this->get('/invite/register/tidak-ada')->assertOk()->assertSee('Tautan tidak ditemukan');

        $this->mulai($terpakai)->assertStatus(410);
        $this->mulai($lewat)->assertStatus(410);
        $this->postJson("/invite/register/$lewat/confirm", ['code' => '123456'])->assertStatus(410);
    }

    public function test_konfirmasi_kedua_pada_undangan_yang_sama_tidak_membuat_akun_lagi(): void
    {
        $token = $this->undangan();
        $secret = $this->mulai($token, 'sisil')->json('secret');
        $kode = $this->kode($secret);

        $this->postJson("/invite/register/$token/confirm", ['code' => $kode])->assertOk();
        $this->post('/logout');

        $this->mulai($token, 'orang-lain')->assertStatus(410);
        $this->postJson("/invite/register/$token/confirm", ['code' => $kode])->assertStatus(410);

        $this->assertSame(1, User::where('role', 'admin')->count());
    }

    public function test_kuota_penuh_saat_konfirmasi_menolak(): void
    {
        $this->isiAdmin(4);
        $token = $this->undangan();
        $secret = $this->mulai($token)->assertOk()->json('secret');

        $this->akun('penyelip'); // admin kelima mendaftar lebih dulu

        $this->postJson("/invite/register/$token/confirm", ['code' => $this->kode($secret)])->assertStatus(422);

        $this->assertNull(User::where('username', 'sisil')->first());
        $this->assertNull(DB::table('admin_invitations')->where('token', $token)->value('used_at'));
    }

    public function test_kuota_penuh_menutup_halaman_dan_langkah_awal(): void
    {
        $this->isiAdmin(5);
        $token = $this->undangan();

        $this->get("/invite/register/$token")->assertOk()->assertSee('Kuota admin penuh');
        $this->mulai($token)->assertStatus(422);
    }

    public function test_username_dipakai_dan_password_pendek_ditolak(): void
    {
        $this->akun('sisil');
        $token = $this->undangan();

        $this->mulai($token, 'sisil')->assertStatus(422);
        $this->mulai($token, 'budi', 'pendek')->assertStatus(422);
        $this->mulai($token, 'a b!', 'rahasia123')->assertStatus(422);

        $this->postJson("/invite/register/$token/start", [
            'username' => 'budi', 'password' => 'rahasia123', 'password_confirmation' => 'beda-banget',
        ])->assertStatus(422);
    }

    public function test_konfirmasi_tanpa_langkah_awal_ditolak(): void
    {
        $token = $this->undangan();

        $this->postJson("/invite/register/$token/confirm", ['code' => '123456'])
            ->assertStatus(422)->assertJson(['restart' => true]);
    }

    public function test_sesi_pendaftaran_kedaluwarsa_tiga_puluh_menit(): void
    {
        $token = $this->undangan(['expires_at' => now()->addHours(5)]);
        $secret = $this->mulai($token)->assertOk()->json('secret');

        $this->travel(31)->minutes();
        $this->postJson("/invite/register/$token/confirm", ['code' => $this->kode($secret)])
            ->assertStatus(422)->assertJson(['restart' => true]);
        $this->travelBack();

        $this->assertNull(User::where('username', 'sisil')->first());
    }

    public function test_lima_kode_salah_lalu_429(): void
    {
        $token = $this->undangan();
        $secret = $this->mulai($token)->json('secret');

        for ($i = 0; $i < 5; $i++) {
            $this->postJson("/invite/register/$token/confirm", ['code' => '000000'])->assertStatus(401);
        }
        $this->postJson("/invite/register/$token/confirm", ['code' => $this->kode($secret)])->assertStatus(429);
        $this->assertNull(User::where('username', 'sisil')->first());
    }
}
