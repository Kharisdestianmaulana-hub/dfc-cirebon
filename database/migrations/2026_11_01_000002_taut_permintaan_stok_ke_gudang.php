<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration penautan permintaan stok ke master gudang.
 *
 * Versi native menyimpan nama bahan hanya sebagai teks bebas, sehingga saat
 * permintaan disetujui tidak ada kepastian baris gudang mana yang seharusnya
 * berkurang. Migration ini menautkan permintaan ke master stok_gudang dan
 * menyimpan kode outlet tujuan agar pengiriman barang dapat dicatat otomatis.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('request_stok', function (Blueprint $table) {
            $table->string('kode_outlet', 100)->nullable()->after('nama_outlet');
            $table->unsignedBigInteger('stok_gudang_id')->nullable()->after('nama_barang');
        });

        // Nama yang hanya muncul sekali pada master gudang aman ditautkan
        // otomatis. Nama duplikat atau tidak dikenal dibiarkan kosong agar
        // owner membetalkan sendiri, bukan ditebak oleh sistem.
        foreach ($this->bahanUnik() as $nama => $idBarang) {
            DB::table('request_stok')
                ->where('nama_barang', $nama)
                ->whereNull('stok_gudang_id')
                ->update(['stok_gudang_id' => $idBarang]);
        }

        foreach (DB::table('lokasi')->whereNotNull('username_admin')->get(['nama', 'username_admin']) as $lokasi) {
            DB::table('request_stok')
                ->where('nama_outlet', $lokasi->nama)
                ->whereNull('kode_outlet')
                ->update(['kode_outlet' => $lokasi->username_admin]);
        }

        Schema::table('request_stok', function (Blueprint $table) {
            $table->foreign('stok_gudang_id')->references('id')->on('stok_gudang')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('request_stok', function (Blueprint $table) {
            $table->dropForeign(['stok_gudang_id']);
            $table->dropColumn(['stok_gudang_id', 'kode_outlet']);
        });
    }

    /**
     * Peta nama bahan yang muncul tepat satu kali pada master gudang.
     *
     * @return array<string, int>
     */
    private function bahanUnik(): array
    {
        return DB::table('stok_gudang')
            ->select('nama_barang', DB::raw('MIN(id) as id'))
            ->groupBy('nama_barang')
            ->havingRaw('COUNT(*) = 1')
            ->pluck('id', 'nama_barang')
            ->all();
    }
};
