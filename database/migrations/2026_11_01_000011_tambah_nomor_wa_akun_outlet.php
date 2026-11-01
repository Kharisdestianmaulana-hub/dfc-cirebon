<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tambah nomor WhatsApp khusus pedagang pada akun outlet.
 *
 * Nomor telepon di tabel lokasi dipakai pelanggan untuk bertanya. Nomor ini
 * dipakai sistem untuk mengirim kabar ke pemilik outlet: pesanan masuk,
 * pembayaran lunas, dan rekap harian. Keduanya sering orang yang berbeda,
 * jadi keduanya disimpan terpisah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admin', function (Blueprint $table): void {
            $table->string('nomor_wa', 30)->nullable()->after('password');
        });
    }

    public function down(): void
    {
        Schema::table('admin', function (Blueprint $table): void {
            $table->dropColumn('nomor_wa');
        });
    }
};
