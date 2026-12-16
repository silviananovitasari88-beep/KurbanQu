<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Tes membuat dan menghapus tabel sendiri; jangan pernah jalan di database asli.
        if (config('database.default') !== 'sqlite') {
            $this->fail('Tes harus memakai sqlite (lihat phpunit.xml). Jalankan "php artisan config:clear" lalu ulangi.');
        }
    }
}