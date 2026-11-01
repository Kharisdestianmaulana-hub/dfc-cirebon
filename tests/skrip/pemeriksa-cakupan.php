<?php

/*
|--------------------------------------------------------------------------
| Pemeriksa Cakupan Penuh Halaman
|--------------------------------------------------------------------------
| Merender setiap halaman GET pada kelima wilayah memakai sesi peran masing-
| masing, lalu melaporkan status HTTP dan galat yang muncul. Berkas ini
| dipakai untuk membuktikan tidak ada halaman yang mati setelah migrasi.
|
| Jalankan: php tests/skrip/pemeriksa-cakupan.php
*/

putenv('APP_ENV=local');
putenv('APP_DEBUG=true');

require dirname(__DIR__, 2) . '/vendor/autoload.php';
$app = require_once dirname(__DIR__, 2) . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);

$lolos = 0;
$bermasalah = 0;
$catatanGalat = [];

/**
 * Render satu URI memakai sesi peran yang sudah dimasukkan lebih dulu.
 *
 * @param  array<string, mixed>  $dataSesi
 */
function renderHalaman(
    $kernel,
    string $peran,
    string $uri,
    ?string $guard,
    ?object $pengguna,
    array $dataSesi = [],
    bool $bolehLompat = false,
): void {
    global $lolos, $bermasalah, $catatanGalat;

    if ($guard !== null && $pengguna !== null) {
        auth()->guard($guard)->setUser($pengguna);
    } else {
        auth()->forgetGuards();
    }

    $store = app('session.store');
    $store->start();
    foreach ($dataSesi as $kunci => $nilai) {
        $store->put($kunci, $nilai);
    }

    $permintaan = Illuminate\Http\Request::create($uri, 'GET');
    $permintaan->setLaravelSession($store);

    try {
        $respons = $kernel->handle($permintaan);
        $status = $respons->getStatusCode();

        if ($status === 200) {
            $lolos++;
            echo "  OK   [$status] " . str_pad($peran, 7) . " $uri\n";
        } elseif ($status >= 300 && $status < 400 && $bolehLompat) {
            // Sebagian alamat memang dirancang sebagai pengalih, misalnya
            // /tracking yang melempar ke /tracking/riwayat. Lompatan jenis
            // ini bukan kegagalan, jadi tetap dihitung lolos.
            $lolos++;
            $arah = $respons->headers->get('Location');
            echo "  OK   [$status] " . str_pad($peran, 7) . " $uri" . ($arah ? " -> $arah" : '') . " (pengalih bawaan)\n";
        } else {
            $bermasalah++;
            $arah = $respons->headers->get('Location');
            echo "  WARN [$status] " . str_pad($peran, 7) . " $uri" . ($arah ? " -> $arah" : '') . "\n";
        }

        $respons->setContent('');
    } catch (Throwable $galat) {
        $bermasalah++;
        echo "  GAGAL         " . str_pad($peran, 7) . " $uri\n";
        echo "        " . get_class($galat) . ': ' . $galat->getMessage() . "\n";
        echo "        " . $galat->getFile() . ':' . $galat->getLine() . "\n";
        $catatanGalat[] = $peran . ' ' . $uri . ' -> ' . $galat->getMessage();
    }
}

$adminGudang = App\Models\AdminGudang::query()->first();
$adminOutlet = App\Models\AdminOutlet::query()->first();
$akunMitra = App\Models\AkunMitra::query()->first();
$akunOwner = App\Models\AkunOwner::query()->first();
$pesananSelesai = App\Models\TransaksiPesanan::query()->where('status_pesanan', 'Selesai')->first();
$pesananAktif = App\Models\TransaksiPesanan::query()->where('status_pesanan', '!=', 'Selesai')->first();
$nomorPesanan = $pesananSelesai?->no_hp ?? $pesananAktif?->no_hp ?? '081234567890';
$satuLokasi = App\Models\Lokasi::query()->first();
$satuMenu = App\Models\Menu::query()->first();

