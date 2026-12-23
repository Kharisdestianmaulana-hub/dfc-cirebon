<?php

namespace App\Http\Controllers;

use App\Models\LogAktivitas;
use App\Models\Lokasi;
use App\Models\Menu;
use App\Models\PengaturanToko;
use App\Models\StokOutlet;
use App\Models\TransaksiPembayaran;
use App\Models\TransaksiPesanan;
use App\Services\LayananNotifikasi;
use App\Services\LayananPembayaran;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Controller Pesanan.
 * Mengurus alur pemesanan konsumen: memilih menu, checkout, memproses
 * pesanan, menampilkan halaman pembayaran QRIS, dan mencetak struk.
 */
class PesananController extends Controller
{
    public function __construct(
        private readonly LayananPembayaran $pembayaran,
        private readonly LayananNotifikasi $notifikasi,
    ) {}

    /**
     * Halaman daftar menu untuk memesan.
     * Menyiapkan pengelompokan stok per outlet agar tampilan stok langsung
     * dapat dibaca JavaScript tanpa perlu permintaan tambahan.
     */
    public function index()
    {
        $menu = Menu::query()->orderByDesc('id')->get();
        $outlets = Lokasi::query()->aktif()->where('kategori', '!=', 'Pusat')->orderBy('nama')->get();

        // Peta stok: [kode_outlet][menu_id] => jumlah stok.
        $petaStok = StokOutlet::query()
            ->get()
            ->groupBy('kode_outlet')
            ->map(fn ($baris) => $baris->pluck('stok', 'menu_id')->all())
            ->all();

        // Peta status toko: kode_outlet => status.
        $statusToko = PengaturanToko::petaStatus();

        return view('publik.pesanan.index', [
            'judul' => 'Pesan - DFC Cirebon',
            'menu' => $menu,
            'outlets' => $outlets,
            'petaStok' => $petaStok,
            'statusToko' => $statusToko,
        ]);
    }

    /**
     * Endpoint JSON status seluruh outlet, dipanggil berkala halaman pesanan.
     */
    public function statusOutlet()
    {
        return response()->json(PengaturanToko::petaStatusLengkap());
    }

    /**
     * Halaman konfirmasi pesanan (checkout).
     * Menerima data keranjang dari halaman pesanan.
     */
    public function checkout(Request $request)
    {
        $cartJson = (string) $request->input('cart_data', '');

        // Bila data keranjang kosong, kembali ke halaman pesanan.
        if ($cartJson === '') {
            return redirect()->route('pesanan.index');
        }

        return view('publik.pesanan.checkout', [
            'judul' => 'Checkout - Dexpress',
            'cartJson' => $cartJson,
            'cart' => json_decode($cartJson, true) ?: [],
            'outletNama' => (string) $request->input('outlet_name', ''),
            'outletTelepon' => (string) $request->input('outlet_phone', ''),
            'midtransSiap' => LayananPembayaran::midtransSiap(),
        ]);
    }

