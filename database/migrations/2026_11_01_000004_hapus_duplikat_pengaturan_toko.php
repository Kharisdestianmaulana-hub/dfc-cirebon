<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration pemberesan kolom duplikat pengaturan_toko.
 *
 * Nama dan telepon outlet hanya boleh dibaca dari tabel lokasi. Kolom kembar
 * pada pengaturan_toko dibiarkan kosong oleh seluruh jalur penyimpanan, sehingga
 * halaman konsumen mengirim nama outlet kosong dan rawan berbeda isi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengaturan_toko', function (Blueprint $table) {
            $table->dropColumn(['nama_outlet', 'no_hp']);
        });
    }

    public function down(): void
    {
        Schema::table('pengaturan_toko', function (Blueprint $table) {
            $table->string('nama_outlet', 150)->nullable()->after('kode_outlet');
            $table->string('no_hp', 30)->nullable()->after('status');
        });
    }
};
