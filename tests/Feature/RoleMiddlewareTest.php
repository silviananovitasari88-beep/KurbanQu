<?php

namespace Tests\Feature;

use App\Http\Middleware\RoleMiddleware;
use Illuminate\Http\Request;
use Tests\Concerns\BuatTabelKurban;
use Tests\TestCase;

// Penjagaan role: tamu, admin biasa, dan permintaan non-JSON
class RoleMiddlewareTest extends TestCase
{
    use BuatTabelKurban;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanKurban();
    }

    private function jalankan(Request $request)
    {
        return (new RoleMiddleware())->handle($request, fn () => response('lolos'), 'super_admin');
    }

    public function test_tamu_diarahkan_ke_login_atau_401_untuk_json(): void
    {
        $biasa = $this->jalankan(Request::create('/x'));
        $json = $this->jalankan(Request::create('/x', 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json']));

        $this->assertSame(302, $biasa->getStatusCode());
        $this->assertSame(401, $json->getStatusCode());
    }

    public function test_admin_biasa_non_json_mendapat_403(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get('/super-admin/api/admins')->assertStatus(403);
    }
}