    /**
     * Memproses pesanan: menyimpan transaksi lalu mengarahkan ke
     * halaman pembayaran QRIS atau halaman pelacakan pesanan.
     *
     * Harga dan keranjang tidak pernah dipercaya dari browser. Rincian
     * disusun ulang dari basis data, sehingga pengaman yang mengubah total
     * atau menyisipkan teks di formulir hanya akan menghasilkan pesanan
     * dengan harga resmi.
     */
    public function prosesCheckout(Request $request)
    {
        // Metode Midtrans hanya dibuka bila kunci gerbang pembayaran dipasang.
        // Tanpa kunci, pilihan yang ditawarkan ke konsumen harus benar-benar
        // bisa dituntaskan, yaitu tunai atau QRIS outlet.
        $daftarMetode = ['Cash', 'QRIS'];

        if (LayananPembayaran::midtransSiap()) {
            $daftarMetode[] = 'Midtrans';
        }

        $dataValid = $request->validate([
            'cust_name' => ['required', 'string', 'max:150'],
            'cust_phone' => ['required', 'string', 'max:30'],
            'payment' => ['required', 'in:'.implode(',', $daftarMetode)],
            'cart_data' => ['required', 'string', 'max:20000'],
            'outlet_name' => ['required', 'string', 'max:150'],
        ], [
            'payment.in' => 'Metode pembayaran yang dipilih tidak tersedia.',
            'cust_name.required' => 'Nama pemesan wajib diisi.',
            'cust_phone.required' => 'Nomor HP wajib diisi.',
            'cart_data.required' => 'Data keranjang tidak ditemukan.',
            'outlet_name.required' => 'Pilih dulu outlet tempat memesan.',
        ]);

        $butiran = json_decode($dataValid['cart_data'], true);
        $daftarButiran = is_array($butiran) ? $butiran : [];

        Validator::make(
            ['butiran' => array_values($daftarButiran)],
            [
                'butiran' => ['required', 'array', 'min:1', 'max:20'],
                'butiran.*.id' => ['required', 'integer', 'exists:menu,id'],
                'butiran.*.qty' => ['required', 'integer', 'min:1', 'max:50'],
                'butiran.*.catatan' => ['nullable', 'string', 'max:255'],
            ],
            [
                'butiran.min' => 'Keranjangmu masih kosong.',
                'butiran.*.id.exists' => 'Ada menu di keranjangmu yang sudah tidak dijual.',
                'butiran.*.qty.min' => 'Jumlah tiap menu minimal satu porsi.',
                'butiran.*.qty.max' => 'Satu menu maksimal 50 porsi per pesanan.',
            ],
        )->validate();

        // Outlet harus benar-benar terdaftar supaya pesanan bisa ditunjuk
        // ke panel karyawan yang tepat. Tebakan dari nama tidak diterima.
        $lokasi = Lokasi::query()
            ->where('nama', $dataValid['outlet_name'])
            ->whereNotNull('username_admin')
            ->first();

        if ($lokasi === null) {
            throw ValidationException::withMessages([
                'outlet_name' => 'Outlet yang dipilih tidak ditemukan. Silakan pesan lagi.',
            ]);
        }

        $petaMenu = Menu::query()
            ->whereIn('id', array_column($daftarButiran, 'id'))
            ->get()
            ->keyBy('id');

        $rincian = [];
        $totalBayar = 0;

        foreach ($daftarButiran as $baris) {
            $menu = $petaMenu->get((int) $baris['id']);
            $jumlah = (int) $baris['qty'];

            $rincian[] = [
                'id' => (int) $menu->id,
                'nama' => $menu->nama,
                'harga' => (int) $menu->harga,
                'qty' => $jumlah,
                'catatan' => trim((string) ($baris['catatan'] ?? '')),
            ];

            $totalBayar += (int) $menu->harga * $jumlah;
        }

        $pesanan = DB::transaction(function () use ($rincian, $totalBayar, $dataValid, $lokasi): TransaksiPesanan {
            $kodeOutlet = (string) $lokasi->username_admin;

            // Turunkan stok outlet sambil mengunci barisnya. Tanpa kunci,
            // dua pesanan bersamaan dapat sama-sama membaca stok terakhir
            // dan keduanya lolos pemeriksaan.
            foreach ($rincian as $butiranPesanan) {
                $stok = StokOutlet::query()
                    ->where('menu_id', $butiranPesanan['id'])
                    ->where('kode_outlet', $kodeOutlet)
                    ->lockForUpdate()
                    ->first();

                if ($stok === null) {
                    continue;
                }

                if ((int) $stok->stok < $butiranPesanan['qty']) {
                    throw ValidationException::withMessages([
                        'cart_data' => 'Stok '.$butiranPesanan['nama'].' tinggal '.$stok->stok.' porsi di '.$lokasi->nama.'.',
                    ]);
                }

                $stok->decrement('stok', $butiranPesanan['qty']);
            }

            $pesanan = TransaksiPesanan::query()->create([
                'order_id' => $this->buatOrderId(),
                'nama_pemesan' => $dataValid['cust_name'],
                'no_hp' => $dataValid['cust_phone'],
                'kode_outlet' => $kodeOutlet,
                'total_bayar' => $totalBayar,
                'metode_bayar' => $dataValid['payment'],
                'detail_pesanan' => json_encode($rincian, JSON_UNESCAPED_UNICODE),
                'status_pesanan' => 'Menunggu Konfirmasi',
            ]);

            LogAktivitas::catat(
                'konsumen',
                'Pesanan Baru',
                'Pesanan '.$pesanan->order_id.' senilai Rp'.$totalBayar.' untuk outlet '.$kodeOutlet.'.',
                'publik',
            );

            return $pesanan;
        });

        // Setiap pesanan lahir bersama satu catatan pembayaran. Catatan ini
        // yang nanti dipakai verifikasi pedagang dan rekonsiliasi, bukan kolom
        // metode bayar pada pesanan saja.
        $kanal = $dataValid['payment'] === 'Midtrans' ? 'midtrans' : 'manual';
        $this->pembayaran->catat($pesanan, $kanal);

        // Pedagang diberi tahu begitu ada pesanan masuk. Tanpa gateway WhatsApp
        // terpasang, isinya tersimpan sebagai tautan kirim di panel.
        $this->notifikasi->pesananBaru($pesanan);

        // Metode Midtrans: arahkan ke halaman Snap agar konsumen bisa memilih
        // metode pembayaran yang aktif dan membuka ulang transaksi yang sama.
        if ($dataValid['payment'] === 'Midtrans') {
            return redirect()->route('pesanan.midtrans', [
                'orderId' => $pesanan->order_id,
                'phone_key' => $dataValid['cust_phone'],
            ]);
        }

        // Arahkan ke halaman pembayaran QRIS atau pelacakan sesuai metode.
        if ($dataValid['payment'] === 'QRIS') {
            return redirect()->route('pesanan.qris', [
                'orderId' => $pesanan->order_id,
                'phone_key' => $dataValid['cust_phone'],
            ]);
        }

        return redirect()->route('tracking.detail', [
            'id' => $pesanan->order_id,
            'source' => 'checkout',
            'phone_key' => $dataValid['cust_phone'],
        ]);
    }

