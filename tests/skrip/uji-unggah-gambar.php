<?php

/*
|--------------------------------------------------------------------------
| Uji Ketahanan Unggah Gambar
|--------------------------------------------------------------------------
| Membuktikan dua lapis penjagaan pada unggahan gambar:
| 1. simpanGambarPublik() mengambil ekstensi dari ISI berkas, bukan dari nama
|    kiriman pengunggah, sehingga berkas berkedok tidak pernah tersimpan
|    dengan akhiran yang bisa dieksekusi peladen.
| 2. lokasiSimpan() menolak berkas cacat lewat validasi, membaca nama gambar
|    lama dari basis data, dan tidak menerima kolom privat hasil pemassalan.
|
| Jalankan: php tests/skrip/uji-unggah-gambar.php
*/

putenv('APP_ENV=local');
putenv('APP_DEBUG=true');

require dirname(__DIR__, 2) . '/vendor/autoload.php';
$app = require_once dirname(__DIR__, 2) . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\OwnerController;
use App\Models\Lokasi;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

$lolos = 0;
$gagal = 0;

function cek(string $label, bool $hasil, string $bukti = ''): void
{
    global $lolos, $gagal;

    if ($hasil) {
        $lolos++;
        echo "OK   {$label}\n";
    } else {
        $gagal++;
        echo "BAD  {$label}\n";
    }

    if ($bukti !== '') {
        echo "     -> {$bukti}\n";
    }
}

// Direktori kerja sementara untuk meniru berkas kiriman browser.
$dirSementara = storage_path('uji-unggah');

if (! is_dir($dirSementara)) {
    mkdir($dirSementara, 0775, true);
}

/**
 * Menyalin muatan uji ke berkas temporer lalu membungkusnya sebagai hasil unggah.
 */
function buatBerkasUji(string $dirSementara, string $isi, string $namaKlien): UploadedFile
{
    $pathFisik = $dirSementara . '/fisik-' . bin2hex(random_bytes(4));
    file_put_contents($pathFisik, $isi);

    return new UploadedFile($pathFisik, $namaKlien, null, UPLOAD_ERR_OK, true);
}

$pngAsli = file_get_contents(public_path('assets/img/owner/1766537225_Nasi.png'));
$muatanPhp = '<?php echo "bukti unggahan cacat"; ?>';

$controller = $app->make(OwnerController::class);
$refleksi = new ReflectionMethod(OwnerController::class, 'simpanGambarPublik');
$refleksi->setAccessible(true);

/**
 * Memanggil helper privat unggah beserta berkas uji pada indeks tertentu.
 *
 * @param  array<int, UploadedFile>  $berkasTersimpan
 */
function panggilUnggah($refleksi, $controller, UploadedFile $berkas, string $folder, string $awalan, array &$berkasTersimpan): ?string
{
    $nama = $refleksi->invoke($controller, $berkas, $folder, $awalan);

    if ($nama !== null) {
        $berkasTersimpan[] = public_path('assets/img/' . $folder . '/' . $nama);
    }

    return $nama;
}

echo "== Lapis 1: helper simpanGambarPublik ==\n";

$tersimpanLapis1 = [];

