<?php

namespace Tests\Concerns;

use App\Http\Controllers\AdminController;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Tabel kurban (sqlite di memori) + bantuan membuat akun, periode, dan penerima.
trait BuatTabelKurban
{
    use BuatTabelAdmin;

    private int $urutAkun = 0;

    protected function siapkanKurban(): void
    {
        $this->buatTabelAdmin();

        Schema::create('periode_kurban', function (Blueprint $t) {
            $t->id();
            $t->unsignedSmallInteger('tahun')->unique();
            $t->string('hijriah')->nullable();
            $t->boolean('is_aktif')->default(false);
            $t->timestamps();
        });
        Schema::create('hewan', function (Blueprint $t) {
            $t->increments('id_hewan');
            $t->string('jenis');
            $t->string('sehat')->nullable();
            $t->string('cacat')->nullable();
            $t->string('umur')->nullable();
            $t->string('berat')->nullable();
            $t->boolean('st_syariat')->default(true);
            $t->unsignedBigInteger('admin_id_admin')->nullable();
            $t->unsignedBigInteger('periode_id')->nullable();
        });
        Schema::create('mudhohi', function (Blueprint $t) {
            $t->increments('id_mudhohi');
            $t->string('nama_mudhohi')->nullable();
            $t->string('nama_ayah')->nullable();
            $t->string('alamat')->nullable();
            $t->string('notelp_mudhohi')->nullable();
            $t->string('req_bagian')->nullable();
            $t->unsignedBigInteger('admin_id_admin')->nullable();
            $t->unsignedInteger('hewan_id_hewan');
        });
        Schema::create('warga', function (Blueprint $t) {
            $t->string('no_kk', 20)->primary();
            $t->string('nama_kk')->nullable();
            $t->string('alamat')->nullable();
            $t->string('no_telp')->nullable();
            $t->integer('id_penerima')->nullable()->unique();
            $t->integer('QR_id_qr')->nullable();
            $t->timestamp('last_login_at')->nullable();
            $t->boolean('is_online')->default(false);
            $t->timestamps();
        });
        Schema::create('qr', function (Blueprint $t) {
            $t->increments('id_qr');
            $t->integer('no_antrian')->nullable();
            $t->integer('dur_sesi')->nullable();
            $t->string('loc_pengambilan')->nullable();
            $t->timestamp('jam_pengambilan')->nullable();
        });
        Schema::create('distribusi', function (Blueprint $t) {
            $t->increments('id_stok');
            $t->string('warga_no_kk', 20);
            $t->integer('QR_id_qr')->nullable();
            $t->string('dowload_qr')->nullable();
            $t->string('st_pengambilan')->nullable();
            $t->string('mtd_pengambilan')->nullable();
            $t->string('login')->nullable();
            $t->string('status_login')->nullable();
            $t->unsignedBigInteger('periode_id')->nullable();
            $t->timestamp('updated_at')->nullable();
        });
        Schema::create('tracking_steps', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('urutan');
            $t->string('label')->nullable();
            $t->string('status')->default('pending');
            $t->string('time')->nullable();
        });

        // tabel stok dibuat controller sendiri; penanda "sudah siap" di-reset agar tiap tes mulai bersih
        (new \ReflectionProperty(AdminController::class, 'stokSiap'))->setValue(null, false);
    }

    protected function admin(string $role = 'admin'): User
    {
        $n = ++$this->urutAkun;

        return User::create([
            'username'  => "akun$n",
            'name'      => "Akun $n",
            'password'  => 'rahasia123',
            'role'      => $role,
            'is_active' => true,
        ]);
    }

    protected function superAdmin(): User
    {
        return $this->admin('super_admin');
    }

    protected function periode(int $tahun = 2026, bool $aktif = true): int
    {
        return DB::table('periode_kurban')->insertGetId([
            'tahun'    => $tahun,
            'hijriah'  => null,
            'is_aktif' => $aktif,
        ]);
    }

    // warga + satu baris distribusi; mengembalikan id_stok
    protected function penerima(
        string $kk, int $idPenerima, string $nama, int $periodeId,
        string $status = 'pending', ?int $qrId = null
    ): int {
        DB::table('warga')->insert([
            'no_kk'       => $kk,
            'nama_kk'     => $nama,
            'alamat'      => 'RT 01',
            'no_telp'     => '0812000',
            'id_penerima' => $idPenerima,
            'QR_id_qr'    => $qrId,
        ]);

        return DB::table('distribusi')->insertGetId([
            'warga_no_kk'     => $kk,
            'QR_id_qr'        => $qrId,
            'st_pengambilan'  => $status,
            'mtd_pengambilan' => null,
            'login'           => 'belum_login',
            'status_login'    => 'Belum Login',
            'periode_id'      => $periodeId,
        ], 'id_stok');
    }

    protected function stokMasuk(int $jumlah): void
    {
        $this->actingAs($this->admin())
            ->postJson('/admin/api/stok/tambah', ['jumlah' => $jumlah])
            ->assertOk();
    }

    protected function alasan(string $teks = 'uji coba'): array
    {
        return ['X-Alasan' => $teks];
    }
}