    /**
     * Kode pesanan yang tidak bisa ditebak.
     *
     * Sistem native memakai empat karakter terakhir uniqid(), yang hanya
     * turunan jam mikrosekon sehingga ruang pencariannya kecil dan dapat
     * disusun ulang oleh pihak luar. Di sini sebagian besar entropi diambil
     * dari generator angka acak kriptografis.
     */
    private function buatOrderId(): string
    {
        $tanggalPesan = now();

        do {
            $orderId = 'DFC-'.$tanggalPesan->format('dmy').'-'.strtoupper(Str::random(10));
        } while (TransaksiPesanan::query()->where('order_id', $orderId)->exists());

        return $orderId;
    }

    /**
     * Halaman pembayaran Midtrans Snap.
     *
     * Snap Token diambil dari catatan pembayaran yang tersimpan bila masih
     * menunggu pembayaran, sehingga transaksi yang sama dapat dibuka kembali.
     */
    public function midtrans(string $orderId, Request $request)
    {
        $pesanan = TransaksiPesanan::query()->where('order_id', $orderId)->first();

        if (! $pesanan) {
            abort(404, 'Pesanan tidak ditemukan.');
        }

        $nomorDibawa = (string) $request->query('phone_key', '');

        if (! $pesanan->cocokDenganNomor($nomorDibawa)) {
            abort(403, 'Nomor HP tidak cocok dengan pesanan ini.');
        }

        $catatanBayar = $this->pembayaran->catat($pesanan, 'midtrans', 'Midtrans');
        $gerbang = null;

        if ($catatanBayar->status !== TransaksiPembayaran::LUNAS) {
            $gerbang = $this->pembayaran->tautanMidtrans($pesanan);
            $catatanBayar->refresh();
        }

        return view('publik.pesanan.midtrans', [
            'judul' => 'Pembayaran Midtrans - '.$orderId,
            'pesanan' => $pesanan,
            'pembayaran' => $catatanBayar,
            'snapToken' => (string) ($gerbang['token'] ?? $catatanBayar->snap_token ?? ''),
            'snapRedirectUrl' => (string) ($gerbang['url'] ?? $catatanBayar->snap_redirect_url ?? ''),
            'snapJsUrl' => LayananPembayaran::urlSnapJs(),
            'clientKey' => (string) config('dfc.midtrans.client_key'),
            'isSandbox' => (bool) config('dfc.midtrans.sandbox'),
            'phoneKey' => $nomorDibawa,
        ]);
    }

    /**
     * Halaman instruksi pembayaran QRIS.
     */
    public function qris(string $orderId, Request $request)
    {
        $pesanan = TransaksiPesanan::query()->where('order_id', $orderId)->first();

        // Bila pesanan tidak ada, hentikan dengan pesan jelas.
        if (! $pesanan) {
            abort(404, 'Pesanan tidak ditemukan.');
        }

        $nomorDibawa = (string) $request->query('phone_key', '');

        // Halaman ini memuat nomor HP pemesan, jadi kepemilikan pesanan harus
        // dibuktikan dengan nomor tersebut, bukan hanya dengan nomor pesanan.
        if (! $pesanan->cocokDenganNomor($nomorDibawa)) {
            abort(403, 'Nomor HP tidak cocok dengan pesanan ini.');
        }

        // Kode QR yang dipindai konsumen adalah milik outlet yang menggarap
        // pesanannya, bukan satu gambar umum. Outlet yang belum memasang
        // kodenya diarahkan ke kasir lewat halaman.
        $outlet = Lokasi::query()
            ->where('username_admin', (string) $pesanan->kode_outlet)
            ->first();

        return view('publik.pesanan.qris', [
            'judul' => 'Pembayaran QRIS - '.$orderId,
            'pesanan' => $pesanan,
            'namaOutlet' => (string) ($outlet?->nama ?? $pesanan->kode_outlet),
            'gambarQris' => $outlet?->url_qris,
            // Nomor yang dikembalikan ke halaman berikutnya adalah nomor yang
            // dibawa pengunjung sendiri, bukan salinan dari basis data.
            'phoneKey' => $nomorDibawa,
        ]);
    }

    /**
     * Halaman cetak struk pesanan.
     */
    public function struk(string $orderId, Request $request)
    {
        $pesanan = TransaksiPesanan::query()->where('order_id', $orderId)->first();

        // Bila pesanan tidak ada, hentikan dengan pesan jelas.
        if (! $pesanan) {
            abort(404, 'Pesanan tidak valid.');
        }

        if (! $pesanan->cocokDenganNomor((string) $request->query('phone_key', ''))) {
            abort(403, 'Nomor HP tidak cocok dengan pesanan ini.');
        }

        return view('publik.pesanan.struk', [
            'judul' => 'Struk Pembelian #'.$orderId,
            'pesanan' => $pesanan,
            'items' => $pesanan->items,
        ]);
    }
}