echo "\n== Wilayah Publik ==\n";
renderHalaman($kernel, 'publik', '/', null, null);
renderHalaman($kernel, 'publik', '/menu', null, null);
renderHalaman($kernel, 'publik', '/lokasi', null, null);
renderHalaman($kernel, 'publik', '/profil', null, null);
renderHalaman($kernel, 'publik', '/kemitraan', null, null);
renderHalaman($kernel, 'publik', '/pesanan', null, null);
renderHalaman($kernel, 'publik', '/pesanan/status-outlet', null, null);
renderHalaman($kernel, 'publik', '/tracking', null, null, [], true);
renderHalaman($kernel, 'publik', '/tracking/riwayat', null, null);
renderHalaman($kernel, 'publik', '/tracking/riwayat?no_hp=' . $nomorPesanan . '&cari=1', null, null);

if ($pesananAktif) {
    renderHalaman($kernel, 'publik', '/tracking/detail?id=' . $pesananAktif->order_id . '&phone_key=' . urlencode((string) $pesananAktif->no_hp), null, null);
    renderHalaman($kernel, 'publik', '/pesanan/qris/' . $pesananAktif->order_id . '?phone_key=' . urlencode((string) $pesananAktif->no_hp), null, null);
}
if ($pesananSelesai) {
    renderHalaman($kernel, 'publik', '/tracking/detail?id=' . $pesananSelesai->order_id . '&phone_key=' . urlencode((string) $pesananSelesai->no_hp), null, null);
    renderHalaman($kernel, 'publik', '/pesanan/struk/' . $pesananSelesai->order_id . '?phone_key=' . urlencode((string) $pesananSelesai->no_hp), null, null);
}

echo "\n== Wilayah Gudang ==\n";
renderHalaman($kernel, 'gudang', '/gudang', 'gudang', $adminGudang);
renderHalaman($kernel, 'gudang', '/gudang/riwayat', 'gudang', $adminGudang);

echo "\n== Wilayah Outlet ==\n";
renderHalaman($kernel, 'outlet', '/outlet', 'outlet', $adminOutlet);
renderHalaman($kernel, 'outlet', '/outlet/pesanan-masuk', 'outlet', $adminOutlet);
renderHalaman($kernel, 'outlet', '/outlet/laporan', 'outlet', $adminOutlet);
renderHalaman($kernel, 'outlet', '/outlet/riwayat-request', 'outlet', $adminOutlet);

echo "\n== Wilayah Mitra ==\n";
renderHalaman($kernel, 'mitra', '/mitra', 'mitra', $akunMitra);
renderHalaman($kernel, 'mitra', '/mitra/cek-stok', 'mitra', $akunMitra);

echo "\n== Wilayah Owner ==\n";
$halamanOwner = [
    '/owner',
    '/owner/menu',
    '/owner/lokasi',
    '/owner/outlet-karyawan',
    '/owner/stok-gudang',
    '/owner/request-stok',
    '/owner/atur-gudang',
    '/owner/laporan-full',
    '/owner/riwayat-penjualan',
    '/owner/log-aktivitas',
    '/owner/profil',
    '/owner/kemitraan',
    '/owner/akun-mitra',
];
foreach ($halamanOwner as $uri) {
    renderHalaman($kernel, 'owner', $uri, 'owner', $akunOwner);
}

if ($satuMenu) {
    renderHalaman($kernel, 'owner', '/owner/menu/form/' . $satuMenu->id, 'owner', $akunOwner);
}
if ($satuLokasi) {
    renderHalaman($kernel, 'owner', '/owner/lokasi/form/' . $satuLokasi->id, 'owner', $akunOwner);
}

echo "\n----------------------------------------\n";
echo "Halaman normal : $lolos\n";
echo "Halaman bermasalah: $bermasalah\n";
if ($catatanGalat !== []) {
    echo "\nDaftar galat:\n";
    foreach ($catatanGalat as $baris) {
        echo ' - ' . $baris . "\n";
    }
}
echo "\n";
