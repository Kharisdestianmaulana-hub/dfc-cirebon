<?php

namespace App\Services;

use App\Models\LogAktivitas;
use App\Models\TransaksiPembayaran;
use App\Models\TransaksiPesanan;
use Illuminate\Support\Facades\DB;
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
        'partial_refund' => TransaksiPembayaran::REFUND,
        'failed' => TransaksiPembayaran::GAGAL,
        'deny' => TransaksiPembayaran::GAGAL,
        'expire' => TransaksiPembayaran::GAGAL,
    ];

    /**
     * Apakah kunci Midtrans (Server Key & Client Key) tersedia.
     */
    public static function midtransSiap(): bool
    {
        return trim((string) config('dfc.midtrans.server_key')) !== ''
            && trim((string) config('dfc.midtrans.client_key')) !== '';
    }

    /**
     * Alamat skrip Snap JS sesuai mode Sandbox atau Production.
     */
    public static function urlSnapJs(): string
    {
        return config('dfc.midtrans.sandbox')
            ? 'https://app.sandbox.midtrans.com/snap/snap.js'
            : 'https://app.midtrans.com/snap/snap.js';
    }

    /**
     * Siapkan kanal Midtrans untuk sebuah pesanan.
     *
     * Bila pesanan sudah memiliki Snap Token yang masih menunggu pembayaran,
     * token lama dikembalikan agar tidak menciptakan transaksi ganda di
     * Midtrans. Mengembalikan null bila kunci belum dipasang atau peladen
     * Midtrans tidak bisa dijangkau.
     *
     * @return array{token: string, url: string}|null
     */
    public function tautanMidtrans(TransaksiPesanan $pesanan): ?array
    {
        if (! self::midtransSiap()) {
            return null;
        }

        $pembayaran = $this->catat($pesanan, 'midtrans', 'Midtrans');

        if ($pembayaran->status === TransaksiPembayaran::LUNAS) {
            return null;
        }

        if (
            $pembayaran->status === TransaksiPembayaran::MENUNGGU
            && trim((string) $pembayaran->snap_token) !== ''
        ) {
            return [
                'token' => (string) $pembayaran->snap_token,
                'url' => (string) ($pembayaran->snap_redirect_url ?? ''),
            ];
        }

        $totalTagihan = (int) round((float) $pesanan->total_bayar);

        if ($totalTagihan <= 0) {
            return null;
        }

        $daftarItem = [];
        $jumlahItem = 0;

        foreach ($pesanan->items as $baris) {
            $hargaSatuan = (int) round((float) ($baris['harga'] ?? 0));
            $kuantitas = (int) ($baris['qty'] ?? $baris['jumlah'] ?? 0);

            if ($hargaSatuan <= 0 || $kuantitas <= 0) {
                continue;
            }

            $daftarItem[] = [
                'id' => substr((string) ($baris['id'] ?? 'item'), 0, 50),
                'price' => $hargaSatuan,
                'quantity' => $kuantitas,
                'name' => substr((string) ($baris['nama'] ?? 'Menu DFC'), 0, 50),
            ];

            $jumlahItem += $hargaSatuan * $kuantitas;
        }

        $muatanSnap = [
            'transaction_details' => [
                'order_id' => $pesanan->order_id,
                'gross_amount' => $totalTagihan,
            ],
            'customer_details' => [
                'first_name' => substr((string) $pesanan->nama_pemesan, 0, 50),
                'phone' => (string) $pesanan->no_hp,
            ],
        ];

        // Midtrans mewajibkan jumlah seluruh item_details sama persis dengan
        // gross_amount. Bila data rincian lama tidak pas, kirim gross_amount saja.
        if ($daftarItem !== [] && $jumlahItem === $totalTagihan) {
            $muatanSnap['item_details'] = $daftarItem;
        }

        try {
            $jawaban = Http::asJson()
                ->withBasicAuth((string) config('dfc.midtrans.server_key'), '')
                ->timeout(15)
                ->post($this->urlSnap(), $muatanSnap);

            if (! $jawaban->successful()) {
                return null;
            }

            $token = (string) $jawaban->json('token');
            $urlRedirect = (string) $jawaban->json('redirect_url');

            if ($token === '') {
                return null;
            }

            $pembayaran->update([
                'kanal' => 'midtrans',
                'metode' => 'Midtrans',
                'snap_token' => $token,
                'snap_redirect_url' => $urlRedirect,
            ]);

            return ['token' => $token, 'url' => $urlRedirect];
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Periksa keaslian muatan webhook Midtrans lalu catat hasilnya.
     *
     * Tanda tangan mengikuti spesifikasi resmi Midtrans:
     * SHA512(order_id + status_code + gross_amount + ServerKey).
     * Seluruh pembacaan dan pembaruan catatan dijalankan dalam transaksi
     * basis data dengan kunci baris agar notifikasi ulang tidak menyebabkan
     * pemrosesan ganda.
     *
     * @param  array<string, mixed>  $muatan
     * @return array{diterima: bool, diubah: bool, alasan: string, status: string}
     */
    public function terimaWebhook(array $muatan): array
    {
        $nomor = trim((string) ($muatan['order_id'] ?? ''));
        $statusMentah = strtolower(trim((string) ($muatan['transaction_status'] ?? '')));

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

        $nilaiMuatan = (string) ($muatan['gross_amount'] ?? '');

        if (! is_numeric($nilaiMuatan) || abs((float) $nilaiMuatan - (float) $pesanan->total_bayar) > 0.01) {
            return $this->tolakWebhook('Nominal pembayaran tidak sesuai dengan tagihan pesanan.', $nomor);
        }

        $statusFraud = strtolower(trim((string) ($muatan['fraud_status'] ?? '')));
        $statusBaru = $this->petakanStatus($statusMentah, $statusFraud);
        $referensi = (string) ($muatan['transaction_id'] ?? '');
        $metodeTercatat = trim((string) ($muatan['payment_type'] ?? ''));

        return DB::transaction(function () use ($pesanan, $nomor, $statusMentah, $statusBaru, $referensi, $metodeTercatat, $muatan): array {
            $pembayaran = TransaksiPembayaran::query()
                ->where('order_id', $pesanan->order_id)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if ($pembayaran === null) {
                $pembayaran = TransaksiPembayaran::query()->create([
                    'order_id' => $pesanan->order_id,
                    'kanal' => 'midtrans',
                    'metode' => $metodeTercatat !== '' ? substr($metodeTercatat, 0, 20) : 'Midtrans',
                    'status' => TransaksiPembayaran::MENUNGGU,
                    'jumlah' => (float) $pesanan->total_bayar,
                ]);
            }

            // Notifikasi duplikat dengan status dan referensi yang sama tidak
            // diproses ulang agar tidak menggandakan log maupun notifikasi WA.
            if (
                $pembayaran->status === $statusBaru
                && $referensi !== ''
                && (string) $pembayaran->referensi === $referensi
            ) {
                return [
                    'diterima' => true,
                    'diubah' => false,
                    'alasan' => 'Notifikasi duplikat diabaikan.',
                    'status' => $pembayaran->status,
                ];
            }

            // Pesanan yang sudah Lunas tidak boleh diturunkan kembali ke status
            // menunggu/gagal akibat notifikasi lama datang terlambat. Refund
            // tetap diperbolehkan karena merupakan perubahan pasca-lunas.
            if (
                $pembayaran->status === TransaksiPembayaran::LUNAS
                && in_array($statusBaru, [
                    TransaksiPembayaran::MENUNGGU,
                    TransaksiPembayaran::PERLU_DIPERIKSA,
                    TransaksiPembayaran::GAGAL,
                ], true)
            ) {
                return [
                    'diterima' => true,
                    'diubah' => false,
                    'alasan' => 'Status Lunas dipertahankan terhadap notifikasi sebelumnya.',
                    'status' => $pembayaran->status,
                ];
            }

            $statusLama = $pembayaran->status;

            // Tanda tangan yang sah membuktikan uangnya memang datang dari
            // gerbang ini, jadi kanal lama ikut diluruskan walau sebelumnya
            // sempat tercatat sebagai pembayaran manual.
            $pembayaran->update([
                'kanal' => 'midtrans',
                'metode' => $metodeTercatat !== '' ? substr($metodeTercatat, 0, 20) : 'Midtrans',
                'status' => $statusBaru,
                'referensi' => $referensi,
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
                'diubah' => $statusLama !== $statusBaru,
                'alasan' => 'Status pembayaran dicatat.',
                'status' => $statusBaru,
            ];
        });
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
     * Petakan status transaksi Midtrans termasuk fraud_status untuk capture.
     */
    private function petakanStatus(string $statusMentah, string $statusFraud): string
    {
        if ($statusMentah === 'capture') {
            return match ($statusFraud) {
                'challenge' => TransaksiPembayaran::PERLU_DIPERIKSA,
                'deny' => TransaksiPembayaran::GAGAL,
                default => TransaksiPembayaran::LUNAS,
            };
        }

        return self::PETA_STATUS[$statusMentah] ?? TransaksiPembayaran::MENUNGGU;
    }

    /**
     * Hitung dan bandingkan tanda tangan webhook sesuai rumus resmi Midtrans:
     * SHA512(order_id + status_code + gross_amount + ServerKey).
     *
     * @param  array<string, mixed>  $muatan
     */
    private function tandaTanganCocok(array $muatan): bool
    {
        $kunciServer = trim((string) config('dfc.midtrans.server_key'));

        if ($kunciServer === '') {
            return false;
        }

        $hitung = hash('sha512',
            (string) ($muatan['order_id'] ?? '')
            .(string) ($muatan['status_code'] ?? '')
            .(string) ($muatan['gross_amount'] ?? '')
            .$kunciServer
        );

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
     * @return array{diterima: bool, diubah: bool, alasan: string, status: string}
     */
    private function tolakWebhook(string $alasan, string $nomor = ''): array
    {
        LogAktivitas::catat(
            'sistem',
            'Webhook Ditolak',
            $alasan.($nomor !== '' ? ' Nomor: '.$nomor.'.' : ''),
            'publik',
        );

        return ['diterima' => false, 'diubah' => false, 'alasan' => $alasan, 'status' => ''];
    }

    private function urlSnap(): string
    {
        return config('dfc.midtrans.sandbox')
            ? 'https://app.sandbox.midtrans.com/snap/v1/transactions'
            : 'https://app.midtrans.com/snap/v1/transactions';
    }
}
