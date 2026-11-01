<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Buat tabel pembayaran terpisah dari tabel pesanan.
 *
 * Pada sistem native, metode bayar hanya berupa teks pada kolom pesanan dan
 * tidak pernah ada bukti bahwa uang benar-benar masuk. Pemisahan ini membuat
 * setiap rekaman pembayaran punya jejak sendiri: siapa yang memverifikasi,
 * kapan, lewat kanal apa, dan muatan mentah dari gerbang pembayaran.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transaksi_pembayaran', function (Blueprint $table): void {
            $table->id();
            $table->string('order_id', 50)->index();
            $table->string('kanal', 20)->default('manual');
            $table->string('metode', 20)->default('Cash');
            $table->string('status', 20)->default('Menunggu');
            $table->decimal('jumlah', 15, 2)->default(0);
            $table->string('referensi', 100)->nullable();
            $table->text('muatan')->nullable();
            $table->timestamp('waktu_diklaim')->nullable();
            $table->timestamp('waktu_verifikasi')->nullable();
            $table->string('verifikasi_oleh', 60)->nullable();
            $table->timestamps();

            $table->foreign('order_id')
                ->references('order_id')
                ->on('transaksi_pesanan')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transaksi_pembayaran');
    }
};
