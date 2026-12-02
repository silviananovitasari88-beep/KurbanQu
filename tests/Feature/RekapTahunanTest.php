<?php

namespace Tests\Feature;

use App\Http\Controllers\PeriodeController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RekapTahunanTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('distribusi');
        Schema::dropIfExists('mudhohi');
        Schema::dropIfExists('hewan');
        Schema::dropIfExists('periode_kurban');

        Schema::create('periode_kurban', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('tahun');
            $table->string('hijriah')->nullable();
            $table->boolean('is_aktif')->default(false);
        });
        Schema::create('hewan', function (Blueprint $table) {
            $table->increments('id_hewan');
            $table->string('jenis');
            $table->unsignedBigInteger('periode_id')->nullable();
        });
        Schema::create('mudhohi', function (Blueprint $table) {
            $table->increments('id_mudhohi');
            $table->unsignedInteger('hewan_id_hewan');
        });
        Schema::create('distribusi', function (Blueprint $table) {
            $table->increments('id_stok');
            $table->unsignedBigInteger('periode_id')->nullable();
            $table->string('st_pengambilan')->nullable();
        });
    }

    public function test_rekap_uses_recorded_sapi_participants_and_one_per_kambing_or_domba(): void
    {
        DB::table('periode_kurban')->insert([
            'id' => 1,
            'tahun' => 2024,
            'hijriah' => '1446 H',
            'is_aktif' => true,
        ]);
        DB::table('hewan')->insert([
            ['id_hewan' => 1, 'jenis' => 'Sapi', 'periode_id' => 1],
            ['id_hewan' => 2, 'jenis' => 'Sapi', 'periode_id' => 1],
            ['id_hewan' => 3, 'jenis' => 'Kambing', 'periode_id' => 1],
            ['id_hewan' => 4, 'jenis' => 'Domba', 'periode_id' => 1],
        ]);
        DB::table('mudhohi')->insert([
            ['id_mudhohi' => 1, 'hewan_id_hewan' => 1],
            ['id_mudhohi' => 2, 'hewan_id_hewan' => 1],
            ['id_mudhohi' => 3, 'hewan_id_hewan' => 1],
            ['id_mudhohi' => 4, 'hewan_id_hewan' => 2],
            ['id_mudhohi' => 5, 'hewan_id_hewan' => 2],
            ['id_mudhohi' => 6, 'hewan_id_hewan' => 3],
        ]);

        $payload = app(PeriodeController::class)->rekapTahunan()->getData(true);

        $this->assertSame(7, $payload['data'][0]['mudhohi']);
    }
}
