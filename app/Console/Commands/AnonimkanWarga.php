<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Hapus data pribadi warga secara permanen (tidak bisa dibatalkan).
class AnonimkanWarga extends Command
{
    protected $signature = 'warga:anonimkan
        {--yes : Jalankan sungguhan (tanpa ini hanya simulasi)}
        {--nkk : Ganti juga No KK dengan kode acak}
        {--izinkan-produksi : Wajib bila APP_ENV=production}';

    protected $description = 'Anonimkan nama, alamat, telepon (dan opsional No KK) semua warga';

    public function handle(): int
    {
        $total = DB::table('warga')->count();
        $this->info("Warga yang akan diubah: {$total}");
        $this->line($this->option('nkk')
            ? 'Mode: nama, alamat, telepon, DAN No KK.'
            : 'Mode: nama, alamat, telepon (No KK tetap).');

        if (!$this->option('yes')) {
            $this->warn('Simulasi saja, tidak ada yang diubah. Tambahkan --yes untuk menjalankan.');
            return self::SUCCESS;
        }

        if (app()->environment('production') && !$this->option('izinkan-produksi')) {
            $this->error('Ditolak: lingkungan production. Tambahkan --izinkan-produksi bila yakin.');
            return self::FAILURE;
        }

        $this->warn('Data asli akan HILANG PERMANEN. Pastikan sudah backup database.');
        if ($this->ask('Ketik ANONIMKAN untuk melanjutkan') !== 'ANONIMKAN') {
            $this->error('Dibatalkan.');
            return self::FAILURE;
        }

        $gantiKk = (bool) $this->option('nkk');
        $ada = fn (string $kolom) => Schema::hasColumn('warga', $kolom);

        $jalan = function () use ($gantiKk, $ada) {
            if ($gantiKk) {
                Schema::disableForeignKeyConstraints();
            }
            DB::table('warga')->orderBy('no_kk')->chunk(200, function ($rows) use ($gantiKk, $ada) {
                foreach ($rows as $w) {
                    $id = $w->id_penerima ?? substr(md5($w->no_kk), 0, 8);
                    $set = ['nama_kk' => "Warga {$id}"];
                    if ($ada('alamat')) $set['alamat'] = 'Dirahasiakan';
                    if ($ada('no_telp')) $set['no_telp'] = '-';
                    if ($gantiKk) {
                        $baru = '9' . str_pad((string) $id, 15, '0', STR_PAD_LEFT);
                        $set['no_kk'] = $baru;
                        DB::table('distribusi')->where('warga_no_kk', $w->no_kk)->update(['warga_no_kk' => $baru]);
                    }
                    DB::table('warga')->where('no_kk', $w->no_kk)->update($set);
                }
            });
            if ($gantiKk) {
                Schema::enableForeignKeyConstraints();
            }
        };

        try {
            DB::transaction($jalan);
        } catch (\Throwable $e) {
            Schema::enableForeignKeyConstraints();
            $this->error('Gagal, dibatalkan: ' . $e->getMessage());
            return self::FAILURE;
        }

        $this->info('Selesai. Hapus juga data browser (localStorage) di semua perangkat.');
        return self::SUCCESS;
    }
}
