<?php

/*
|--------------------------------------------------------------------------
| Uji Pemisahan Hak Lihat Antar Mitra
|--------------------------------------------------------------------------
| Membuktikan barang gudang yang dicatat atas nama satu mitra tidak dapat
| dibaca mitra lain, baik lewat halaman maupun endpoint JSON-nya. Kondisi
| pemilik pada basis data dipulihkan seperti semula sebelum skrip selesai.
|
| Jalankan: php tests/skrip/uji-hak-akses-mitra.php
*/

putenv('APP_ENV=local');
putenv('APP_DEBUG=true');

require dirname(__DIR__, 2) . '/vendor/autoload.php';
$app = require_once dirname(__DIR__, 2) . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\MitraController;
use App\Models\AkunMitra;
use App\Models\StokGudang;
use Illuminate\Support\Facades\DB;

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

$daftarMitra = AkunMitra::query()->orderBy('username')->get();

if ($daftarMitra->count() < 2) {
    echo "Diperlukan minimal dua akun mitra untuk uji pemisahan hak lihat.\n";

    exit(1);
}

$punya = $daftarMitra[0];
$lain = $daftarMitra[1];
$barang = StokGudang::query()->orderBy('id')->first();
$pemilikAwal = $barang->mitra_username;
$pemilikAwalBarang = $pemilikAwal === null ? '' : (string) $pemilikAwal;

echo "Barang uji   : #{$barang->id} {$barang->nama_barang}\n";
echo "Mitra pemilik: {$punya->username} | Mitra penguji: {$lain->username}\n\n";

try {
    // Titipkan satu barang kepada mitra pertama.
    DB::table('stok_gudang')->where('id', $barang->id)->update(['mitra_username' => $punya->username]);

    $lihatPunya = StokGudang::query()->untukMitra($punya->username)->pluck('id')->all();
    $lihatLain = StokGudang::query()->untukMitra($lain->username)->pluck('id')->all();

    cek('Pemilik dapat melihat barangnya sendiri', in_array($barang->id, $lihatPunya, true));
    cek('Mitra lain tidak dapat melihat barang titipan', ! in_array($barang->id, $lihatLain, true));
    cek('Barang milik pusat tetap tampak bagi semua mitra', StokGudang::query()->untukMitra($lain->username)->whereNull('mitra_username')->count() === StokGudang::query()->whereNull('mitra_username')->count());

    // Pastikan pemisahannya benar-benar berlaku pada respons endpoint JSON.
    $controller = $app->make(MitraController::class);

    foreach ([$punya, $lain] as $akun) {
        auth()->guard('mitra')->setUser($akun);

        $terjawab = collect(json_decode($controller->cekStok()->getContent(), true))
            ->pluck('id')
            ->all();

        $bolehLihat = in_array((int) $barang->id, array_map('intval', $terjawab), true);
        $harapan = $akun->username === $punya->username;

        cek('Endpoint /mitra/cek-stok mengikuti pemisahan yang sama', $bolehLihat === $harapan, $akun->username . ' melihat ' . count($terjawab) . ' barang');
    }

    // Nama pemilik siap ditampilkan, bukan sekadar username mentah.
    $berlabel = StokGudang::query()->with('mitra')->findOrFail($barang->id);
    cek('Label pemilik barang memakai nama mitra', $berlabel->pemilik_tampil === $punya->nama_mitra, $berlabel->pemilik_tampil);
    cek('Barang pusat berlabel gudang pusat', StokGudang::query()->whereNull('mitra_username')->first()?->pemilik_tampil === 'Gudang Pusat');
} finally {
    DB::table('stok_gudang')->where('id', $barang->id)->update(['mitra_username' => $pemilikAwalBarang === '' ? null : $pemilikAwalBarang]);
    echo "\nKepemilikan barang #{$barang->id} dipulihkan menjadi " . ($pemilikAwalBarang === '' ? 'milik gudang pusat' : $pemilikAwalBarang) . "\n";
}

echo "\nLolos: {$lolos} | Bermasalah: {$gagal}\n";

exit($gagal === 0 ? 0 : 1);
