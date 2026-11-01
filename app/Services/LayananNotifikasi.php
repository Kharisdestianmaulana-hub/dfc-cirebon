<?php

namespace App\Services;

use App\Models\AdminOutlet;
use App\Models\Lokasi;
use App\Models\NotifikasiKeluar;
use App\Models\TransaksiPesanan;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * LayananNotifikasi.
 *
 * Memberitahu pedagang lewat WhatsApp ketika ada pesanan masuk, pembayaran
 * lunas, atau pada pergantian hari untuk rekap penjualan. Nomor tujuan diambil
 * dari data outlet yang sudah ada (nomor_wa lebih didahulukan daripada telepon).
 *
 * Tanpa gateway yang terpasang, layanan ini tidak membuang pesan: isinya
 * disimpan sebagai baris notifikasi berstatus Perlu Tautan lengkap dengan
 * tautan wa.me siap ketuk. Ketika kunci gateway dipasang di .env, baris yang
 * sama benar-benar dikirim dan statusnya berubah menjadi Terkirim.
 */
class LayananNotifikasi
{
    /**
     * Pesanan baru masuk ke satu outlet.
     */
    public function pesananBaru(TransaksiPesanan $pesanan): ?NotifikasiKeluar
    {
        $nomorRincian = count($pesanan->items);

        $isi = implode("\n", [
            'Pesanan baru DFC masuk.',
            'Nomor: '.$pesanan->order_id,
            'Pemesan: '.$pesanan->nama_pemesan,
            'Metode: '.$pesanan->metode_bayar,
            'Total: Rp'.number_format((float) $pesanan->total_bayar, 0, ',', '.'),
            'Isi: '.$nomorRincian.' baris menu.',
            'Buka panel outlet untuk menerima pesanan ini.',
        ]);

        return $this->catat($pesanan->kode_outlet, 'Pesanan baru '.$pesanan->order_id, $isi, $pesanan->order_id);
    }

    /**
     * Pembayaran sebuah pesanan dinyatakan lunas.
     */
    public function pembayaranLunas(TransaksiPesanan $pesanan): ?NotifikasiKeluar
    {
        $isi = implode("\n", [
            'Uang pesanan sudah masuk.',
            'Nomor: '.$pesanan->order_id,
            'Nilai: Rp'.number_format((float) $pesanan->total_bayar, 0, ',', '.'),
        ]);

        return $this->catat($pesanan->kode_outlet, 'Pembayaran lunas '.$pesanan->order_id, $isi, $pesanan->order_id);
    }

    /**
     * Rekap satu hari untuk semua outlet yang punya pesanan.
     *
     * Dipakai perintah artisan notifikasi:bot. Mengembalikan jumlah baris
     * notifikasi yang berhasil dibuat.
     */
    public function rekapHarian(string $tanggal): int
    {
        $daftarOutlet = TransaksiPesanan::query()
            ->whereDate('waktu_pesan', $tanggal)
            ->whereNotNull('kode_outlet')
            ->groupBy('kode_outlet')
            ->pluck('kode_outlet')
            ->all();

        $jumlah = 0;

        foreach ($daftarOutlet as $kodeOutlet) {
            $pesanan = TransaksiPesanan::query()
                ->where('kode_outlet', $kodeOutlet)
                ->whereDate('waktu_pesan', $tanggal)
                ->get();

            $isi = implode("\n", [
                'Rekap DFC '.$tanggal.' untuk '.$kodeOutlet.':',
                'Total pesanan: '.$pesanan->count(),
                'Total nilai: Rp'.number_format((float) $pesanan->sum('total_bayar'), 0, ',', '.'),
                'Selesai: '.$pesanan->where('status_pesanan', 'Selesai')->count(),
                'Masak berjalan: '.$pesanan->where('status_pesanan', 'Sedang Disiapkan')->count(),
            ]);

            if ($this->catat((string) $kodeOutlet, 'Rekap harian '.$tanggal, $isi) !== null) {
                $jumlah++;
            }
        }

        return $jumlah;
    }

    /**
     * Susun tautan WhatsApp siap ketuk untuk satu nomor dan satu isi pesan.
     */
    public static function tautanWhatsApp(string $nomor, string $isi): string
    {
        $angka = preg_replace('/\D+/', '', $nomor) ?? '';

        if (str_starts_with($angka, '0')) {
            $angka = '6'.substr($angka, 1);
        }

        return 'https://wa.me/'.$angka.'?text='.urlencode($isi);
    }

    /**
     * Pesan bebas untuk pedagang, misalnya klaim pembayaran yang menunggu
     * pemeriksaan mutasi.
     */
    public function catatTertunda(?string $kodeOutlet, string $judul, string $isi, ?string $pesanan = null): ?NotifikasiKeluar
    {
        return $this->catat($kodeOutlet, $judul, $isi, $pesanan);
    }

    /**
     * Simpan dan, bila gateway terpasang, kirim satu pemberitahuan.
     */
    private function catat(?string $kodeOutlet, string $judul, string $isi, ?string $pesanan = null): ?NotifikasiKeluar
    {
        $nomor = $this->nomorTujuan($kodeOutlet);

        if ($nomor === '') {
            return null;
        }

        $tautan = self::tautanWhatsApp($nomor, $isi);
        $kirim = $this->kirimLewatGateway($nomor, $isi);

        return NotifikasiKeluar::query()->create([
            'kanal' => 'whatsapp',
            'kode_outlet' => $kodeOutlet,
            'tujuan' => $nomor,
            'judul' => $judul,
            'isi' => $isi,
            'status' => $kirim === true
                ? NotifikasiKeluar::TERKIRIM
                : (config('dfc.notifikasi.mode') === 'kirim' ? NotifikasiKeluar::GAGAL : NotifikasiKeluar::PERLU_TAUTAN),
            'tautan' => $tautan,
            'pesanan' => $pesanan,
            'waktu_kirim' => $kirim === true ? now() : null,
        ]);
    }

    /**
     * Nomor pedagang yang dituju, atau string kosong bila tidak ada.
     */
    private function nomorTujuan(?string $kodeOutlet): string
    {
        if ($kodeOutlet === null || $kodeOutlet === '') {
            return '';
        }

        $akun = AdminOutlet::query()->where('username', $kodeOutlet)->first();
        $nomor = trim((string) ($akun?->nomor_wa ?? ''));

        if ($nomor !== '') {
            return $nomor;
        }

        $lokasi = Lokasi::query()->where('username_admin', $kodeOutlet)->first();

        return $lokasi === null ? '' : trim((string) $lokasi->telepon);
    }

    /**
     * Kirim lewat gateway WhatsApp bila URL dan tokennya dipasang.
     *
     * @return bool|null true terkirim, false gagal, null kanal tidak dipasang
     */
    private function kirimLewatGateway(string $nomor, string $isi): ?bool
    {
        $url = trim((string) config('dfc.notifikasi.wa_gateway.url'));
        $token = trim((string) config('dfc.notifikasi.wa_gateway.token'));

        if ($url === '' || $token === '') {
            return null;
        }

        try {
            return Http::asJson()
                ->withToken($token)
                ->timeout(10)
                ->post($url, ['phone' => $nomor, 'message' => $isi])
                ->successful();
        } catch (Throwable) {
            return false;
        }
    }
}
