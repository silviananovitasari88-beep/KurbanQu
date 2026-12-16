<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\TwoFactor;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\BuatTabelAdmin;
use Tests\TestCase;

class LoginDuaLangkahTest extends TestCase
{
    use BuatTabelAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buatTabelAdmin();
    }

    // Akun dengan 2FA aktif. Mengembalikan [user, secret].
    private function akun2fa(string $username = 'sisil', array $kodeCadangan = []): array
    {
        $secret = (new Google2FA())->generateSecretKey(32);

        $user = new User(['username' => $username, 'name' => $username, 'password' => 'rahasia123', 'role' => 'admin', 'is_active' => true]);
        $user->forceFill([
            'two_factor_secret'         => $secret,
            'two_factor_confirmed_at'   => now(),
            'two_factor_recovery_codes' => $kodeCadangan,
        ])->save();

        return [$user, $secret];
    }

    private function kode(string $secret): string
    {
        return (new Google2FA())->getCurrentOtp($secret);
    }

    private function loginPassword(string $username = 'sisil', string $password = 'rahasia123')
    {
        return $this->postJson('/auth/login', ['username' => $username, 'password' => $password]);
    }

    public function test_login_benar_lalu_kode_benar_masuk(): void
    {
        [$user, $secret] = $this->akun2fa();

        $this->loginPassword()->assertOk()->assertJson(['next' => 'code']);
        $this->assertGuest();

        $this->postJson('/auth/2fa', ['code' => $this->kode($secret)])
            ->assertOk()->assertJson(['redirect' => '/admin/dashboard']);

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('audit_log', ['aksi' => 'login_berhasil', 'aktor' => 'sisil']);
    }

    public function test_token_csrf_halaman_tetap_berlaku_setelah_password_benar(): void
    {
        $this->akun2fa();

        $this->withSession(['_token' => 'token-halaman'])
            ->postJson('/auth/login', ['username' => 'sisil', 'password' => 'rahasia123'])
            ->assertOk()
            ->assertSessionHas('_token', 'token-halaman');
    }

    public function test_password_salah_dan_akun_nonaktif_pesannya_sama(): void
    {
        [$user] = $this->akun2fa();
        $this->akun2fa('lama')[0]->forceFill(['is_active' => false])->save();

        $salah = $this->loginPassword('sisil', 'salah-banget');
        $nonaktif = $this->loginPassword('lama');
        $tidakAda = $this->loginPassword('hantu');

        $salah->assertStatus(401);
        $this->assertSame($salah->json('message'), $nonaktif->json('message'));
        $this->assertSame($salah->json('message'), $tidakAda->json('message'));
        $this->assertDatabaseHas('audit_log', ['aksi' => 'login_gagal', 'aktor' => 'sisil']);
    }

    public function test_kode_salah_dicatat_2fa_gagal(): void
    {
        $this->akun2fa();
        $this->loginPassword()->assertOk();

        $this->postJson('/auth/2fa', ['code' => '000000'])->assertStatus(401);

        $this->assertGuest();
        $this->assertDatabaseHas('audit_log', ['aksi' => '2fa_gagal', 'aktor' => 'sisil']);
    }

    public function test_kode_yang_sama_ditolak_kedua_kalinya(): void
    {
        [, $secret] = $this->akun2fa();
        $kode = $this->kode($secret);

        $this->loginPassword()->assertOk();
        $this->postJson('/auth/2fa', ['code' => $kode])->assertOk();
        $this->post('/logout');

        $this->loginPassword()->assertOk();
        $this->postJson('/auth/2fa', ['code' => $kode])->assertStatus(401);
        $this->assertGuest();
    }

    public function test_kode_cadangan_bisa_dipakai_sekali(): void
    {
        $rc = app(TwoFactor::class)->newRecoveryCodes();
        [$user] = $this->akun2fa('sisil', $rc['hashed']);

        $this->loginPassword()->assertOk();
        $this->postJson('/auth/2fa', ['code' => strtoupper($rc['plain'][0])])->assertOk();
        $this->assertAuthenticatedAs($user);
        $this->post('/logout');

        $this->loginPassword()->assertOk();
        $this->postJson('/auth/2fa', ['code' => $rc['plain'][0]])->assertStatus(401);
        $this->assertGuest();
    }

    public function test_pending_2fa_kedaluwarsa_lima_menit_ditolak(): void
    {
        [, $secret] = $this->akun2fa();
        $this->loginPassword()->assertOk();

        $this->travel(6)->minutes();
        $this->postJson('/auth/2fa', ['code' => $this->kode($secret)])
            ->assertStatus(401)->assertJson(['restart' => true]);
        $this->travelBack();

        $this->assertGuest();
    }

    public function test_langkah_kode_tanpa_lolos_password_ditolak(): void
    {
        [, $secret] = $this->akun2fa();

        $this->postJson('/auth/2fa', ['code' => $this->kode($secret)])
            ->assertStatus(401)->assertJson(['restart' => true]);
        $this->assertGuest();
    }

    public function test_akun_dinonaktifkan_di_antara_password_dan_kode_ditolak(): void
    {
        [$user, $secret] = $this->akun2fa();
        $this->loginPassword()->assertOk();

        $user->forceFill(['is_active' => false])->save();

        $this->postJson('/auth/2fa', ['code' => $this->kode($secret)])->assertStatus(401);
        $this->assertGuest();
    }

    public function test_lima_password_salah_lalu_429(): void
    {
        $this->akun2fa();

        for ($i = 0; $i < 5; $i++) {
            $this->loginPassword('sisil', 'salah')->assertStatus(401);
        }
        $this->loginPassword()->assertStatus(429);
    }

    public function test_lima_kode_salah_lalu_429_walau_kode_benar(): void
    {
        [, $secret] = $this->akun2fa();
        $this->loginPassword()->assertOk();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/auth/2fa', ['code' => '000000'])->assertStatus(401);
        }
        $this->postJson('/auth/2fa', ['code' => $this->kode($secret)])->assertStatus(429);
        $this->assertGuest();
    }

    public function test_akun_tanpa_2fa_diarahkan_setup_lalu_masuk_dan_dapat_8_kode_cadangan(): void
    {
        $user = User::create(['username' => 'baru', 'name' => 'baru', 'password' => 'rahasia123', 'role' => 'admin', 'is_active' => true]);

        $this->loginPassword('baru')->assertOk()->assertJson(['next' => 'setup']);

        $qr = $this->getJson('/auth/2fa/setup')->assertOk();
        $this->assertStringContainsString('<svg', $qr->json('qr_svg'));
        $secret = $qr->json('secret');

        // Muat ulang halaman tidak mengganti QR.
        $this->assertSame($secret, $this->getJson('/auth/2fa/setup')->json('secret'));

        $res = $this->postJson('/auth/2fa/setup', ['code' => $this->kode($secret)])
            ->assertOk()->assertJson(['redirect' => '/admin/dashboard']);

        $this->assertCount(8, $res->json('recovery_codes'));
        $this->assertAuthenticatedAs($user);

        $user->refresh();
        $this->assertSame($secret, $user->two_factor_secret);
        $this->assertNotNull($user->two_factor_confirmed_at);
        $this->assertCount(8, $user->two_factor_recovery_codes);
        $this->assertNotContains($res->json('recovery_codes')[0], $user->two_factor_recovery_codes);
        $this->assertDatabaseHas('audit_log', ['aksi' => '2fa_aktif', 'aktor' => 'baru']);
    }

    public function test_kode_setup_salah_tidak_menyimpan_apa_apa(): void
    {
        $user = User::create(['username' => 'baru', 'name' => 'baru', 'password' => 'rahasia123', 'role' => 'admin', 'is_active' => true]);

        $this->loginPassword('baru')->assertOk();
        $this->getJson('/auth/2fa/setup')->assertOk();
        $this->postJson('/auth/2fa/setup', ['code' => '000000'])->assertStatus(401);

        $this->assertGuest();
        $this->assertNull($user->refresh()->two_factor_secret);
        $this->assertNull($user->two_factor_confirmed_at);
    }

    public function test_setup_ditolak_untuk_akun_yang_sudah_punya_2fa(): void
    {
        $this->akun2fa();
        $this->loginPassword()->assertOk();

        $this->getJson('/auth/2fa/setup')->assertStatus(401);
        $this->postJson('/auth/2fa/setup', ['code' => '123456'])->assertStatus(401);
    }

    public function test_setup_tanpa_lolos_password_ditolak(): void
    {
        $this->getJson('/auth/2fa/setup')->assertStatus(401)->assertJson(['restart' => true]);
    }
}