try {
    // Kasus 1: PNG sah dengan nama wajar.
    $berkasPng = buatBerkasUji($dirSementara, $pngAsli, 'qris.png');
    $hasilPng = panggilUnggah($refleksi, $controller, $berkasPng, 'qris', 'qris_', $tersimpanLapis1);
    $namaAcak = $hasilPng !== null && preg_match('/^qris_[0-9a-f]{16}\.png$/', $hasilPng) === 1;

    cek('PNG sah diterima dan diberi nama acak', $namaAcak, (string) $hasilPng);
    cek('Berkas benar-benar ada di folder publik', $hasilPng !== null && is_file(public_path('assets/img/qris/' . $hasilPng)));

    // Kasus 2: muatan PHP diberi nama berkas gambar.
    $berkasPhpBerkedokPng = buatBerkasUji($dirSementara, $muatanPhp, 'qris.png');
    $hasilPhpBerkedok = panggilUnggah($refleksi, $controller, $berkasPhpBerkedokPng, 'qris', 'qris_', $tersimpanLapis1);
    cek('Muatan PHP berkedok qris.png ditolak', $hasilPhpBerkedok === null, 'ekstensi dibaca dari isi berkas, bukan dari nama');

    // Kasus 3: muatan PHP dengan akhiran .php.
    $berkasPhpTerang = buatBerkasUji($dirSementara, $muatanPhp, 'shell.php');
    $hasilPhpTerang = panggilUnggah($refleksi, $controller, $berkasPhpTerang, 'qris', 'qris_', $tersimpanLapis1);
    cek('Berkas shell.php ditolak', $hasilPhpTerang === null);

    // Kasus 4: PNG asli dikirim dengan nama shell.php.
    $berkasPngNamaPhp = buatBerkasUji($dirSementara, $pngAsli, 'shell.php');
    $hasilPngNamaPhp = panggilUnggah($refleksi, $controller, $berkasPngNamaPhp, 'qris', 'qris_', $tersimpanLapis1);
    $tidakPernahPhp = $hasilPngNamaPhp !== null && ! str_ends_with($hasilPngNamaPhp, '.php');

    cek('Isi PNG tetap disimpan walau nama klien shell.php', $tidakPernahPhp, (string) $hasilPngNamaPhp);
    cek('Nama hasil tidak mengandung titik ganda', $hasilPngNamaPhp !== null && substr_count($hasilPngNamaPhp, '.') === 1);
} finally {
    foreach ($tersimpanLapis1 as $path) {
        if (is_file($path)) {
            unlink($path);
        }
    }

    foreach (glob($dirSementara . '/fisik-*') ?: [] as $path) {
        unlink($path);
    }
}

echo "\n== Lapis 2: alur lokasiSimpan ==\n";

$store = app('session.store');
$store->start();

$idUji = null;
$tersimpanLapis2 = [];

