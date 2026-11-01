<?php

namespace App\Services;

use App\Models\LogAktivitas;
use App\Models\TransaksiPembayaran;
use App\Models\TransaksiPesanan;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * LayananPembayaran.
 *
 * Menyatukan dua jalur pembayaran dalam satu bentuk catatan:
 *
 * 1. Kanal manual. QRIS milik outlet ditampilkan ke konsumen, konsumen
 *    mengakui sudah transfer, lalu karyawan outlet memverifikasi mutasi.
 * 2. Kanal Midtrans. Bila kunci API tersedia, transaksi diserahkan ke Snap
 *    dan konfirmasi masuk lewat webhook yang ditandatangani.
 *
 * Kedua jalur berakhir pada baris transaksi_pembayaran yang sama sehingga
 * rekap keuangan tidak perlu tahu uangnya datang dari mana.
 */
class LayananPembayaran
{
    /**
     * Peta status transaksi Midtrans menjadi status pembayaran internal.
     *
     * @var array<string, string>
     */
    private const PETA_STATUS = [
        'settlement' => TransaksiPembayaran::LUNAS,
        'capture' => TransaksiPembayaran::LUNAS,
        'pending' => TransaksiPembayaran::MENUNGGU,
        'authorize' => TransaksiPembayaran::PERLU_DIPERIKSA,
        'cancel' => TransaksiPembayaran::REFUND,
        'refund' => TransaksiPembayaran::REFUND,
        'failed' => TransaksiPembayaran::GAGAL,
        'deny' => TransaksiPembayaran::GAGAL,
        'expire' => TransaksiPembayaran::GAGAL,
    ];

    /**
     * Apakah kunci Midtrans tersedia pada lingkungan ini.
     */
    public static function midtransSiap(): bool
    {
        return trim((string) config('dfc.midtrans.server_key')) !== ''
            && trim((string) config('dfc.midtrans.verification_key')) !== '';
    }

