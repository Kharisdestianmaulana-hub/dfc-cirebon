<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration perapian kolom warisan basis data native.
 *
 * Tabel admin ikut membawa nama outlet, kode outlet, dan nomor WhatsApp. Tiga
 * kolom itu selalu berisi kosong kecuali satu baris, dan isinya adalah salinan
 * data yang sudah dimiliki tabel lokasi. Akun boleh menyimpan kredensial,
 * tetapi tidak boleh menduplikasi identitas tempat usaha.
 *
 * Kolom pemilik_menu pada tabel menu diisi nama orang dengan huruf besar kecil
 * yang tidak seragam. Kolom ini dipakai sebagai kode pemilik, yaitu 'pusat'
 * atau username mitra, sehingga nilainya dinormalkan mengikuti pola kode lain.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admin', function (Blueprint $table) {
            $table->dropColumn(['nama_outlet', 'kode_outlet', 'nomor_wa']);
        });

        DB::table('menu')->whereNull('pemilik_menu')->update(['pemilik_menu' => 'pusat']);
        DB::statement('UPDATE menu SET pemilik_menu = LOWER(pemilik_menu)');
    }

    public function down(): void
    {
        Schema::table('admin', function (Blueprint $table) {
            $table->string('nama_outlet', 100)->nullable()->after('password');
            $table->string('kode_outlet', 50)->nullable()->after('nama_outlet');
            $table->string('nomor_wa', 20)->nullable()->after('kode_outlet');
        });
    }
};