try {
    $berkasQris = buatBerkasUji($dirSementara, $pngAsli, 'bukti-transfer.png');

    $permintaan = Request::create('/owner/lokasi/simpan', 'POST', [
        'nama' => 'Uji Unggah QRIS',
        'alamat' => 'Alamat uji sementara',
        'kategori' => 'Mitra',
        'latitude' => '',
        'longitude' => '',
        'map_query' => 'Alun-alun Uji Cirebon',
        'username_admin' => 'peretas',
        'mitra_username' => 'peretas',
    ]);
    $permintaan->setLaravelSession($store);
    $permintaan->headers->set('referer', 'http://localhost/owner/lokasi');
    $permintaan->files->set('qris', $berkasQris);

    $respons = $controller->lokasiSimpan($permintaan);
    $idUji = Lokasi::query()->where('nama', 'Uji Unggah QRIS')->value('id');
    $lokasiUji = $idUji ? Lokasi::query()->find($idUji) : null;

    $qris = (string) ($lokasiUji->qris_image ?? '');
    cek('Unggahan QRIS tersimpan pada basis data', preg_match('/^qris_[0-9a-f]{16}\.png$/', $qris) === 1, $qris);

    if ($qris !== '' && is_file(public_path('assets/img/qris/' . $qris))) {
        $tersimpanLapis2[] = public_path('assets/img/qris/' . $qris);
    }

    cek('Kolom privat tidak bisa diisi lewat pemassalan', $lokasiUji && $lokasiUji->username_admin === null && $lokasiUji->mitra_username === null);
    cek('Koordinat kosong menjadi null, bukan string kosong', $lokasiUji && $lokasiUji->latitude === null && $lokasiUji->longitude === null);
    cek('Tautan arah memakai teks pencarian peta', $lokasiUji && str_starts_with((string) $lokasiUji->tautan_arah, 'https://www.google.com/maps/search/?api=1&query='));
    cek('Pengisian ulang lokasi diarahkan sebagai berhasil', $respons->getStatusCode() === 302);

    // Penggantian gambar: berkas lama harus terhapus, tidak menjadi yatim.
    $berkasQrisBaru = buatBerkasUji($dirSementara, $pngAsli, 'qris-ganti.png');
    $pathLama = public_path('assets/img/qris/' . $qris);

    $permintaanGanti = Request::create('/owner/lokasi/simpan', 'POST', [
        'id' => (string) $idUji,
        'nama' => 'Uji Unggah QRIS',
        'alamat' => 'Alamat uji sementara',
        'kategori' => 'Mitra',
        'map_query' => 'Alun-alun Uji Cirebon',
    ]);
    $permintaanGanti->setLaravelSession($store);
    $permintaanGanti->headers->set('referer', 'http://localhost/owner/lokasi');
    $permintaanGanti->files->set('qris', $berkasQrisBaru);

    $controller->lokasiSimpan($permintaanGanti);

    $qrisBaru = (string) Lokasi::query()->whereKey($idUji)->value('qris_image');
    $tersimpanLapis2[] = public_path('assets/img/qris/' . $qrisBaru);

    cek('Ganti QRIS memakai berkas baru', $qrisBaru !== '' && $qrisBaru !== $qris, $qrisBaru);
    cek('Berkas QRIS lama ikut dihapus', ! is_file($pathLama));

    // Nama berkas kiriman palsu tidak dipakai untuk menghapus berkas milik orang lain.
    $permintaanPalsu = Request::create('/owner/lokasi/simpan', 'POST', [
        'id' => (string) $idUji,
        'nama' => 'Uji Unggah QRIS',
        'alamat' => 'Alamat uji sementara',
        'kategori' => 'Mitra',
        'map_query' => 'Alun-alun Uji Cirebon',
    ]);
    $permintaanPalsu->setLaravelSession($store);
    $permintaanPalsu->headers->set('referer', 'http://localhost/owner/lokasi');

    $controller->lokasiSimpan($permintaanPalsu);

    $qrisTetap = (string) Lokasi::query()->whereKey($idUji)->value('qris_image');
    cek('QRIS bertahan saat tidak ada unggahan baru', $qrisTetap === $qrisBaru && is_file(public_path('assets/img/qris/' . $qrisTetap)));

    // Berkas cacat harus menghasilkan galat validasi, bukan tersimpan.
    $berkasCacat = buatBerkasUji($dirSementara, $muatanPhp, 'qris.png');

    $permintaanCacat = Request::create('/owner/lokasi/simpan', 'POST', [
        'id' => (string) $idUji,
        'nama' => 'Uji Unggah QRIS',
        'alamat' => 'Alamat uji sementara',
        'kategori' => 'Mitra',
        'map_query' => 'Alun-alun Uji Cirebon',
    ]);
    $permintaanCacat->setLaravelSession($store);
    $permintaanCacat->headers->set('referer', 'http://localhost/owner/lokasi');
    $permintaanCacat->files->set('qris', $berkasCacat);

    $pesanGalat = '';

    try {
        $controller->lokasiSimpan($permintaanCacat);
    } catch (ValidationException $e) {
        $pesanGalat = implode(',', array_keys($e->errors()));
    }

    cek('Muatan PHP berkedok gambar ditolak validasi', $pesanGalat === 'qris', $pesanGalat ?: 'tidak ada galat');
    cek('Data lokasi tidak berubah setelah penolakan', (string) Lokasi::query()->whereKey($idUji)->value('qris_image') === $qrisBaru);
} catch (\Throwable $e) {
    cek('Alur unggah berjalan tanpa galat fatal', false, $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
} finally {
    if ($idUji) {
        Lokasi::query()->whereKey($idUji)->delete();
        echo "     -> baris uji lokasi #{$idUji} dibersihkan\n";
    }

    foreach ($tersimpanLapis2 as $path) {
        if (is_file($path)) {
            unlink($path);
        }
    }

    foreach (glob($dirSementara . '/fisik-*') ?: [] as $path) {
        unlink($path);
    }

    @rmdir($dirSementara);
}

echo "\nLolos: {$lolos} | Bermasalah: {$gagal}\n";

exit($gagal === 0 ? 0 : 1);
