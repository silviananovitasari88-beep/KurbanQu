<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Undangan sekarang berupa tautan yang dibagikan lewat WhatsApp, tanpa email.
    public function up(): void
    {
        Schema::table('admin_invitations', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('admin_invitations', function (Blueprint $table) {
            $table->string('email')->nullable(false)->change();
        });
    }
};
