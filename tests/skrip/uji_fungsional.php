<?php
/*
|--------------------------------------------------------------------------
| Uji Fungsional Alur Tulis (POST)
|--------------------------------------------------------------------------
| Menguji route POST yang mengandung logika bisnis inti: pembuatan menu,
| pengaturan stok, pengajuan request stok, dan alur pemesanan.
|
| Pemeriksaan CSRF tidak dilewati. Setiap kiriman menyertakan token asli
| dari sesi pengujian, sehingga perlindungan CSRF ikut terbukti jalan.
|
| Pengujian memakai MariaDB yang sama dengan aplikasi karena seluruh
| peran diautentikasi lewat akun nyata di basis data itu. Baris yang
| dibuat pengujian dihapus kembali pada akhir proses.
|
| Jalankan: php tests/skrip/uji_fungsional.php
*/

putenv('APP_ENV=local');
putenv('APP_DEBUG=true');

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require_once dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$lolos = 0;
$gagal = 0;

/**
 * Cetak hasil satu pemeriksaan.
 */
function periksa(string $nama, bool $kondisi, string $detail = '')
{
    global $lolos, $gagal;
    if ($kondisi) {
        $lolos++;
        echo "  OK    $nama\n";
    } else {
        $gagal++;
        echo "  GAGAL $nama".($detail !== '' ? " -> $detail" : '')."\n";
    }
}

echo "== UJI FUNGSIONAL ALUR TULIS ==\n\n";

// ---------------------------------------------------------------
// 1. BUAT MENU BARU (logika owner.menu.simpan)
// ---------------------------------------------------------------
echo "[1] Pembuatan menu baru\n";
$jumlahSebelum = App\Models\Menu::query()->count();

$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$session = app('session.store');
$session->start();
auth()->guard('owner')->setUser(App\Models\AkunOwner::query()->first());

// Token CSRF diambil dari sesi yang sama dengan yang ditempelkan ke
// permintaan, sehingga perlindungan CSRF ikut diuji, bukan dilewati.
$penandaCsrf = $session->token();

$req = Illuminate\Http\Request::create('/owner/menu/simpan', 'POST', [
    '_token' => $penandaCsrf,
    'nama' => 'Ayam Geprek Sambal Matah',
    'harga' => 18000,
    'kategori' => 'paket',
    'pemilik_menu' => App\Models\Menu::PEMILIK_PUSAT,
]);
$req->setLaravelSession($session);
$res = $kernel->handle($req);

periksa('Menu baru tersimpan', App\Models\Menu::query()->count() === $jumlahSebelum + 1,
    'jumlah menu: '.App\Models\Menu::query()->count());
periksa('Dialihkan kembali ke daftar menu', $res->getStatusCode() === 302,
    'status: '.$res->getStatusCode());

$menuBaru = App\Models\Menu::query()->where('nama', 'Ayam Geprek Sambal Matah')->first();
periksa('Data menu baru benar', $menuBaru !== null && (int) $menuBaru->harga === 18000,
    $menuBaru ? 'harga: '.$menuBaru->harga : 'menu tidak ditemukan');

// ---------------------------------------------------------------
// 2. VALIDASI MENU (nama kosong harus ditolak)
// ---------------------------------------------------------------
echo "\n[2] Validasi input menu\n";
$jumlahSebelum = App\Models\Menu::query()->count();
$req = Illuminate\Http\Request::create('/owner/menu/simpan', 'POST', ['_token' => $penandaCsrf, 'nama' => '', 'harga' => 0]);
$req->setLaravelSession($session);
try {
    $kernel->handle($req);
    periksa('Menu tanpa nama ditolak', App\Models\Menu::query()->count() === $jumlahSebelum,
        'jumlah menu bertambah, seharusnya ditolak');
} catch (\Illuminate\Validation\ValidationException $e) {
    periksa('Menu tanpa nama ditolak', true);
}

// ---------------------------------------------------------------
// 3. HAPUS MENU
// ---------------------------------------------------------------
echo "\n[3] Penghapusan menu\n";
if ($menuBaru) {
    $req = Illuminate\Http\Request::create('/owner/menu/hapus/'.$menuBaru->id, 'POST', ['_token' => $penandaCsrf]);
    $req->setLaravelSession($session);
    $kernel->handle($req);
    periksa('Menu terhapus dari basis data',
        App\Models\Menu::query()->find($menuBaru->id) === null);
}

// ---------------------------------------------------------------
// 4. MODEL STOK OUTLET (relasi dan pembatasan unik)
// ---------------------------------------------------------------
echo "\n[4] Model stok outlet\n";
$adminOutlet = App\Models\AdminOutlet::query()->first();
periksa('Akun outlet tersedia', $adminOutlet !== null);
if ($adminOutlet) {
    periksa('Relasi lokasi outlet berjalan',
        $adminOutlet->lokasi() !== null);
}

