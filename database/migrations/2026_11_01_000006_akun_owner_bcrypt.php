<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration akun owner.
 *
 * Sistem native membandingkan password owner sebagai teks biasa yang ditulis
 * di dalam kode, dan kredensial itu ikut tersebar ke berkas konfigurasi.
 * Owner dipindahkan ke tabel tersendiri sehingga kata sandinya dapat disimpan
 * sebagai hash bcrypt dan mengikuti aturan sandi yang sama dengan peran lain.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('akun_owner', function (Blueprint $table) {
            $table->id();
            $table->string('username', 60)->unique();
            $table->string('password');
            $table->string('nama_pemilik', 100);
            // Jejak masuk terakhir untuk pemeriksaan aktivitas mencurigakan.
            $table->timestamp('waktu_masuk_terakhir')->nullable();
            $table->string('ip_masuk_terakhir', 45)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('akun_owner');
    }
};
