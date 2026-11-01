<?php

namespace App\Console\Commands;

use App\Models\NotifikasiKeluar;
use App\Services\LayananNotifikasi;
use Illuminate\Console\Command;

/**
 * Command notifikasi:bot.
 *
 * Membuat rekap harian per outlet dan mengirimkannya ke nomor pedagang.
 * Dijadwalkan lewat kernel atau cron:
 *
 *   php artisan notifikasi:bot              # rekap hari ini
 *   php artisan notifikasi:bot 2026-10-31   # rekap tanggal tertentu
 */
class KirimRekapHarian extends Command
{
    protected $signature = 'notifikasi:bot {tanggal? : Tanggal rekap, bentuk Y-m-d}';

    protected $description = 'Kirim rekap penjualan harian ke WhatsApp pedagang';

    public function handle(LayananNotifikasi $layanan): int
    {
        $tanggal = (string) ($this->argument('tanggal') ?? now()->toDateString());

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            $this->error('Format tanggal harus Y-m-d, contoh 2026-10-31.');

            return self::INVALID;
        }

        $jumlah = $layanan->rekapHarian($tanggal);

        if ($jumlah === 0) {
            $this->info('Tidak ada pesanan pada '.$tanggal.', rekap dilewati.');

            return self::SUCCESS;
        }

        $mode = (string) config('dfc.notifikasi.mode');
        $gaya = $mode === 'kirim' ? 'dikirim lewat gateway' : 'disimpan sebagai tautan kirim di panel';
        $tersimpan = NotifikasiKeluar::query()->where('judul', 'like', 'Rekap harian '.$tanggal.'%')->count();

        $this->info('Rekap '.$tanggal.' dibuat untuk '.$jumlah.' outlet ('.$gaya.').');

        if ($tersimpan > 0) {
            $this->line('Total baris notifikasi rekap tersimpan: '.$tersimpan.'.');
        }

        return self::SUCCESS;
    }
}