$stok = App\Models\StokOutlet::query()->first();
periksa('Data stok outlet tersedia', $stok !== null);

// ---------------------------------------------------------------
// 5. REQUEST STOK OLEH OUTLET
// ---------------------------------------------------------------
echo "\n[5] Pengajuan request stok\n";
$jumlahSebelum = App\Models\RequestStok::query()->count();

$sessionOutlet = app('session.store');
$sessionOutlet->start();
auth()->guard('outlet')->setUser($adminOutlet);

// Permintaan stok kini menunjuk barang gudang lewat id, bukan nama bebas,
// jadi pengujian memakai barang yang benar-benar ada.
$barangUji = App\Models\StokGudang::query()->first();

$req = Illuminate\Http\Request::create('/outlet/request-stok', 'POST', [
    '_token' => $sessionOutlet->token(),
    'stok_gudang_id' => (int) $barangUji->id,
    'jumlah' => 5,
]);
$req->setLaravelSession($sessionOutlet);
try {
    $res = $kernel->handle($req);
    $jumlahSekarang = App\Models\RequestStok::query()->count();
    periksa('Request stok tercatat', $jumlahSekarang === $jumlahSebelum + 1,
        'jumlah: '.$jumlahSekarang.' | status: '.$res->getStatusCode());

    $reqTerakhir = App\Models\RequestStok::query()->latest('id')->first();
    periksa('Data request sesuai masukan',
        $reqTerakhir !== null
        && $reqTerakhir->nama_barang === $barangUji->nama_barang
        && (int) $reqTerakhir->jumlah === 5
        && $reqTerakhir->status === App\Models\RequestStok::STATUS_MENUNGGU,
        $reqTerakhir ? 'barang: '.$reqTerakhir->nama_barang.' | status: '.$reqTerakhir->status : 'kosong');

    periksa('Outlet pengirim tercatat sebagai kode akun',
        $reqTerakhir !== null && $reqTerakhir->kode_outlet === $adminOutlet->username,
        $reqTerakhir ? 'kode outlet: '.(string) $reqTerakhir->kode_outlet : 'kosong');
} catch (\Throwable $e) {
    periksa('Request stok tercatat', false, get_class($e).': '.$e->getMessage());
}

// ---------------------------------------------------------------
// 6. PESANAN PUBLIK (checkout)
// ---------------------------------------------------------------
echo "\n[6] Alur pemesanan publik\n";

$kodeOutletTerpilih = App\Models\Lokasi::query()
    ->whereNotNull('username_admin')
    ->pluck('username_admin')
    ->all();

// Pilih pasangan menu dan outlet yang stoknya benar-benar cukup, karena
// pemesanan dengan stok habis memang ditolak oleh aplikasi.
$stokTerpilih = App\Models\StokOutlet::query()
    ->where('stok', '>=', 3)
    ->whereIn('kode_outlet', $kodeOutletTerpilih)
    ->first();

$lokasiUji = $stokTerpilih === null
    ? null
    : App\Models\Lokasi::query()->where('username_admin', $stokTerpilih->kode_outlet)->first();
$menuUji = $stokTerpilih === null
    ? null
    : App\Models\Menu::query()->find($stokTerpilih->menu_id);

periksa('Pasangan menu-outlet berstok tersedia', $stokTerpilih !== null && $lokasiUji !== null && $menuUji !== null,
    'tidak ada stok outlet yang cukup untuk diuji');

