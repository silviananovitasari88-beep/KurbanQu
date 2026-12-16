<?php

namespace Tests\Concerns;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Tabel minimal untuk tes admin (sqlite di memori), dipakai ulang oleh tes tahap berikutnya.
trait BuatTabelAdmin
{
    protected function buatTabelAdmin(): void
    {
        config([
            'app.key'        => 'base64:' . base64_encode(random_bytes(32)),
            'cache.default'  => 'array',
            'session.driver' => 'array',
        ]);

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

        Schema::create('admin_invitations', function (Blueprint $t) {
            $t->id();
            $t->string('email')->nullable();
            $t->string('token', 64)->unique();
            $t->unsignedBigInteger('invited_by')->nullable();
            $t->timestamp('expires_at');
            $t->timestamp('used_at')->nullable();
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
    }
}