    /**
     * Siapkan kanal Midtrans untuk sebuah pesanan.
     *
     * Mengembalikan null bila kunci tidak dipasang atau peladen Midtrans tidak
     * bisa dijangkau. Pemanggil wajib punya jalan fallback, karena aplikasi
     * ini harus tetap bisa dipakai tanpa gerbang pembayaran apa pun.
     *
     * @return array{token: string, url: string}|null
     */
    public function tautanMidtrans(TransaksiPesanan $pesanan): ?array
    {
        if (! self::midtransSiap()) {
            return null;
        }

        try {
            $jawaban = Http::asJson()
                ->withBasicAuth((string) config('dfc.midtrans.server_key'), '')
                ->timeout(15)
                ->post($this->urlSnap(), [
                    'transaction_details' => [
                        'order_id' => $pesanan->order_id,
                        'gross_amount' => (int) round((float) $pesanan->total_bayar),
                    ],
                    'customer_details' => [
                        'first_name' => $pesanan->nama_pemesan,
                        'phone' => $pesanan->no_hp,
                    ],
                    'enabled_payments' => ['qris', 'gopay', 'shopeepay', 'bank_transfer'],
                ]);

            if (! $jawaban->successful()) {
                return null;
            }

            $token = (string) $jawaban->json('token');

            if ($token === '') {
                return null;
            }

            return ['token' => $token, 'url' => (string) $jawaban->json('redirect_url')];
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Periksa keaslian muatan webhook Midtrans lalu catat hasilnya.
     *
     * Tanda tangan dihitung dari order_id, status_code, transaction_id, dan
     * gross_amount memakai kunci webhook. Tanpa kecocokan tanda tangan, muatan
     * dianggap kiriman pihak luar dan ditolak walau isinya kelihatan benar.
     *
     * @param  array<string, mixed>  $muatan
     * @return array{diterima: bool, alasan: string, status: string}
     */
    public function terimaWebhook(array $muatan): array
    {
        $nomor = trim((string) ($muatan['order_id'] ?? ''));
        $statusMentah = strtolower((string) ($muatan['transaction_status'] ?? ''));

        if ($nomor === '' || $statusMentah === '') {
            return $this->tolakWebhook('Muatan tidak membawa nomor pesanan atau status transaksi.');
        }

        $pesanan = TransaksiPesanan::query()->where('order_id', $nomor)->first();

        if ($pesanan === null) {
            return $this->tolakWebhook('Nomor pesanan tidak dikenal.');
        }

        if (! $this->tandaTanganCocok($muatan)) {
            return $this->tolakWebhook('Tanda tangan webhook tidak cocok.', $nomor);
        }

        $statusBaru = self::PETA_STATUS[$statusMentah] ?? TransaksiPembayaran::MENUNGGU;
        $pembayaran = $this->catat($pesanan, 'midtrans', 'Midtrans');

        // Tanda tangan yang sah membuktikan uangnya memang datang dari
        // gerbang ini, jadi kanal lama ikut diluruskan walau sebelumnya
        // sempat tercatat sebagai pembayaran manual.
        $pembayaran->update([
            'kanal' => 'midtrans',
            'metode' => 'Midtrans',
            'status' => $statusBaru,
            'referensi' => (string) ($muatan['transaction_id'] ?? ''),
            'muatan' => json_encode($this->bersihkanMuatan($muatan), JSON_UNESCAPED_UNICODE),
            'waktu_verifikasi' => $statusBaru === TransaksiPembayaran::LUNAS ? now() : $pembayaran->waktu_verifikasi,
            'verifikasi_oleh' => 'webhook-midtrans',
        ]);

        LogAktivitas::catat(
            'sistem',
            'Pembayaran Webhook',
            'Pesanan '.$nomor.' status pembayaran '.$statusMentah.' menjadi '.$statusBaru.'.',
            'publik',
        );

        return [
            'diterima' => true,
            'alasan' => 'Status pembayaran dicatat.',
            'status' => $statusBaru,
        ];
    }

    /**
     * Buat atau ambil catatan pembayaran tertunggal untuk sebuah pesanan.
     */
    public function catat(TransaksiPesanan $pesanan, string $kanal = 'manual', ?string $metode = null): TransaksiPembayaran
    {
        $sudahAda = TransaksiPembayaran::query()
            ->where('order_id', $pesanan->order_id)
            ->orderByDesc('id')
            ->first();

        if ($sudahAda !== null) {
            return $sudahAda;
        }

        return TransaksiPembayaran::query()->create([
            'order_id' => $pesanan->order_id,
            'kanal' => $kanal,
            'metode' => $metode ?: $pesanan->metode_bayar,
            'status' => TransaksiPembayaran::MENUNGGU,
            'jumlah' => (float) $pesanan->total_bayar,
        ]);
    }

    /**
     * Konsumen mengakui sudah mentransfer pembayaran QRIS.
     *
     * Pengakuan ini sengaja tidak langsung menyatakan Lunas. Uang baru disebut
     * masuk setelah karyawan outlet memeriksa mutasi rekeningnya sendiri.
     */
    public function akuiSudahBayar(TransaksiPesanan $pesanan): TransaksiPembayaran
    {
        $pembayaran = $this->catat($pesanan);

        if ($pembayaran->status !== TransaksiPembayaran::LUNAS) {
            $pembayaran->update([
                'status' => TransaksiPembayaran::PERLU_DIPERIKSA,
                'waktu_diklaim' => now(),
            ]);
        }

        LogAktivitas::catat(
            'konsumen',
            'Klaim Pembayaran',
            'Pesanan '.$pesanan->order_id.' diklaim sudah dibayar melalui '.$pembayaran->metode.'.',
            'publik',
        );

        return $pembayaran;
    }

    /**
     * Verifikasi manual oleh penghuni panel (karyawan outlet atau owner).
     */
    public function verifikasi(
        TransaksiPesanan $pesanan,
        string $pelaku,
        string $status = TransaksiPembayaran::LUNAS,
    ): ?TransaksiPembayaran {
        if (! in_array($status, TransaksiPembayaran::STATUS, true)) {
            return null;
        }

        $pembayaran = $this->catat($pesanan);

        $pembayaran->update([
            'status' => $status,
            'waktu_verifikasi' => now(),
            'verifikasi_oleh' => $pelaku,
        ]);

        LogAktivitas::catat(
            $pelaku,
            'Verifikasi Pembayaran',
            'Pembayaran pesanan '.$pesanan->order_id.' dinyatakan '.$status.' oleh '.$pelaku.'.',
            explode(':', $pelaku, 2)[0],
        );

        return $pembayaran;
    }

    /**
     * Daftar pesanan yang catatan pembayarannya tidak nyambung.
     *
     * Dipakai perintah artisan rekonsiliasi dan lencana dashboard owner. Ada tiga
     * bentuk ketidakcocokan yang berbahaya secara komersial: pesanan berjalan
     * tanpa catatan pembayaran, pesanan selesai yang uangnya belum dinyatakan
     * masuk, dan pembayaran lunas dengan jumlah yang berbeda dari tagihan.
     *
     * @return array<int, array{order_id: string, masalah: string, jumlah: float}>
     */
    public function rekonsiliasi(): array
    {
        $temuan = [];

        foreach (TransaksiPesanan::query()->where('status_pesanan', '!=', 'Selesai')->get() as $pesanan) {
            if (! TransaksiPembayaran::query()->where('order_id', $pesanan->order_id)->exists()) {
                $temuan[] = [
                    'order_id' => $pesanan->order_id,
                    'masalah' => 'Pesanan aktif tanpa catatan pembayaran',
                    'jumlah' => (float) $pesanan->total_bayar,
                ];
            }
        }

        foreach (TransaksiPesanan::query()->where('status_pesanan', 'Selesai')->with('pembayaran')->get() as $pesanan) {
            if (! $pesanan->pembayaran->contains(fn (TransaksiPembayaran $p) => $p->status === TransaksiPembayaran::LUNAS)) {
                $temuan[] = [
                    'order_id' => $pesanan->order_id,
                    'masalah' => 'Pesanan selesai tetapi belum ada pembayaran lunas',
                    'jumlah' => (float) $pesanan->total_bayar,
                ];
            }
        }

        foreach (TransaksiPembayaran::query()->where('status', TransaksiPembayaran::LUNAS)->cursor() as $pembayaran) {
            $tagihan = (float) (TransaksiPesanan::query()
                ->where('order_id', $pembayaran->order_id)
                ->value('total_bayar') ?? -1);

            if (abs($tagihan - (float) $pembayaran->jumlah) > 0.01) {
                $temuan[] = [
                    'order_id' => $pembayaran->order_id,
                    'masalah' => 'Jumlah lunas berbeda dari tagihan',
                    'jumlah' => (float) $pembayaran->jumlah,
                ];
            }
        }

        return $temuan;
    }

    /**
     * Hitung dan bandingkan tanda tangan webhook.
     *
     * @param  array<string, mixed>  $muatan
     */
    private function tandaTanganCocok(array $muatan): bool
    {
        $kunci = trim((string) config('dfc.midtrans.verification_key'));

        if ($kunci === '') {
            return false;
        }

        $hitung = hash('sha512', implode('|', [
            (string) ($muatan['order_id'] ?? ''),
            (string) ($muatan['status_code'] ?? ''),
            (string) ($muatan['transaction_id'] ?? ''),
            (string) ($muatan['gross_amount'] ?? ''),
        ]));

        return hash_equals($hitung, strtolower((string) ($muatan['signature_key'] ?? '')));
    }

    /**
     * Buang bagian muatan yang tidak perlu disimpan selamanya.
     *
     * @param  array<string, mixed>  $muatan
     * @return array<string, mixed>
     */
    private function bersihkanMuatan(array $muatan): array
    {
        unset($muatan['signature_key'], $muatan['fraud_status']);

        return $muatan;
    }

    /**
     * @param  array<string, mixed>  $muatan
     * @return array{diterima: bool, alasan: string, status: string}
     */
    private function tolakWebhook(string $alasan, string $nomor = ''): array
    {
        LogAktivitas::catat(
            'sistem',
            'Webhook Ditolak',
            $alasan.($nomor !== '' ? ' Nomor: '.$nomor.'.' : ''),
            'publik',
        );

        return ['diterima' => false, 'alasan' => $alasan, 'status' => ''];
    }

    private function urlSnap(): string
    {
        return config('dfc.midtrans.sandbox')
            ? 'https://app.sandbox.midtrans.com/snap/v1/transactions'
            : 'https://app.midtrans.com/snap/v1/transactions';
    }
}
