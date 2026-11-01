<?php

namespace App\Console\Commands;

use App\Models\TransaksiPembayaran;
use App\Models\TransaksiPesanan;
use Illuminate\Console\Command;

/**
 * Command pembayaran:lengkapi.
 *
 * Pesanan yang lahir sebelum modul pembayaran ada belum punya catatan uang
 * sama sekali, sehingga rekonsiliasi melaporkan seluruhnya sebagai selisih.
 * Perintah ini membuatkan satu catatan pembayaran per pesanan lama berdasarkan
 * tagihan yang sudah tersimpan, tanpa mengubah nilai apa pun.
 */
class LengkapiCatatanPembayaran extends Command
{
    protected $signature = 'pembayaran:lengkapi {--hanya-lihat : Hitung saja tanpa menulis baris baru}';

    protected $description = 'Buatkan catatan pembayaran untuk pesanan lama yang belum punya';

    public function handle(): int
    {
        $hanyaLihat = (bool) $this->option('hanya-lihat');
        $nomorAda = TransaksiPembayaran::query()->pluck('order_id')->all();

        $jumlah = 0;

        foreach (TransaksiPesanan::query()->whereNotIn('order_id', $nomorAda)->cursor() as $pesanan) {
            $sudahLunas = (string) $pesanan->status_pesanan === 'Selesai';

            if ($hanyaLihat) {
                $jumlah++;

                continue;
            }

            TransaksiPembayaran::query()->create([
                'order_id' => $pesanan->order_id,
                'kanal' => 'manual',
                'metode' => (string) $pesanan->metode_bayar,
                'status' => $sudahLunas ? TransaksiPembayaran::LUNAS : TransaksiPembayaran::MENUNGGU,
                'jumlah' => (float) $pesanan->total_bayar,
                'verifikasi_oleh' => $sudahLunas ? 'backsik-data-lama' : null,
                'waktu_verifikasi' => $sudahLunas ? $pesanan->waktu_pesan : null,
            ]);

            $jumlah++;
        }

        $kata = $hanyaLihat ? 'akan dibuat' : 'dibuat';

        $this->info('Catatan pembayaran '.$kata.': '.$jumlah.' baris.');

        if ($jumlah > 0 && ! $hanyaLihat) {
            $this->line('Nilai tiap baris salinan dari kolom total_bayar pesanan aslinya.');
        }

        return self::SUCCESS;
    }
}
