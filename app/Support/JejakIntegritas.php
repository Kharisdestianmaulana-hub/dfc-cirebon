<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * JejakIntegritas.
 *
 * Menghitung sidik jari SHA-256 untuk satu baris log aktivitas. Setiap baris
 * menyimpan sidik baris sebelumnya, sehingga seluruh catatan membentuk
 * rantai: mengubah, menghapus, atau menyisip satu baris lama akan
 * memutus rantai dan langsung terlihat oleh perintah audit:periksa.
 */
final class JejakIntegritas
{
    /**
     * Panjang sidik jari dalam karakter heksadesimal (SHA-256).
     */
    public const PANJANG_SIDIK = 64;

    /**
     * Hitung sidik jari satu baris log dari isi baris dan sidik baris sebelumnya.
     */
    public static function hitung(
        ?string $sidikSebelumnya,
        ?string $waktu,
        ?string $pelaku,
        ?string $aksi,
        ?string $detail,
    ): string {
        $bahan = json_encode([
            'sebelum' => $sidikSebelumnya ?? '',
            'waktu' => $waktu ?? '',
            'pelaku' => $pelaku ?? '',
            'aksi' => $aksi ?? '',
            'detail' => $detail ?? '',
        ], JSON_UNESCAPED_UNICODE);

        return hash('sha256', $bahan);
    }

    /**
     * Rangkai seluruh baris log_aktivitas menurut urutan penyisipan.
     *
     * Dipakai migration saat menaikkan sistem lama dan oleh seeder saat
     * menyiapkan data contoh, supaya rantai langsung dapat diperiksa tanpa
     * langkah tambahan.
     *
     * @return int jumlah baris yang terangkai
     */
    public static function rangkai(): int
    {
        $sidikSebelumnya = null;
        $jumlah = 0;

        DB::table('log_aktivitas')
            ->select(['id', 'waktu', 'pelaku', 'aksi', 'detail'])
            ->orderBy('id')
            ->chunkById(200, function ($baris) use (&$sidikSebelumnya, &$jumlah) {
                foreach ($baris as $catatan) {
                    $sidik = self::hitung(
                        $sidikSebelumnya,
                        $catatan->waktu,
                        $catatan->pelaku,
                        $catatan->aksi,
                        $catatan->detail,
                    );

                    DB::table('log_aktivitas')->where('id', $catatan->id)->update([
                        'tautan_sebelumnya' => $sidikSebelumnya,
                        'sidik_jari' => $sidik,
                    ]);

                    $sidikSebelumnya = $sidik;
                    $jumlah++;
                }
            });

        return $jumlah;
    }
}
