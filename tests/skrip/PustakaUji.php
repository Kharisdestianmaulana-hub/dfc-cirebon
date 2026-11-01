<?php
/*
|--------------------------------------------------------------------------
| Pustaka bantu skrip uji
|--------------------------------------------------------------------------
| Memuat aplikasi lalu menyediakan cara mengirim permintaan HTTP sungguhan
| lewat kernel, lengkap dengan perlakuan kuki sesi seperti yang dilakukan
| peramban. Skrip uji memakai ini supaya yang diperiksa adalah perilaku
| aplikasi, bukan dugaan di atas kertas.
*/

putenv('APP_ENV=local');
putenv('APP_DEBUG=true');

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require_once dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

$lolos = 0;
$gagal = 0;

// Satu kuki sesi per akun agar login tidak perlu diulang pada tiap pemeriksaan.
$kukiTersimpan = [];

/**
 * Cetak hasil satu pemeriksaan.
 */
function periksa(string $nama, bool $kondisi, string $detail = ''): void
{
    global $lolos, $gagal;

    if ($kondisi) {
        $lolos++;
        echo "  OK    $nama\n";

        return;
    }

    $gagal++;
    echo "  GAGAL $nama".($detail !== '' ? " -> $detail" : '')."\n";
}

/**
 * Tulis judul satu kelas pemeriksaan beserta pembandingnya di proyek native.
 */
function serangan(string $judul, string $native, string $laravel): void
{
    echo "\n[".$judul."]\n";
    echo '  native  : '.$native."\n";
    echo '  laravel : '.$laravel."\n";
}

/**
 * Ambil nilai kuki sesi dari sebuah respons.
 */
function kukiSesi(Symfony\Component\HttpFoundation\Response $respons): string
{
    foreach ($respons->headers->getCookies() as $kuki) {
        if ($kuki->getName() === config('session.cookie')) {
            return (string) $kuki->getValue();
        }
    }

    return '';
}

/**
 * Buka kembali nomor sesi asli dari nilai kuki yang terenkripsi.
 */
function nomorSesi(string $kuki): string
{
    if ($kuki === '') {
        return '';
    }

    try {
        $terbuka = app('encrypter')->decrypt($kuki, false);

        return (string) Illuminate\Cookie\CookieValuePrefix::validate(
            config('session.cookie'),
            (string) $terbuka,
            [(string) app('encrypter')->getKey()],
        );
    } catch (\Throwable) {
        return '';
    }
}

/**
 * Kirim satu permintaan lewat kernel dan kembalikan ringkasannya.
 *
 * Permintaan JSON meniru apa yang dilakukan JavaScript pada halaman asli:
 * kepala Accept diisi aplikasi/json sehingga kegagalan validasi dijawab
 * dengan kode 422, bukan pengalihan kembali ke formulir.
 */
function kirim(string $alamat, array $isi = [], string $kuki = '', string $metode = 'GET', array $berkas = [], bool $json = false): array
{
    global $kernel;

    Auth::forgetGuards();

    $sesi = app('session.store');
    $nomor = nomorSesi($kuki);

    $sesi->setExists(false);
    $sesi->setId($nomor === '' ? null : $nomor);
    $sesi->flush();

    if ($nomor !== '') {
        $sesi->start();
    } else {
        $sesi->regenerateToken();
    }

    if ($metode === 'POST') {
        $isi = ['_token' => $sesi->token()] + $isi;
    }

    $permintaan = Request::create(
        $alamat,
        $metode,
        $isi,
        $kuki === '' ? [] : [config('session.cookie') => $kuki],
        $berkas,
        $json ? ['HTTP_ACCEPT' => 'application/json'] : []
    );

    $permintaan->setLaravelSession($sesi);

    $ringkasan = ['kode' => 0, 'isi' => '', 'tujuan' => '', 'kuki' => '', 'galat' => '', 'pesan' => []];

    try {
        $respons = $kernel->handle($permintaan);

        $ringkasan['pesan'] = (array) data_get($sesi->get('errors'), 'default.messages', []);

        $kernel->terminate($permintaan, $respons);

        $ringkasan['kode'] = $respons->getStatusCode();
        $ringkasan['isi'] = (string) $respons->getContent();
        $ringkasan['tujuan'] = (string) $respons->headers->get('Location');
        $ringkasan['kuki'] = kukiSesi($respons);
    } catch (\Throwable $e) {
        $ringkasan['galat'] = get_class($e).': '.$e->getMessage();
    }

    return $ringkasan;
}

/**
 * Kirim permintaan JSON, misalnya muatan webhook dari gerbang pembayaran.
 *
 * @param  array<string, mixed>  $isi
 */
function kirimJson(string $alamat, array $isi, array $kepala = []): array
{
    global $kernel;

    Auth::forgetGuards();

    $permintaan = Request::create($alamat, 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($isi));

    foreach ($kepala as $nama => $nilai) {
        $permintaan->headers->set($nama, $nilai);
    }

    $kode = 0;
    $isi = '';

    try {
        $respons = $kernel->handle($permintaan);
        $kernel->terminate($permintaan, $respons);
        $kode = $respons->getStatusCode();
        $isi = (string) $respons->getContent();
    } catch (\Throwable $e) {
        return ['kode' => 0, 'isi' => '', 'galat' => get_class($e).': '.$e->getMessage()];
    }

    return ['kode' => $kode, 'isi' => $isi, 'galat' => ''];
}

/**
 * Login sungguhan lewat perute panel dan kembalikan kuki sesinya.
 */
function kukiLogin(string $guard, string $alamat, string $kolomUser, string $kolomSandi, string $namaAkun, string $sandi): string
{
    global $kukiTersimpan;

    $kunci = $guard.'|'.$namaAkun;

    if (! isset($kukiTersimpan[$kunci])) {
        $hasil = kirim($alamat, [$kolomUser => $namaAkun, $kolomSandi => $sandi], '', 'POST');
        $kukiTersimpan[$kunci] = $hasil['kuki'];
    }

    return $kukiTersimpan[$kunci];
}

/**
 * Baca satu berkas proyek native sebagai pembanding bukti.
 */
function bacaNative(string $jalur): string
{
    return (string) @file_get_contents(dirname(__DIR__, 3).'/native/'.$jalur);
}

/**
 * Cetak ringkasan akhir dan kembalikan kode keluar proses.
 */
function simpulUji(): int
{
    global $lolos, $gagal;

    echo "\n".str_repeat('=', 55)."\n";
    echo "Lolos: $lolos | Bermasalah: $gagal\n";

    return $gagal === 0 ? 0 : 1;
}
