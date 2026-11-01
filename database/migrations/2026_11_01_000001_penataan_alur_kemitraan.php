<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration penataan alur kemitraan.
 *
 * Kolom status pada tabel pengajuan_mitra diwarisi mentah dari data native,
 * isinya tercampur bahasa Inggris dan Indonesia serta tidak pernah dibaca kode.
 * Migration ini menyeragamkan nilainya, lalu mengunci kolom menjadi ENUM agar
 * status di luar tiga nilai sah ditolak langsung oleh database.
 *
 * Kolom proses_oleh sengaja tidak diberi foreign key. Pengisinya adalah akun
 * owner yang tidak terdaftar di tabel mana pun, dan jejak siapa yang memutus-
 * kan harus tetap terbaca meski akun terkait dihapus.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('pengajuan_mitra')->whereIn('status', ['Approved', 'Disetujui', 'approved'])
            ->update(['status' => 'Disetujui']);

        DB::table('pengajuan_mitra')->whereIn('status', ['Rejected', 'Ditolak', 'rejected'])
            ->update(['status' => 'Ditolak']);

        DB::table('pengajuan_mitra')
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', ''))
            ->update(['status' => 'Pending']);

        Schema::table('pengajuan_mitra', function (Blueprint $table) {
            $table->enum('status', ['Pending', 'Disetujui', 'Ditolak'])
                ->default('Pending')
                ->change();
            $table->timestamp('waktu_diproses')->nullable()->after('status');
            $table->string('proses_oleh', 100)->nullable()->after('waktu_diproses');
            $table->string('alasan_tolak', 255)->nullable()->after('proses_oleh');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::table('pengajuan_mitra', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropColumn(['waktu_diproses', 'proses_oleh', 'alasan_tolak']);
            $table->string('status', 30)->default('Pending')->change();
        });
    }
};
