<?php

namespace App\Console\Commands;

use App\Services\LayananPembayaran;
use Illuminate\Console\Command;

/**
 * Command pembayaran:rekonsiliasi.
 *
 * Mencocokkan pesanan dengan catatan pembayarannya. Dipakai owner sebagai
 * pemeriksaan harian dan dipakai skrip uji untuk membuktikan bahwa sistem
 * menangkap pesanan yang uangnya belum tuntas.
 */
class PeriksaRekonsiliasiPembayaran extends Command
{
    protected $signature = 'pembayaran:rekonsiliasi';

    protected $description = 'Cari pesanan yang catatan pembayarannya tidak cocok dengan tagihannya';

    public function handle(LayananPembayaran $layanan): int
    {
        $daftar = $layanan->rekonsiliasi();

        if ($daftar === []) {
            $this->info('Semua pesanan punya catatan pembayaran yang cocok.');

            return self::SUCCESS;
        }

        $this->table(
            ['Nomor pesanan', 'Masalah', 'Nilai'],
            array_map(fn (array $baris): array => [
                $baris['order_id'],
                $baris['masalah'],
                'Rp'.number_format($baris['jumlah'], 0, ',', '.'),
            ], $daftar)
        );

        $this->warn('Ditemukan '.count($daftar).' ketidakcocokan pembayaran.');

        return self::FAILURE;
    }
}
