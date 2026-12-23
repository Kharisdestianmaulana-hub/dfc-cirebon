<?php

namespace App\Http\Controllers;

use App\Models\ChatPesanan;
use App\Models\TransaksiPembayaran;
use App\Models\TransaksiPesanan;
use Illuminate\Http\Request;

/**
 * Controller Tracking.
 * Melayani pencarian riwayat pesanan konsumen berdasarkan nomor HP
 * dan menampilkan detail pelacakan status pesanan.
 */
class TrackingController extends Controller
{
    /**
     * Halaman cek riwayat pesanan.
     * Bila nomor HP dikirim, tampilkan pesanan aktif dan pesanan selesai.
     */
    public function riwayat(Request $request)
    {
        $noHp = (string) $request->input('no_hp', '');
        $sudahDicari = false;
        $pesananAktif = collect();
        $pesananSelesai = collect();

        // Lakukan pencarian bila form dikirim atau berasal dari halaman pelacakan.
        if ($request->filled('no_hp') && ($request->filled('cari') || $request->filled('dari_tracking'))) {
            $sudahDicari = true;

            $pesananAktif = TransaksiPesanan::query()
                ->where('no_hp', $noHp)
                ->belumSelesai()
                ->orderByDesc('waktu_pesan')
                ->get();

            $pesananSelesai = TransaksiPesanan::query()
                ->where('no_hp', $noHp)
                ->status('Selesai')
                ->orderByDesc('waktu_pesan')
                ->get();
        }

        return view('publik.tracking.riwayat', [
            'judul' => 'Cek Riwayat Pesanan - DFC Cirebon',
            'noHp' => $noHp,
            'sudahDicari' => $sudahDicari,
            'pesananAktif' => $pesananAktif,
            'pesananSelesai' => $pesananSelesai,
        ]);
    }

    /**
     * Halaman detail pelacakan status pesanan.
     *
     * Nomor pesanan saja tidak cukup sebagai bukti kepemilikan. Halaman ini
     * menampilkan nama, nomor HP, dan isi pesanan, jadi pemanggil juga harus
     * menunjukkan nomor HP yang dipakai saat memesan.
     */
    public function detail(Request $request)
    {
        $orderId = (string) $request->input('id', '');

        // Bila order id kosong, hentikan dengan pesan jelas.
        if ($orderId === '') {
            abort(404, 'Order ID tidak ditemukan.');
        }

        $pesanan = TransaksiPesanan::query()->where('order_id', $orderId)->first();

        // Bila pesanan tidak ada, hentikan dengan pesan jelas.
        if (! $pesanan) {
            abort(404, 'Pesanan tidak valid.');
        }

        $this->pastikanPemilikPesanan($pesanan, (string) $request->input('phone_key', ''));

        // Ambil seluruh percakapan pesanan ini, lalu tandai balasan outlet
        // sebagai sudah dibaca karena konsumen sedang membuka halamannya.
        $percakapan = ChatPesanan::query()
            ->where('order_id', $orderId)
            ->orderBy('waktu')
            ->orderBy('id')
            ->get();

        ChatPesanan::query()
            ->where('order_id', $orderId)
            ->where('pengirim', 'outlet')
            ->where('is_read', false)
            ->update(['is_read' => true]);

        $catatanPembayaran = $pesanan->pembayaran()
            ->orderByDesc('id')
            ->first();

        return view('publik.tracking.detail', [
            'judul' => 'Lacak Pesanan - DFC',
            'pesanan' => $pesanan,
            'catatanPembayaran' => $catatanPembayaran,
            'orderId' => $orderId,
            'source' => (string) $request->input('source', ''),
            'phoneKey' => (string) $request->input('phone_key', ''),
            'percakapan' => $percakapan,
        ]);
    }

    /**
     * Laporkan status terbaru pesanan untuk halaman pelacakan.
     *
     * Dipakai penjeda berkala di halaman detail. Kunci kepemilikan tetap
     * dituntut: nomor pesanan saja tidak cukup untuk mengetahui apakah
     * pembayaran sudah dinyatakan masuk atau pedagang sudah membalas chat.
     */
    public function statusBaru(Request $request)
    {
        $pesanan = TransaksiPesanan::query()
            ->where('order_id', (string) $request->query('id', ''))
            ->first();

        if ($pesanan === null) {
            abort(404, 'Pesanan tidak valid.');
        }

        $this->pastikanPemilikPesanan($pesanan, (string) $request->query('phone_key', ''));

        $balasan = ChatPesanan::query()
            ->where('order_id', $pesanan->order_id)
            ->whereIn('pengirim', ['outlet', 'sistem'])
            ->where('id', '>', (int) $request->query('pesan', 0))
            ->count();

        $pembayaranTerbaru = $pesanan->pembayaran()
            ->orderByDesc('id')
            ->first();

        return response()->json([
            'status' => $pesanan->status_pesanan,
            'status_pembayaran' => (string) ($pembayaranTerbaru->status ?? 'Menunggu'),
            'lunas' => $pesanan->pembayaran()
                ->where('status', TransaksiPembayaran::LUNAS)
                ->exists(),
            'balasan_baru' => $balasan,
        ]);
    }

    /**
     * Mengirim pesan chat konsumen untuk sebuah pesanan.
     */
    public function kirimChat(Request $request)
    {
        $data = $request->validate([
            'order_id' => ['required', 'string', 'exists:transaksi_pesanan,order_id'],
            'pesan' => ['required', 'string', 'max:1000'],
        ]);

        $pesanan = TransaksiPesanan::query()
            ->where('order_id', $data['order_id'])
            ->firstOrFail();

        $nomorDiklaim = (string) $request->input('phone_key', '');
        $this->pastikanPemilikPesanan($pesanan, $nomorDiklaim);

        ChatPesanan::query()->create([
            'order_id' => $data['order_id'],
            'pengirim' => 'konsumen',
            'pesan' => trim($data['pesan']),
            'is_read' => false,
            'waktu' => now(),
        ]);

        return redirect()->route('tracking.detail', [
            'id' => $data['order_id'],
            'source' => (string) $request->input('source', ''),
            'phone_key' => $nomorDiklaim,
        ]);
    }

    /**
     * Hentikan akses bila nomor HP yang dibawa tidak sama dengan nomor
     * pemilik pesanan. Aturan penempatannya ada pada model supaya halaman
     * pelacakan, QRIS, dan struk memakai penjaga yang sama.
     */
    private function pastikanPemilikPesanan(TransaksiPesanan $pesanan, string $nomorDiklaim): void
    {
        if (! $pesanan->cocokDenganNomor($nomorDiklaim)) {
            abort(403, 'Nomor HP tidak cocok dengan pesanan ini.');
        }
    }
}
