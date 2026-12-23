<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tambah kolom penyimpanan Snap Token dan tautan redirect Midtrans.
 *
 * Dengan menyimpan keduanya pada baris transaksi_pembayaran, konsumen yang
 * menutup jendela pembayaran dapat membuka ulang halaman bayar yang sama
 * tanpa membuat transaksi ganda di sisi Midtrans.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transaksi_pembayaran', function (Blueprint $table): void {
            $table->string('snap_token', 255)->nullable()->after('referensi');
            $table->text('snap_redirect_url')->nullable()->after('snap_token');
        });
    }

    public function down(): void
    {
        Schema::table('transaksi_pembayaran', function (Blueprint $table): void {
            $table->dropColumn(['snap_token', 'snap_redirect_url']);
        });
    }
};