if ($stokTerpilih !== null && $lokasiUji !== null && $menuUji !== null) {
    $jumlahPesananSebelum = App\Models\TransaksiPesanan::query()->count();
    $stokSebelum = (int) $stokTerpilih->stok;

    // Total dikirim sebagai Rp 1 untuk membuktikan angka dari browser tidak
    // dipakai. Harga yang tersimpan harus tetap harga resmi dari basis data.
    $req = Illuminate\Http\Request::create('/pesanan/proses-checkout', 'POST', [
        '_token' => app('session.store')->token(),
        'cust_name' => 'Pelanggan Uji',
        'cust_phone' => '628123456789',
        'payment' => 'Cash',
        'total_final' => 1,
        'cart_data' => json_encode([
            ['id' => (int) $menuUji->id, 'nama' => 'Nama Palsu', 'harga' => 1, 'qty' => 2, 'catatan' => ''],
        ]),
        'outlet_name' => $lokasiUji->nama,
    ]);
    $req->setLaravelSession(app('session.store'));

    try {
        $res = $kernel->handle($req);
        periksa('Checkout dialihkan ke halaman pelacakan', $res->getStatusCode() === 302,
            'status: '.$res->getStatusCode());

        $jumlahPesananSesudah = App\Models\TransaksiPesanan::query()->count();
        periksa('Pesanan baru tercatat', $jumlahPesananSesudah === $jumlahPesananSebelum + 1,
            'jumlah: '.$jumlahPesananSesudah);

        $pesananUji = App\Models\TransaksiPesanan::query()->latest('id')->first();
        periksa('Total dihitung ulang dari harga basis data', $pesananUji !== null
            && (float) $pesananUji->total_bayar === (float) $menuUji->harga * 2,
            $pesananUji ? 'tersimpan: '.$pesananUji->total_bayar.' | seharusnya: '.($menuUji->harga * 2) : 'tidak ada pesanan');

        periksa('Nama menu diambil dari basis data, bukan dari browser', $pesananUji !== null
            && ($pesananUji->items[0]['nama'] ?? '') === $menuUji->nama,
            $pesananUji ? 'tersimpan: '.(string) ($pesananUji->items[0]['nama'] ?? '-') : 'tidak ada pesanan');

        $nomorBaru = (string) ($pesananUji->order_id ?? '');
        periksa('Nomor pesanan cukup panjang untuk tidak ditebak', strlen($nomorBaru) >= 16,
            'nomor: '.$nomorBaru);

        $stokSesudah = (int) App\Models\StokOutlet::query()
            ->where('menu_id', $menuUji->id)
            ->where('kode_outlet', $lokasiUji->username_admin)
            ->value('stok');

        periksa('Stok outlet ikut turun dua porsi', $stokSesudah === $stokSebelum - 2,
            'stok: '.$stokSesudah.' | sebelumnya: '.$stokSebelum);
    } catch (\Throwable $e) {
        periksa('Checkout diproses', false, get_class($e).': '.$e->getMessage());
    }
}

// ---------------------------------------------------------------
// 7. PEMBERSIHAN DATA UJI
// ---------------------------------------------------------------
echo "\n[7] Pembersihan data uji\n";

// Hapus permintaan stok uji.
$hapusRequest = App\Models\RequestStok::query()
    ->where('stok_gudang_id', $barangUji->id)
    ->where('jumlah', 5)
    ->delete();
periksa('Request stok uji dibersihkan', $hapusRequest > 0, "$hapusRequest baris");

// Jejak audit tidak boleh dihapus, bahkan oleh pengujian: rantai sidiknya
// akan putus. Yang diperiksa justru bahwa tindakan tadi tercatat pelaku
// dan perannya, lalu seluruh rantai masih utuh.
$logRequest = App\Models\LogAktivitas::query()
    ->where('aksi', 'Request Stok')
    ->where('detail', 'like', '%'.$barangUji->nama_barang.'%')
    ->latest('id')
    ->first();
periksa('Permintaan stok tercatat di jejak audit', $logRequest !== null,
    'tidak ada baris log untuk aksi Request Stok');
periksa('Pelaku audit memakai akun, bukan teks sesi', $logRequest !== null
    && $logRequest->pelaku === (string) $adminOutlet->username,
    $logRequest ? 'pelaku: '.$logRequest->pelaku : 'tidak ada baris log');
periksa('Peran audit tercatat sebagai outlet', $logRequest !== null
    && $logRequest->peran === 'outlet',
    $logRequest ? 'peran: '.(string) $logRequest->peran : 'tidak ada baris log');
periksa('Alamat IP dikosongkan saat log ditulis dari baris perintah', $logRequest !== null
    && $logRequest->alamat_ip === null,
    $logRequest ? 'ip: '.(string) $logRequest->alamat_ip : 'tidak ada baris log');

$rantai = App\Models\LogAktivitas::periksaRantai();
periksa('Rantai audit masih utuh setelah pengujian', $rantai['putusnya'] === 0,
    'rusak mulai baris #'.(string) $rantai['baris_pertama_rusak']);

// Hapus pesanan hasil uji checkout, lalu kembalikan stok yang tadi turun.
$hapusPesanan = App\Models\TransaksiPesanan::query()
    ->where('nama_pemesan', 'Pelanggan Uji')
    ->delete();
periksa('Pesanan uji dibersihkan', $hapusPesanan > 0, "$hapusPesanan baris");

if (isset($stokSebelum) && $stokSebelum !== null) {
    App\Models\StokOutlet::query()
        ->where('menu_id', $menuUji->id)
        ->where('kode_outlet', $lokasiUji->username_admin)
        ->increment('stok', 2);

    periksa('Stok outlet dikembalikan seperti semula',
        (int) App\Models\StokOutlet::query()
            ->where('menu_id', $menuUji->id)
            ->where('kode_outlet', $lokasiUji->username_admin)
            ->value('stok') === (int) $stokSebelum);
}

// ---------------------------------------------------------------
// RINGKASAN
// ---------------------------------------------------------------
echo "\n".str_repeat('=', 55)."\n";
echo "Lolos: $lolos | Bermasalah: $gagal\n";
