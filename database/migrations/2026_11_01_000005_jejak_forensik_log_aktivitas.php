<?php

use App\Support\JejakIntegritas;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration jejak forensik log aktivitas.
 *
 * Pada sistem native, log hanya berisi waktu, pelaku, aksi, dan detail. Siapa
 * pun yang memiliki akses basis data dapat mengubah isi detail tanpa bekas.
 * Migration ini menambahkan keterangan teknis pelaku (peran, alamat IP, agents)
 * lalu merantai seluruh baris memakai SHA-256: sidik setiap baris dihitung dari
 * isinya ditambah sidik baris sebelumnya.
 *
 * Kolom peran dibiarkan kosong untuk baris warisan karena peran pelaku tidak
 * dapat dipastikan lagi dari datanya. Baris baru selalu terisi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('log_aktivitas', function (Blueprint $table) {
            $table->string('peran', 20)->nullable()->after('pelaku');
            $table->string('alamat_ip', 45)->nullable()->after('peran');
            $table->string('pengguna_agent', 255)->nullable()->after('alamat_ip');
            $table->char('tautan_sebelumnya', JejakIntegritas::PANJANG_SIDIK)->nullable()->after('detail');
            $table->char('sidik_jari', JejakIntegritas::PANJANG_SIDIK)->nullable()->after('tautan_sebelumnya');
        });

        JejakIntegritas::rangkai();
    }

    public function down(): void
    {
        Schema::table('log_aktivitas', function (Blueprint $table) {
            $table->dropColumn(['peran', 'alamat_ip', 'pengguna_agent', 'tautan_sebelumnya', 'sidik_jari']);
        });
    }
};
