<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\Audit;
use App\Services\TwoFactor;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    private TwoFactor $tf;
    private User $user;
    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.key' => 'base64:' . base64_encode(random_bytes(32))]);

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('username')->unique();
            $t->string('name')->nullable();
            $t->string('email')->nullable();
            $t->string('password');
            $t->string('role')->default('admin');
            $t->boolean('is_active')->default(true);
            $t->text('two_factor_secret')->nullable();
            $t->timestamp('two_factor_confirmed_at')->nullable();
            $t->text('two_factor_recovery_codes')->nullable();
            $t->unsignedInteger('two_factor_last_ts')->nullable();
            $t->rememberToken();
            $t->timestamps();
        });
        Schema::create('audit_log', function (Blueprint $t) {
            $t->id();
            $t->string('aktor', 100);
            $t->string('aksi', 60);
            $t->string('tabel', 60)->nullable();
            $t->string('data_id', 100)->nullable();
            $t->unsignedBigInteger('periode_id')->nullable();
            $t->json('lama')->nullable();
            $t->json('baru')->nullable();
            $t->string('alasan', 255)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });

        $this->tf = new TwoFactor();
        $this->secret = $this->tf->generateSecret();
        $this->user = User::create(['name' => 'Budi', 'username' => 'budi', 'password' => 'rahasia123']);
        $this->user->forceFill([
            'two_factor_secret'       => $this->secret,
            'two_factor_confirmed_at' => now(),
        ])->save();
    }

    private function kodeSekarang(): string
    {
        return (new Google2FA())->getCurrentOtp($this->secret);
    }

    public function test_kode_benar_diterima_dan_salah_ditolak(): void
    {
        $kode = $this->kodeSekarang();
        $salah = $kode === '123456' ? '654321' : '123456';

        $this->assertFalse($this->tf->verify($this->user, $salah));
        $this->assertTrue($this->tf->verify($this->user, $kode));
    }

    public function test_kode_yang_sama_tidak_bisa_dipakai_dua_kali(): void
    {
        $kode = $this->kodeSekarang();
        $basi = User::find($this->user->id); // salinan lama, last_ts masih kosong

        $this->assertTrue($this->tf->verify($this->user, $kode));
        $this->assertFalse($this->tf->verify($this->user->fresh(), $kode));
        $this->assertFalse($this->tf->verify($basi, $kode));
    }

    public function test_kode_cadangan_sekali_pakai_dan_dinormalisasi(): void
    {
        $set = $this->tf->newRecoveryCodes();
        $this->user->forceFill(['two_factor_recovery_codes' => $set['hashed']])->save();
        $this->assertCount(8, $set['plain']);

        $versiRibet = strtoupper(str_replace('-', ' ', $set['plain'][0]));

        $this->assertTrue($this->tf->useRecoveryCode($this->user, $versiRibet));
        $this->assertFalse($this->tf->useRecoveryCode($this->user->fresh(), $set['plain'][0]));
        $this->assertCount(7, $this->user->fresh()->two_factor_recovery_codes);
        $this->assertTrue($this->tf->useRecoveryCode($this->user->fresh(), $set['plain'][1]));
    }

    public function test_secret_disimpan_terenkripsi(): void
    {
        $mentah = DB::table('users')->where('id', $this->user->id)->value('two_factor_secret');

        $this->assertNotSame($this->secret, $mentah);
        $this->assertSame($this->secret, $this->user->fresh()->two_factor_secret);
    }

    public function test_qr_svg_dihasilkan(): void
    {
        $svg = $this->tf->qrSvg('budi', $this->secret);

        $this->assertStringContainsString('<svg', $svg);
    }

    public function test_audit_mencatat_baris(): void
    {
        Audit::catat('login_gagal', 'budi', '7', ['ip' => '127.0.0.1']);

        $baris = DB::table('audit_log')->first();
        $this->assertSame('login_gagal', $baris->aksi);
        $this->assertSame('budi', $baris->aktor);
        $this->assertSame('users', $baris->tabel);
        $this->assertSame('{"ip":"127.0.0.1"}', $baris->baru);
    }
}