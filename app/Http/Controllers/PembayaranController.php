<?php

namespace App\Http\Controllers;

use App\Models\TransaksiPembayaran;
use App\Models\TransaksiPesanan;
use App\Services\LayananNotifikasi;
use App\Services\LayananPembayaran;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * PembayaranController.
 *
 * Titik masuk untuk tiga gerakan: pengakuan bayar oleh konsumen, verifikasi
 * oleh pedagang, dan notifikasi status dari gerbang pembayaran.
 *
 * Dua gerakan pertama dijawab mengikuti cara permintaannya datang. Skrip pada
 * halaman pembayaran meminta JSON, sedangkan formulir biasa tanpa JavaScript
 * dijawab dengan pengalihan beserta pesan singkat agar alur tetap selesai.
 */
class PembayaranController extends Controller
{
    public function __construct(
        private readonly LayananPembayaran $pembayaran,
        private readonly LayananNotifikasi $notifikasi,
    ) {}

    /**
     * Konsumen menyatakan sudah mengirim pembayaran QRIS.
     *
     * Identitas pemilik pesanan tetap harus dibuktikan dengan nomor HP, sama
     * seperti halaman pelacakan. Tanpa itu, nomor pesanan yang bocor cukup
     * untuk menandai pesanan orang lain sebagai sudah dibayar.
     */
    public function klaim(Request $request, string $orderId): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'phone_key' => ['required', 'string', 'max:30'],
        ], [
            'phone_key.required' => 'Nomor HP pemesan wajib diisi.',
        ]);

        $pesanan = TransaksiPesanan::query()->where('order_id', $orderId)->first();

        if ($pesanan === null || ! $pesanan->cocokDenganNomor($data['phone_key'])) {
            throw ValidationException::withMessages([
                'phone_key' => 'Pesanan tidak ditemukan atau nomor HP tidak cocok.',
            ]);
        }

        $catatan = $this->pembayaran->akuiSudahBayar($pesanan);

        $this->notifikasi->catatTertunda(
            $pesanan->kode_outlet,
            'Klaim pembayaran '.$pesanan->order_id,
            'Konsumen '.$pesanan->nama_pemesan.' menyatakan sudah membayar pesanan '
                .$pesanan->order_id.' sebesar Rp'.number_format((float) $pesanan->total_bayar, 0, ',', '.').'.'
                .' Mohon periksa mutasi rekening sebelum menerima pesanan.',
            $pesanan->order_id
        );

        $pesan = 'Klaimmu dicatat. Pedagang akan memeriksa mutasi sebelum menerima pesanan.';

        if ($request->expectsJson()) {
            return response()->json(['status' => $catatan->status, 'pesan' => $pesan]);
        }

        return redirect()
            ->route('tracking.detail', [
                'id' => $pesanan->order_id,
                'source' => 'bayar',
                'phone_key' => $data['phone_key'],
            ])
            ->with('sukses', $pesan);
    }

    /**
     * Pedagang menyatakan uang sudah benar-benar masuk.
     *
     * Outlet hanya boleh menyentuh pesanan miliknya sendiri; owner boleh
     * menyentuh seluruh pesanan.
     */
    public function verifikasi(Request $request): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'order_id' => ['required', 'string', 'max:50'],
            'status' => ['required', Rule::in([TransaksiPembayaran::LUNAS, TransaksiPembayaran::GAGAL])],
        ], [
            'order_id.required' => 'Nomor pesanan wajib diisi.',
            'status.in' => 'Status pembayaran yang diizinkan hanya Lunas atau Gagal.',
        ]);

        $pesanan = TransaksiPesanan::query()->where('order_id', $data['order_id'])->first();

        if ($pesanan === null) {
            return $this->jawab($request, 'Pesanan tidak ditemukan.', 'gagal', 404);
        }

        $pelaku = $this->penghuniPanel($pesanan);

        $catatan = $this->pembayaran->verifikasi($pesanan, $pelaku, $data['status']);

        if ($catatan === null) {
            return $this->jawab($request, 'Status pembayaran tidak dikenal.', 'gagal', 422);
        }

        if ($data['status'] === TransaksiPembayaran::LUNAS) {
            $this->notifikasi->pembayaranLunas($pesanan);
        }

        $pesan = 'Pembayaran pesanan '.$pesanan->order_id.' kini '.$catatan->status.'.';

        if ($request->expectsJson()) {
            return response()->json(['status' => $catatan->status, 'pesan' => $pesan]);
        }

        return back()->with('sukses', $pesan);
    }

    /**
     * Notifikasi status dari gerbang pembayaran Midtrans.
     *
     * Rute ini dibebaskan dari token CSRF karena pihak ketiga tidak mungkin
     * memilikinya. Sebagai gantinya, setiap muatan wajib membawa tanda tangan
     * HMAC-SHA512 yang hanya bisa disusun oleh pemegang kunci webhook, dan
     * nilainya dibandingkan dengan hash_equals.
     */
    public function webhook(Request $request): JsonResponse
    {
        $hasil = $this->pembayaran->terimaWebhook($request->all());

        if (! $hasil['diterima']) {
            return response()->json(['pesan' => $hasil['alasan']], 422);
        }

        $pesanan = TransaksiPesanan::query()
            ->where('order_id', (string) $request->input('order_id', ''))
            ->first();

        if ($pesanan !== null && $hasil['status'] === TransaksiPembayaran::LUNAS && ($hasil['diubah'] ?? false)) {
            $this->notifikasi->pembayaranLunas($pesanan);
        }

        return response()->json(['pesan' => $hasil['alasan']]);
    }

    /**
     * Kenali siapa yang sedang memakai panel, sekaligus saring haknya.
     *
     * @throws ValidationException bila permintaan datang dari peran yang tidak berhak
     */
    private function penghuniPanel(TransaksiPesanan $pesanan): string
    {
        if (Auth::guard('owner')->check()) {
            return 'owner:'.(string) Auth::guard('owner')->user()?->username;
        }

        $akunOutlet = Auth::guard('outlet')->user();

        if ($akunOutlet === null) {
            throw ValidationException::withMessages([
                'order_id' => 'Hanya karyawan outlet atau owner yang dapat memverifikasi pembayaran.',
            ]);
        }

        if ((string) $akunOutlet->username !== (string) $pesanan->kode_outlet) {
            throw ValidationException::withMessages([
                'order_id' => 'Pesanan ini bukan tanggung jawab outletmu.',
            ]);
        }

        return 'outlet:'.(string) $akunOutlet->username;
    }

    /**
     * Jawab satu kegagalan dengan bentuk yang dipakai pemanggil.
     */
    private function jawab(Request $request, string $pesan, string $kantung, int $kode): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['pesan' => $pesan], $kode);
        }

        return back()->with($kantung, $pesan);
    }
}
