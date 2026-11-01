<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Migration perapian kode outlet pada riwayat pesanan.
 *
 * Sebagian baris lama menyimpan kode outlet sebagai teks panjang seperti
 * 'outlet 1 - sutawinangun', sementara baris baru menyimpan username admin
 * saja. Selama kedua bentuk bercampur, pencarian pesanan milik satu outlet
 * harus memakai LIKE, dan LIKE tidak bisa dipakai sebagai penjaga hak akses
 * karena satu pola bisa memuat milik outlet lain.
 *
 * Setelah perapian, setiap nilai sama persis dengan lokasi.username_admin
 * sehingga penyaringan cukup memakai tanda sama dengan.
 */
return new class extends Migration
{
    public function up(): void
    {
        $daftarKodeOutlet = DB::table('lokasi')
            ->whereNotNull('username_admin')
            ->pluck('username_admin')
            ->all();

        foreach ($daftarKodeOutlet as $kodeOutlet) {
            DB::table('transaksi_pesanan')
                ->where('kode_outlet', 'like', '%'.$kodeOutlet.'%')
                ->where('kode_outlet', '!=', $kodeOutlet)
                ->update(['kode_outlet' => $kodeOutlet]);
        }
    }

    public function down(): void
    {
        // Bentuk lama tidak disimpan di mana pun, jadi pemulihan tidak
        // dimungkinkan. Rollback sengaja tidak mengubah apa pun.
    }
};
