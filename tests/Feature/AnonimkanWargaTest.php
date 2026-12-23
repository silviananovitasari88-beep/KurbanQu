<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuatTabelKurban;
use Tests\TestCase;

// Perintah warga:anonimkan (hapus data pribadi warga)
class AnonimkanWargaTest extends TestCase
{
    use BuatTabelKurban;

    private const KK = '3201010101010001';

    private int $pid;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanKurban();
        $this->pid = $this->periode();
        $this->penerima(self::KK, 7, 'Budi Santoso', $this->pid);
    }

    public function test_simulasi_tanpa_yes_tidak_mengubah_data(): void
    {
        $this->artisan('warga:anonimkan')
            ->expectsOutputToContain('Simulasi saja')
            ->assertExitCode(0);

        $this->assertDatabaseHas('warga', ['no_kk' => self::KK, 'nama_kk' => 'Budi Santoso']);
    }

    public function test_production_ditolak_tanpa_izin_khusus(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('warga:anonimkan', ['--yes' => true])
            ->expectsOutputToContain('Ditolak')
            ->assertExitCode(1);

        $this->assertDatabaseHas('warga', ['nama_kk' => 'Budi Santoso']);
    }

    public function test_konfirmasi_salah_membatalkan(): void
    {
        $this->artisan('warga:anonimkan', ['--yes' => true])
            ->expectsQuestion('Ketik ANONIMKAN untuk melanjutkan', 'ya')
            ->assertExitCode(1);

        $this->assertDatabaseHas('warga', ['nama_kk' => 'Budi Santoso', 'alamat' => 'RT 01']);
    }

    public function test_anonimkan_mengganti_nama_alamat_telepon_tapi_kk_tetap(): void
    {
        $this->artisan('warga:anonimkan', ['--yes' => true])
            ->expectsQuestion('Ketik ANONIMKAN untuk melanjutkan', 'ANONIMKAN')
            ->assertExitCode(0);

        $this->assertDatabaseHas('warga', [
            'no_kk' => self::KK, 'nama_kk' => 'Warga 7', 'alamat' => 'Dirahasiakan', 'no_telp' => '-',
        ]);
    }

    public function test_opsi_nkk_mengganti_no_kk_di_warga_dan_distribusi(): void
    {
        $this->artisan('warga:anonimkan', ['--yes' => true, '--nkk' => true])
            ->expectsQuestion('Ketik ANONIMKAN untuk melanjutkan', 'ANONIMKAN')
            ->assertExitCode(0);

        $baru = '9' . str_pad('7', 15, '0', STR_PAD_LEFT);
        $this->assertDatabaseMissing('warga', ['no_kk' => self::KK]);
        $this->assertDatabaseHas('warga', ['no_kk' => $baru, 'nama_kk' => 'Warga 7']);
        $this->assertDatabaseHas('distribusi', ['warga_no_kk' => $baru]);
        $this->assertDatabaseMissing('distribusi', ['warga_no_kk' => self::KK]);
    }
}
