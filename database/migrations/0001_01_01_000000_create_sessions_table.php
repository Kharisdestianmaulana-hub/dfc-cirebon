<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration tabel sesi.
 *
 * Aplikasi ini tidak memakai tabel users bawaan Laravel. Setiap peran punya
 * tabel akun sendiri (akun_owner, admin, admin_gudang, akun_mitra), jadi hanya
 * penyimpanan sesi yang masih dibutuhkan dari kerangka bawaan.
 *
 * Pengecekan hasTable diperlukan karena basis data ini diwarisi dari proyek
 * native: tabel sessions sudah lebih dulu terbentuk lewat migration lama yang
 * menggabung users, token sandi, dan sesi dalam satu berkas.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sessions')) {
            return;
        }

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->text('user_id')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->text('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
    }
};
