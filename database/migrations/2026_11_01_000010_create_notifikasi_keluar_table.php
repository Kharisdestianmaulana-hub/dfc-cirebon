<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Simpan setiap pemberitahuan yang akan atau sudah dikirim ke pedagang.
 *
 * Tabel ini membuat alur notifikasi bisa dibuktikan walaupun gateway WhatsApp
 * belum dipasang: setiap peristiwa menulis barisnya sendiri lengkap dengan
 * kanal, tujuan, dan isi pesan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifikasi_keluar', function (Blueprint $table): void {
            $table->id();
            $table->string('kanal', 20)->default('whatsapp');
            $table->string('kode_outlet', 50)->nullable();
            $table->string('tujuan', 60);
            $table->string('judul', 120);
            $table->text('isi');
            $table->string('status', 20)->default('Perlu Tautan');
            $table->string('tautan', 600)->nullable();
            $table->string('pesanan', 50)->nullable();
            $table->timestamp('waktu_kirim')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifikasi_keluar');
    }
};
